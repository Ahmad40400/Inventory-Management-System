<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Secure headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

$host = "localhost";
$dbname = "inventory_db";
$username = "root";
$password = "";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,   // Throw exceptions on errors
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, // Safer default fetch mode
        PDO::ATTR_EMULATE_PREPARES => false,           // Use real prepared statements
    ]);

    // Check if auth functions exist before calling
    if (!function_exists('initializeDefaultUser')) {
        function initializeDefaultUser($pdo) {
            try {
                $stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
                $result = $stmt->fetch();

                if ($result && $result['count'] == 0) {
                    $username = 'admin';
                    $password = password_hash('password123', PASSWORD_DEFAULT);
                    $email = 'admin@inventory.com';
                    $full_name = 'System Administrator';
                    $role = 'admin';

                    $stmt = $pdo->prepare("INSERT INTO users (username, password, email, full_name, role) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([
                        $username,
                        $password,
                        $email,
                        $full_name,
                        $role
                    ]);
                }
            } catch (PDOException $e) {
                // Users table might not exist yet, ignore silently
            }
        }
    }

    // Initialize default admin user if needed
    initializeDefaultUser($pdo);

} catch (PDOException $e) {
    // Do not expose sensitive DB error details to users
    error_log("DB Connection Error: " . $e->getMessage()); // log real error in server logs
    die("Database connection failed. Please try again later.");
}
?>
