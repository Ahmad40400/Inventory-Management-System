<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'auth.php';
requireLogin();
require_once 'db_connect.php';

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Check user role
$isAdmin = (isset($_SESSION['role']) && $_SESSION['role'] == 'admin');
$isManager = (isset($_SESSION['role']) && ($_SESSION['role'] == 'manager' || $_SESSION['role'] == 'admin'));

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin && !$isManager) {
        header("Location: transactions.php?error=Access denied");
        exit();
    }

    // CSRF token check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        header("Location: transactions.php?error=Invalid request");
        exit();
    }

    $item_id = (int)$_POST['item_id'];
    $type = $_POST['type'] === 'in' ? 'in' : 'out';
    $quantity = (int)$_POST['quantity'];
    $reason = trim($_POST['reason']);
    $user_id = (int)$_SESSION['user_id'];

    if ($quantity <= 0) {
        header("Location: transactions.php?error=Quantity must be greater than zero");
        exit();
    }

    try {
        // Check if item exists
        $checkItem = $pdo->prepare("SELECT id, quantity FROM items WHERE id = ?");
        $checkItem->execute([$item_id]);
        $item = $checkItem->fetch(PDO::FETCH_ASSOC);

        if (!$item) {
            header("Location: transactions.php?error=Invalid item selected");
            exit();
        }

        // For stock out, check if enough stock available
        if ($type === 'out' && $item['quantity'] < $quantity) {
            header("Location: transactions.php?error=Not enough stock available");
            exit();
        }

        // Start transaction
        $pdo->beginTransaction();

        // Insert transaction
        $stmt = $pdo->prepare("INSERT INTO transactions (item_id, type, quantity, reason, user_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$item_id, $type, $quantity, $reason, $user_id]);

        // Update item quantity
        if ($type === 'in') {
            $updateStmt = $pdo->prepare("UPDATE items SET quantity = quantity + ? WHERE id = ?");
        } else {
            $updateStmt = $pdo->prepare("UPDATE items SET quantity = quantity - ? WHERE id = ?");
        }
        $updateStmt->execute([$quantity, $item_id]);

        $pdo->commit();

        header("Location: transactions.php?message=Transaction recorded successfully");
        exit();
    } catch (Exception $e) {
        $pdo->rollBack();
        // Don't expose sensitive error info
        header("Location: transactions.php?error=An error occurred while recording transaction");
        exit();
    }
}

// Fetch all transactions
try {
    $stmt = $pdo->query("
        SELECT t.*, i.name as item_name, u.username 
        FROM transactions t 
        JOIN items i ON t.item_id = i.id 
        JOIN users u ON t.user_id = u.id 
        ORDER BY t.created_at DESC
    ");
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Error fetching transactions";
    $transactions = [];
}

// Fetch items for dropdown
try {
    $itemsStmt = $pdo->query("SELECT id, name FROM items ORDER BY name");
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $items = [];
}

// Check for messages or errors
$message = isset($_GET['message']) ? $_GET['message'] : '';
$error = isset($_GET['error']) ? $_GET['error'] : (isset($error) ? $error : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transactions - Inventory Management System</title>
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
            <h2><i class="fas fa-exchange-alt me-2"></i>Transactions</h2>
            <?php if ($isAdmin || $isManager): ?>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTransactionModal">
                <i class="fas fa-plus me-1"></i> New Transaction
            </button>
            <?php endif; ?>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header bg-white d-flex align-items-center justify-content-between">
                <div>
                    <i class="fas fa-list me-2 text-primary"></i>
                    Transaction History
                </div>
                <div class="d-flex">
                    <input type="text" id="searchInput" class="form-control form-control-sm me-2" placeholder="Search...">
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="transactionsTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Item</th>
                                <th>Type</th>
                                <th>Quantity</th>
                                <th>Reason</th>
                                <th>User</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transactions as $transaction): ?>
                            <tr>
                                <td><?php echo (int)$transaction['id']; ?></td>
                                <td><?php echo htmlspecialchars($transaction['item_name']); ?></td>
                                <td>
                                    <span class="badge <?php echo $transaction['type'] == 'in' ? 'bg-success' : 'bg-danger'; ?>">
                                        <?php echo strtoupper(htmlspecialchars($transaction['type'])); ?>
                                    </span>
                                </td>
                                <td><?php echo (int)$transaction['quantity']; ?></td>
                                <td><?php echo htmlspecialchars($transaction['reason']); ?></td>
                                <td><?php echo htmlspecialchars($transaction['username']); ?></td>
                                <td><?php echo date('M j, Y g:i A', strtotime($transaction['created_at'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Transaction Modal -->
    <?php if ($isAdmin || $isManager): ?>
    <div class="modal fade" id="addTransactionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">New Transaction</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="mb-3">
                            <label class="form-label">Item</label>
                            <select name="item_id" class="form-select" required>
                                <option value="">Select Item</option>
                                <?php foreach ($items as $item): ?>
                                <option value="<?php echo (int)$item['id']; ?>"><?php echo htmlspecialchars($item['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Transaction Type</label>
                            <select name="type" class="form-select" required>
                                <option value="in">Stock In</option>
                                <option value="out">Stock Out</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Quantity</label>
                            <input type="number" name="quantity" class="form-control" min="1" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Reason</label>
                            <textarea name="reason" class="form-control" rows="3" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Record Transaction</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            // Initialize DataTable
            $('#transactionsTable').DataTable({
                pageLength: 10,
                lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, 'All']],
                responsive: true,
                ordering: true,
                searching: true,
                order: [[6, 'desc']],
                language: {
                    search: "",
                    searchPlaceholder: "Search transactions..."
                }
            });
            
            // Quick search functionality
            $('#searchInput').on('keyup', function() {
                $('#transactionsTable').DataTable().search(this.value).draw();
            });
        });
    </script>
</body>
</html>
