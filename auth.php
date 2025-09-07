<?php
if (session_status() === PHP_SESSION_NONE) {
    // Secure session cookie parameters
    $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'] ?? '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Strict'
    ]);

    session_start();
}

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header("Location: login.php?error=Please login first");
        exit();
    }
}

function requireAdmin(): void {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header("Location: index.php?error=Access denied");
        exit();
    }
}

function requireManager(): void {
    if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['manager', 'admin'])) {
        header("Location: index.php?error=Access denied");
        exit();
    }
}

// ✅ Prevent session fixation on login
function secureLoginSession(int $userId, string $role, string $fullName): void {
    session_regenerate_id(true); // regenerate session ID
    $_SESSION['user_id'] = $userId;
    $_SESSION['role'] = $role;
    $_SESSION['full_name'] = $fullName;
    $_SESSION['last_activity'] = time();
}

// ✅ Destroy session safely
function secureLogout(): void {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

// ✅ Initialize default admin user securely
function initializeDefaultUser($pdo): void {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result && $result['count'] == 0) {
            $username = 'admin';
            $password = password_hash('password123', PASSWORD_DEFAULT);
            $email = 'admin@inventory.com';
            $full_name = 'System Administrator';
            $role = 'admin';

            $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name, role) 
                                   VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$username, $password, $email, $full_name, $role]);
        }
    } catch (PDOException $e) {
        error_log("DB Error (initializeDefaultUser): " . $e->getMessage());
    }
}
?>
