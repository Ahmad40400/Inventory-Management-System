<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'auth.php';
requireLogin();
require_once 'db_connect.php';

// Roles check
$isAdmin = (isset($_SESSION['role']) && $_SESSION['role'] == 'admin');
$isManager = (isset($_SESSION['role']) && ($_SESSION['role'] == 'manager' || $_SESSION['role'] == 'admin'));

if (!$isAdmin && !$isManager) {
    $_SESSION['error'] = "Access denied";
    header("Location: index.php");
    exit();
}

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Vars
$categories = [];
$suppliers = [];
$error = '';
$message = '';

// Categories table check
try {
    $stmt = $pdo->query("SELECT 1 FROM categories LIMIT 1");
    $categoriesExist = true;
} catch (PDOException $e) {
    $categoriesExist = false;
}

// Suppliers table check
try {
    $stmt = $pdo->query("SELECT 1 FROM suppliers LIMIT 1");
    $suppliersExist = true;
} catch (PDOException $e) {
    $suppliersExist = false;
}

// Fetch categories
if ($categoriesExist) {
    try {
        $stmt = $pdo->query("SELECT id, name FROM categories ORDER BY name");
        $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = "Error fetching categories: " . $e->getMessage();
    }
}

// Fetch suppliers
if ($suppliersExist) {
    try {
        $stmt = $pdo->query("SELECT id, name FROM suppliers ORDER BY name");
        $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = "Error fetching suppliers: " . $e->getMessage();
    }
}

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $_SESSION['error'] = "CSRF token validation failed";
        header("Location: add_product.php");
        exit();
    }

    // Sanitize input
    $name = filter_input(INPUT_POST, 'name', FILTER_SANITIZE_STRING);
    $sku = filter_input(INPUT_POST, 'sku', FILTER_SANITIZE_STRING);
    $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT, ["options" => ["min_range" => 0]]);
    $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT, ["options" => ["min_range" => 0]]);
    $description = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_STRING);
    $min_stock_level = filter_input(INPUT_POST, 'min_stock_level', FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

    if (empty($name) || empty($sku) || $quantity === false || $price === false) {
        $error = "Please fill all required fields with valid data";
    } else {
        $category_id = !empty($_POST['category_id']) ? filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT) : null;
        $supplier_id = !empty($_POST['supplier_id']) ? filter_input(INPUT_POST, 'supplier_id', FILTER_VALIDATE_INT) : null;

        if ($min_stock_level === false || $min_stock_level === null) {
            $min_stock_level = 5;
        }

        try {
            // Duplicate SKU check
            $checkStmt = $pdo->prepare("SELECT id FROM items WHERE sku = ?");
            $checkStmt->execute([$sku]);

            if ($checkStmt->fetch()) {
                $error = "SKU already exists. Please use a unique SKU.";
            } else {
                // Insert
                if ($categoriesExist && $suppliersExist) {
                    $stmt = $pdo->prepare("INSERT INTO items (name, sku, quantity, price, description, min_stock_level, category_id, supplier_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$name, $sku, $quantity, $price, $description, $min_stock_level, $category_id, $supplier_id]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO items (name, sku, quantity, price, description, min_stock_level) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$name, $sku, $quantity, $price, $description, $min_stock_level]);
                }

                $newItemId = $pdo->lastInsertId();

                // Transaction log (optional)
                if (isset($_SESSION['user_id'])) {
                    try {
                        $transactionStmt = $pdo->prepare("INSERT INTO transactions (item_id, type, quantity, reason, user_id) VALUES (?, 'in', ?, 'Initial stock', ?)");
                        $transactionStmt->execute([$newItemId, $quantity, $_SESSION['user_id']]);
                    } catch (PDOException $e) {
                        // ignore if no transactions table
                    }
                }

                $_SESSION['message'] = "Product added successfully";
                header("Location: products.php");
                exit();
            }
        } catch (PDOException $e) {
            $error = "Error adding product: " . $e->getMessage();
        }
    }
}

$message = isset($_SESSION['message']) ? $_SESSION['message'] : $message;
$error = isset($_SESSION['error']) ? $_SESSION['error'] : $error;
unset($_SESSION['message'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Product - Inventory Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f5f7fb; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .card { border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); border: none; margin-bottom: 24px; }
        .btn-primary { background-color: #4361ee; border-color: #4361ee; }
        .btn-primary:hover { background-color: #3f37c9; border-color: #3f37c9; }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-plus-circle me-2"></i>Add New Product</h2>
        <a href="products.php" class="btn btn-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show"><?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show"><?php echo htmlspecialchars($error); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-white">
                    <i class="fas fa-box me-2 text-primary"></i> Product Details
                </div>
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Product Name *</label>
                                <input type="text" name="name" class="form-control" required maxlength="255" value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">SKU *</label>
                                <input type="text" name="sku" class="form-control" required maxlength="100" value="<?php echo isset($_POST['sku']) ? htmlspecialchars($_POST['sku']) : ''; ?>">
                                <small class="text-muted">Must be unique</small>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Quantity *</label>
                                <input type="number" name="quantity" class="form-control" min="0" value="<?php echo isset($_POST['quantity']) ? htmlspecialchars($_POST['quantity']) : '0'; ?>" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Price ($) *</label>
                                <input type="number" step="0.01" name="price" class="form-control" min="0" value="<?php echo isset($_POST['price']) ? htmlspecialchars($_POST['price']) : '0.00'; ?>" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Minimum Stock</label>
                                <input type="number" name="min_stock_level" class="form-control" min="1" value="<?php echo isset($_POST['min_stock_level']) ? htmlspecialchars($_POST['min_stock_level']) : '5'; ?>">
                            </div>
                        </div>

                        <?php if ($categoriesExist && count($categories) > 0): ?>
                        <div class="mb-3">
                            <label class="form-label">Category</label>
                            <select name="category_id" class="form-select">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo (isset($_POST['category_id']) && $_POST['category_id'] == $c['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <?php if ($suppliersExist && count($suppliers) > 0): ?>
                        <div class="mb-3">
                            <label class="form-label">Supplier</label>
                            <select name="supplier_id" class="form-select">
                                <option value="">Select Supplier</option>
                                <?php foreach ($suppliers as $s): ?>
                                <option value="<?php echo $s['id']; ?>" <?php echo (isset($_POST['supplier_id']) && $_POST['supplier_id'] == $s['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($s['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" maxlength="500"><?php echo isset($_POST['description']) ? htmlspecialchars($_POST['description']) : ''; ?></textarea>
                        </div>

                        <div class="d-flex justify-content-between">
                            <a href="products.php" class="btn btn-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Add Product</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
