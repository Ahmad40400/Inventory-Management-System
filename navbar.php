<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Safe user info
$userName = isset($_SESSION['full_name']) 
    ? htmlspecialchars($_SESSION['full_name']) 
    : (isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : "Guest");

$userRole = isset($_SESSION['role']) ? $_SESSION['role'] : "guest";
?>
<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold text-primary" href="index.php">
            <i class="fas fa-boxes me-2"></i>Inventory Manager
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" 
            aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarNav">
            <!-- Left Menu -->
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'index.php' ? ' active' : ''; ?>" href="index.php">
                        Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'products.php' ? ' active' : ''; ?>" href="products.php">
                        Products
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'add_product.php' ? ' active' : ''; ?>" href="add_product.php">
                        Add Product
                    </a>
                </li>

                <?php if ($userRole === 'admin' || $userRole === 'manager'): ?>
                <li class="nav-item">
                    <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'users.php' ? ' active' : ''; ?>" href="users.php">
                        Manage Users
                    </a>
                </li>
                <?php endif; ?>
            </ul>

            <!-- Right Menu -->
            <ul class="navbar-nav ms-auto">
                <?php if ($userRole !== "guest"): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle fw-semibold" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-user me-1"></i> <?php echo $userName; ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item" href="profile.php">
                                <i class="fas fa-id-card me-2 text-primary"></i> Profile
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item text-danger" href="logout.php" 
                               onclick="return confirm('Are you sure you want to logout?');">
                                <i class="fas fa-sign-out-alt me-2"></i> Logout
                            </a>
                        </li>
                    </ul>
                </li>
                <?php else: ?>
                <li class="nav-item">
                    <a class="btn btn-primary btn-sm" href="login.php">
                        <i class="fas fa-sign-in-alt me-1"></i> Login
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
