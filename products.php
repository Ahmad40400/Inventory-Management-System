<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Secure headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

require_once 'auth.php';
requireLogin();
require_once 'db_connect.php';

// CSRF token generate if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Check if new columns exist
$columnsExist = true;
try {
    $testStmt = $pdo->query("SELECT category_id, supplier_id, min_stock_level FROM items LIMIT 1");
} catch (PDOException $e) {
    $columnsExist = false;
}

// Fetch all products securely
try {
    if ($columnsExist) {
        $stmt = $pdo->query("
            SELECT i.*, c.name as category_name, s.name as supplier_name 
            FROM items i 
            LEFT JOIN categories c ON i.category_id = c.id 
            LEFT JOIN suppliers s ON i.supplier_id = s.id 
            ORDER BY i.id DESC
        ");
    } else {
        $stmt = $pdo->query("SELECT * FROM items ORDER BY id DESC");
    }
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Error fetching products: " . htmlspecialchars($e->getMessage());
    $items = [];
}

// Check for messages or errors
$message = isset($_GET['message']) ? htmlspecialchars($_GET['message']) : '';
$error = isset($_GET['error']) ? htmlspecialchars($_GET['error']) : (isset($error) ? $error : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products - Inventory Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <style>
        body {
            background-color: #f5f7fb;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .card {
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            border: none;
            margin-bottom: 24px;
        }
        .btn-primary {
            background-color: #4361ee;
            border-color: #4361ee;
        }
        .btn-primary:hover {
            background-color: #3f37c9;
            border-color: #3f37c9;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-boxes me-2"></i>Products</h2>
            <a href="add_product.php?csrf_token=<?php echo urlencode($csrf_token); ?>" class="btn btn-primary">
                <i class="fas fa-plus me-1"></i> Add New Product
            </a>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header bg-white d-flex align-items-center justify-content-between">
                <div>
                    <i class="fas fa-list me-2 text-primary"></i>
                    All Products
                </div>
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
                                <?php if ($columnsExist): ?>
                                <th>Category</th>
                                <th>Supplier</th>
                                <?php endif; ?>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): 
                                $minStock = isset($item['min_stock_level']) ? (int)$item['min_stock_level'] : 5;
                                
                                $status = '';
                                $statusClass = '';
                                
                                if ($item['quantity'] == 0) {
                                    $status = 'Out of Stock';
                                    $statusClass = 'bg-danger';
                                } elseif ($item['quantity'] <= $minStock) {
                                    $status = 'Low Stock';
                                    $statusClass = 'bg-warning';
                                } else {
                                    $status = 'In Stock';
                                    $statusClass = 'bg-success';
                                }
                            ?>
                            <tr>
                                <td><?php echo (int)$item['id']; ?></td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="bg-light rounded me-2 d-flex align-items-center justify-content-center" width="32" height="32">
                                            <i class="fas fa-box text-muted"></i>
                                        </div>
                                        <div>
                                            <div><?php echo htmlspecialchars($item['name']); ?></div>
                                            <?php if (!empty($item['description'])): ?>
                                            <small class="text-muted"><?php echo htmlspecialchars(substr($item['description'], 0, 50)); ?>...</small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($item['sku']); ?></td>
                                <td>
                                    <span class="fw-bold"><?php echo (int)$item['quantity']; ?></span>
                                    <?php if ($minStock > 0): ?>
                                    <small class="text-muted d-block">Min: <?php echo (int)$minStock; ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>$<?php echo number_format((float)$item['price'], 2); ?></td>
                                <?php if ($columnsExist): ?>
                                <td><?php echo isset($item['category_name']) ? htmlspecialchars($item['category_name']) : 'N/A'; ?></td>
                                <td><?php echo isset($item['supplier_name']) ? htmlspecialchars($item['supplier_name']) : 'N/A'; ?></td>
                                <?php endif; ?>
                                <td><span class="badge <?php echo $statusClass; ?>"><?php echo $status; ?></span></td>
                                <td>
                                    <div class="btn-group btn-group-sm">
                                        <a href="edit.php?id=<?php echo urlencode((int)$item['id']); ?>&csrf_token=<?php echo urlencode($csrf_token); ?>" 
                                           class="btn btn-primary">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="delete.php?id=<?php echo urlencode((int)$item['id']); ?>&csrf_token=<?php echo urlencode($csrf_token); ?>" 
                                           class="btn btn-danger" 
                                           onclick="return confirm('Delete this item?');">
                                            <i class="fas fa-trash"></i>
                                        </a>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#productsTable').DataTable({
                pageLength: 10,
                lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, 'All']],
                responsive: true,
                ordering: true,
                searching: true,
                language: {
                    search: "",
                    searchPlaceholder: "Search products..."
                }
            });
            
            $('#searchInput').on('keyup', function() {
                $('#productsTable').DataTable().search(this.value).draw();
            });
        });
    </script>
</body>
</html>
