<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'auth.php';
requireLogin();
require_once 'db_connect.php';

/* -------------------------
   Secure Headers
-------------------------- */
header("X-Frame-Options: SAMEORIGIN"); // prevent clickjacking
header("X-Content-Type-Options: nosniff"); // block MIME sniffing
header("Referrer-Policy: strict-origin-when-cross-origin");
header("X-XSS-Protection: 1; mode=block");
// Basic CSP (adjust as per project)
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; style-src 'self' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; font-src 'self' https://cdnjs.cloudflare.com;");

/* -------------------------
   Role Check
-------------------------- */
$isAdmin = (isset($_SESSION['role']) && $_SESSION['role'] == 'admin');
$isManager = (isset($_SESSION['role']) && ($_SESSION['role'] == 'manager' || $_SESSION['role'] == 'admin'));

if (!$isAdmin && !$isManager) {
    header("Location: categories.php?error=Access denied");
    exit();
}

/* -------------------------
   Validate Category ID
-------------------------- */
if (!isset($_GET['id']) || !ctype_digit($_GET['id'])) {
    header("Location: categories.php?error=Invalid category ID");
    exit();
}
$category_id = (int)$_GET['id'];

/* -------------------------
   Fetch Category
-------------------------- */
try {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
    $stmt->execute([$category_id]);
    $category = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$category) {
        header("Location: categories.php?error=Category not found");
        exit();
    }
} catch (PDOException $e) {
    error_log("DB Error (fetch category): " . $e->getMessage());
    header("Location: categories.php?error=Database error");
    exit();
}

/* -------------------------
   Fetch Parent Categories
-------------------------- */
try {
    $stmt = $pdo->prepare("SELECT id, name FROM categories WHERE id != ? ORDER BY name");
    $stmt->execute([$category_id]);
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("DB Error (fetch parent categories): " . $e->getMessage());
    $categories = [];
}

/* -------------------------
   Generate CSRF Token
-------------------------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* -------------------------
   Handle Form Submission
-------------------------- */
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF token check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        header("Location: categories.php?error=Invalid CSRF token");
        exit();
    }

    // Input validation
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $parent_id = !empty($_POST['parent_id']) && ctype_digit($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;

    if (empty($name) || strlen($name) > 100) {
        $error = "Invalid category name.";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE categories SET name = ?, description = ?, parent_id = ? WHERE id = ?");
            $stmt->execute([$name, $description, $parent_id, $category_id]);

            // regenerate CSRF after successful form submission
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header("Location: categories.php?message=Category updated successfully");
            exit();
        } catch (PDOException $e) {
            error_log("DB Error (update category): " . $e->getMessage());
            $error = "Error updating category.";
        }
    }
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
    <title>Edit Category - Inventory Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
            <h2><i class="fas fa-edit me-2"></i>Edit Category</h2>
            <a href="categories.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i> Back to Categories
            </a>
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

        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-white">
                        <i class="fas fa-tag me-2 text-primary"></i>
                        Category Details
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <!-- CSRF Protection -->
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                            <div class="mb-3">
                                <label class="form-label">Category Name</label>
                                <input type="text" name="name" class="form-control"
                                       value="<?php echo htmlspecialchars($category['name']); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="3"><?php echo htmlspecialchars($category['description'] ?? ''); ?></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Parent Category (Optional)</label>
                                <select name="parent_id" class="form-select">
                                    <option value="">None</option>
                                    <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>"
                                        <?php if ($category['parent_id'] == $cat['id']) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars($cat['name']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="d-flex justify-content-between">
                                <a href="categories.php" class="btn btn-secondary">Cancel</a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i> Update Category
                                </button>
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
