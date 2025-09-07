<?php
/* ============================
   Secure Inventory Dashboard
   ============================ */

if (session_status() === PHP_SESSION_NONE) {
    // Secure session cookie params (Lax is safe for normal app flows)
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// --- Secure headers (adjust CSP if you add new CDNs) ---
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");
// If you host on a domain with HTTPS, consider 'upgrade-insecure-requests'
header("Content-Security-Policy: ".
    "default-src 'self'; ".
    "script-src 'self' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://code.jquery.com https://cdn.datatables.net; ".
    "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://cdn.datatables.net; ".
    "font-src 'self' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net data:; ".
    "img-src 'self' https: data:; ".
    "connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'"
);

// --- Utilities ---
function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// CSRF token bootstrap
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

require_once 'db_connect.php';

// ---- AuthZ: simple session check (you can replace with requireLogin() if you have it) ----
if (empty($_SESSION['user_id']) || !ctype_digit((string)$_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$isAdmin   = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$isManager = (isset($_SESSION['role']) && ( $_SESSION['role'] === 'manager' || $_SESSION['role'] === 'admin'));

// ---- Safe message/error from querystring (length-limited + escaped later) ----
$message = filter_input(INPUT_GET, 'message', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
$error   = filter_input(INPUT_GET, 'error',   FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
if (strlen($message) > 200) $message = substr($message, 0, 200);
if (strlen($error)   > 200) $error   = substr($error,   0, 200);

// ---- Fetch data (read-only). We log internal errors; users see generic. ----
$items = [];
$totalItems = $inStock = $lowStock = $outOfStock = 0;
$totalInventoryValue = 0.0;
$lowStockAlerts = [];
$recentTransactions = [];

try {
    // Check optional columns existence by probing; if fails, fall back.
    $columnsExist = true;
    try {
        $pdo->query("SELECT category_id, supplier_id, min_stock_level FROM items LIMIT 1");
    } catch (PDOException $e) {
        $columnsExist = false;
    }

    if ($columnsExist) {
        $sql = "SELECT i.*, c.name AS category_name, s.name AS supplier_name
                FROM items i
                LEFT JOIN categories c ON i.category_id = c.id
                LEFT JOIN suppliers s ON i.supplier_id = s.id
                ORDER BY i.id DESC";
    } else {
        $sql = "SELECT * FROM items ORDER BY id DESC";
    }

    $stmt = $pdo->query($sql);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Stats
    $totalItems = count($items);
    foreach ($items as $item) {
        $qty   = (int)($item['quantity'] ?? 0);
        $price = (float)($item['price'] ?? 0);
        $totalInventoryValue += ($qty * $price);

        $minStock = isset($item['min_stock_level']) ? (int)$item['min_stock_level'] : 5;
        if ($qty === 0) {
            $outOfStock++;
        } elseif ($qty <= $minStock) {
            $lowStock++;
        } else {
            $inStock++;
        }
    }

    // Low stock alerts
    try {
        if ($columnsExist) {
            $alertStmt = $pdo->query("SELECT * FROM items WHERE quantity <= min_stock_level ORDER BY quantity ASC LIMIT 5");
        } else {
            $alertStmt = $pdo->query("SELECT * FROM items WHERE quantity <= 5 ORDER BY quantity ASC LIMIT 5");
        }
        $lowStockAlerts = $alertStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("DB error (low stock alerts): ".$e->getMessage());
        $lowStockAlerts = [];
    }

    // Recent transactions
    try {
        $transactionStmt = $pdo->query("
            SELECT t.*, i.name AS item_name, u.username
            FROM transactions t
            JOIN items i ON t.item_id = i.id
            JOIN users u ON t.user_id = u.id
            ORDER BY t.created_at DESC
            LIMIT 10
        ");
        $recentTransactions = $transactionStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("DB error (recent transactions): ".$e->getMessage());
        $recentTransactions = [];
    }

} catch (PDOException $e) {
    // Do not expose DB errors to user
    error_log("DB error (dashboard load): ".$e->getMessage());
    $error = "Something went wrong while loading data.";
    $items = [];
    $totalItems = $inStock = $lowStock = $outOfStock = 0;
    $totalInventoryValue = 0.0;
    $lowStockAlerts = [];
    $recentTransactions = [];
}

// Safe display name
$displayName = isset($_SESSION['full_name']) && $_SESSION['full_name'] !== ''
    ? $_SESSION['full_name']
    : ($_SESSION['username'] ?? 'User');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" crossorigin="anonymous">
    <style>
        :root {
            --primary:#4361ee; --secondary:#3f37c9; --success:#06d6a0; --danger:#e63946;
            --warning:#ffd166; --info:#4cc9f0; --light:#f8f9fa; --dark:#212529;
        }
        body{background:#f5f7fb;font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;color:#333;}
        .sidebar{background:#fff;height:100vh;position:fixed;box-shadow:0 0 20px rgba(0,0,0,.08);z-index:1000;}
        .sidebar .nav-link{color:#495057;border-radius:8px;margin-bottom:5px;padding:10px 15px;}
        .sidebar .nav-link:hover,.sidebar .nav-link.active{background:var(--primary);color:#fff;}
        .sidebar .nav-link i{width:24px;}
        .main-content{margin-left:250px;padding:20px;width:calc(100% - 250px);}
        .navbar{background:#fff;box-shadow:0 2px 10px rgba(0,0,0,.08);}
        .card{border-radius:10px;box-shadow:0 4px 20px rgba(0,0,0,.08);border:none;margin-bottom:24px;}
        .stats-card{border-left:4px solid;}
        .stats-card.total{border-left-color:var(--primary);}
        .stats-card.instock{border-left-color:var(--success);}
        .stats-card.lowstock{border-left-color:var(--warning);}
        .stats-card.outofstock{border-left-color:var(--danger);}
        .btn-primary{background:var(--primary);border-color:var(--primary);}
        .btn-primary:hover{background:var(--secondary);border-color:var(--secondary);}
        .dataTables_filter input{border-radius:20px;padding:5px 15px;border:1px solid #ddd;}
        table.dataTable thead th{border-bottom:none;font-weight:600;}
        @media (max-width: 992px){.sidebar{display:none}.main-content{margin-left:0;width:100%}}
        .thumb-ico{width:32px;height:32px}
    </style>
</head>
<body>
    <!-- Mobile navbar -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm d-lg-none">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-boxes me-2"></i>InventoryPro
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mobileNavbar">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mobileNavbar">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a href="index.php" class="nav-link active">Dashboard</a></li>
                    <li class="nav-item"><a href="products.php" class="nav-link">Products</a></li>
                    <li class="nav-item"><a href="add_product.php" class="nav-link">Add Product</a></li>
                </ul>
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a href="logout.php" class="nav-link">Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Sidebar (desktop) -->
    <div class="sidebar col-md-2 col-lg-2 p-0 d-none d-lg-block">
        <div class="d-flex flex-column p-3 h-100">
            <a href="index.php" class="d-flex align-items-center mb-3 text-decoration-none">
                <span class="fs-4 fw-bold text-primary"><i class="fas fa-boxes me-2"></i>InventoryPro</span>
            </a>
            <hr>
            <ul class="nav nav-pills flex-column mb-auto">
                <li class="nav-item"><a href="index.php" class="nav-link active"><i class="fas fa-home me-2"></i>Dashboard</a></li>
                <li><a href="products.php" class="nav-link"><i class="fas fa-box me-2"></i>Products</a></li>
                <li><a href="categories.php" class="nav-link"><i class="fas fa-tags me-2"></i>Categories</a></li>
                <li><a href="suppliers.php" class="nav-link"><i class="fas fa-truck me-2"></i>Suppliers</a></li>
                <li><a href="transactions.php" class="nav-link"><i class="fas fa-exchange-alt me-2"></i>Transactions</a></li>
                <li><a href="reports.php" class="nav-link"><i class="fas fa-chart-bar me-2"></i>Reports</a></li>
                  <!-- <li><a href="users.php" class="nav-link"><i class="fas fa-chart-bar me-2"></i>Users</a></li> -->
                <?php if ($isAdmin): ?>
                <li><a href="users.php" class="nav-link"><i class="fas fa-users me-2"></i>Users</a></li>
                <?php endif; ?>
            </ul>
            <hr>
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" data-bs-toggle="dropdown">
                    <img src="https://via.placeholder.com/32" alt="User" width="32" height="32" class="rounded-circle me-2">
                    <strong><?php echo e($displayName); ?></strong>
                </a>
                <ul class="dropdown-menu dropdown-menu-dark text-small shadow">
                    <li><a class="dropdown-item" href="profile.php">Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="logout.php">Sign out</a></li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo e($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo e($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Stats Overview -->
        <div class="row">
            <div class="col-md-3 mb-3">
                <div class="card stats-card total">
                    <div class="card-body d-flex align-items-center">
                        <div class="flex-grow-1">
                            <h6 class="text-muted fw-normal">Total Items</h6>
                            <h3 class="mb-0"><?php echo (int)$totalItems; ?></h3>
                        </div>
                        <div class="flex-shrink-0"><i class="fas fa-boxes fa-2x text-primary"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card stats-card instock">
                    <div class="card-body d-flex align-items-center">
                        <div class="flex-grow-1">
                            <h6 class="text-muted fw-normal">In Stock</h6>
                            <h3 class="mb-0"><?php echo (int)$inStock; ?></h3>
                        </div>
                        <div class="flex-shrink-0"><i class="fas fa-check-circle fa-2x text-success"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card stats-card lowstock">
                    <div class="card-body d-flex align-items-center">
                        <div class="flex-grow-1">
                            <h6 class="text-muted fw-normal">Low Stock</h6>
                            <h3 class="mb-0"><?php echo (int)$lowStock; ?></h3>
                        </div>
                        <div class="flex-shrink-0"><i class="fas fa-exclamation-triangle fa-2x text-warning"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card stats-card outofstock">
                    <div class="card-body d-flex align-items-center">
                        <div class="flex-grow-1">
                            <h6 class="text-muted fw-normal">Out of Stock</h6>
                            <h3 class="mb-0"><?php echo (int)$outOfStock; ?></h3>
                        </div>
                        <div class="flex-shrink-0"><i class="fas fa-times-circle fa-2x text-danger"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Inventory Value -->
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-header bg-white d-flex align-items-center">
                        <i class="fas fa-dollar-sign me-2 text-success"></i>Inventory Value
                    </div>
                    <div class="card-body text-center py-4">
                        <h2 class="text-success">$<?php echo number_format((float)$totalInventoryValue, 2); ?></h2>
                        <p class="text-muted mb-0">Total value of current inventory</p>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="card">
                    <div class="card-header bg-white d-flex align-items-center">
                        <i class="fas fa-bolt me-2 text-primary"></i>Quick Actions
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="add_product.php" class="btn btn-primary">
                                <i class="fas fa-plus me-1"></i> Add New Product
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Low Stock Alerts -->
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-header bg-white d-flex align-items-center justify-content-between">
                        <div><i class="fas fa-exclamation-triangle me-2 text-warning"></i>Low Stock Alerts</div>
                        <span class="badge bg-warning"><?php echo (int)count($lowStockAlerts); ?></span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (!empty($lowStockAlerts)): ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($lowStockAlerts as $alert): ?>
                                    <a href="edit.php?id=<?php echo (int)$alert['id']; ?>" class="list-group-item list-group-item-action">
                                        <div class="d-flex w-100 justify-content-between">
                                            <h6 class="mb-1"><?php echo e($alert['name']); ?></h6>
                                            <small class="text-warning"><?php echo (int)$alert['quantity']; ?> left</small>
                                        </div>
                                        <small class="text-muted">SKU: <?php echo e($alert['sku']); ?></small>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                                <p class="text-muted mb-0">No low stock items</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-header bg-white d-flex align-items-center">
                        <i class="fas fa-history me-2 text-info"></i>Recent Activity
                    </div>
                    <div class="card-body p-0">
                        <?php if (!empty($recentTransactions)): ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($recentTransactions as $transaction): ?>
                                    <?php
                                        $type = ($transaction['type'] ?? '') === 'in' ? 'in' : 'out';
                                        $sign = $type === 'in' ? '+' : '-';
                                    ?>
                                    <div class="list-group-item">
                                        <div class="d-flex w-100 justify-content-between">
                                            <h6 class="mb-1"><?php echo e($transaction['item_name']); ?></h6>
                                            <small class="<?php echo $type === 'in' ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo $sign . (int)$transaction['quantity']; ?>
                                            </small>
                                        </div>
                                        <p class="mb-1 small"><?php echo e($transaction['reason'] ?? ''); ?></p>
                                        <small class="text-muted">
                                            By <?php echo e($transaction['username'] ?? ''); ?> •
                                            <?php echo e(date('M j, g:i A', strtotime($transaction['created_at']))); ?>
                                        </small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-info-circle fa-2x text-muted mb-2"></i>
                                <p class="text-muted mb-0">No recent activity</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Products Table -->
        <div class="card">
            <div class="card-header bg-white d-flex align-items-center justify-content-between">
                <div><i class="fas fa-list me-2 text-primary"></i>Products</div>
                <div class="d-flex">
                    <input type="text" id="searchInput" class="form-control form-control-sm me-2" placeholder="Search...">
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="productsTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>SKU</th>
                                <th>Quantity</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $item):
                            $id       = (int)($item['id'] ?? 0);
                            $name     = e($item['name'] ?? '');
                            $sku      = e($item['sku']  ?? '');
                            $qty      = (int)($item['quantity'] ?? 0);
                            $price    = number_format((float)($item['price'] ?? 0), 2);
                            $minStock = isset($item['min_stock_level']) ? (int)$item['min_stock_level'] : 5;

                            if ($qty === 0) { $status = 'Out of Stock'; $statusClass = 'bg-danger'; }
                            elseif ($qty <= $minStock) { $status = 'Low Stock'; $statusClass = 'bg-warning'; }
                            else { $status = 'In Stock'; $statusClass = 'bg-success'; }
                        ?>
                            <tr>
                                <td><?php echo $id; ?></td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="bg-light rounded me-2 d-flex align-items-center justify-content-center thumb-ico">
                                            <i class="fas fa-box text-muted"></i>
                                        </div>
                                        <div><?php echo $name; ?></div>
                                    </div>
                                </td>
                                <td><?php echo $sku; ?></td>
                                <td>
                                    <span class="fw-bold"><?php echo $qty; ?></span>
                                    <?php if ($minStock > 0): ?>
                                        <small class="text-muted d-block">Min: <?php echo $minStock; ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>$<?php echo $price; ?></td>
                                <td><span class="badge <?php echo $statusClass; ?>"><?php echo $status; ?></span></td>
                                <td>
                                    <div class="d-flex gap-1">
                                        <a href="edit.php?id=<?php echo $id; ?>" class="btn btn-sm btn-primary" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>

                                        <?php if ($isAdmin || $isManager): ?>
                                            <!-- DELETE must be POST with CSRF -->
                                            <form method="POST" action="delete.php" onsubmit="return confirm('Delete this item?');" class="d-inline">
                                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- JS (CSP allows these CDNs) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.7.0.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js" crossorigin="anonymous"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js" crossorigin="anonymous"></script>
    <script>
        (function(){
            const table = $('#productsTable').DataTable({
                pageLength: 5,
                lengthMenu: [[5,10,25,50,-1],[5,10,25,50,'All']],
                responsive: true,
                ordering: true,
                searching: true,
                language: { search: "", searchPlaceholder: "Search products..." }
            });
            $('#searchInput').on('keyup', function(){ table.search(this.value).draw(); });
        })();
    </script>
</body>
</html>
