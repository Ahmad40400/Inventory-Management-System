<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'auth.php';
requireLogin();
requireAdmin(); // Only admin can update users
require_once 'db_connect.php';

// Ensure POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: users.php");
    exit();
}

// Get POST data
$id = $_POST['id'];
$username = trim($_POST['username']);
$email = trim($_POST['email']);
$full_name = trim($_POST['full_name']);
$role = $_POST['role'];

// Prevent admin from changing their own role to non-admin
if ($id == $_SESSION['user_id'] && $role != 'admin') {
    header("Location: edit_user.php?id=$id&error=You cannot change your own role");
    exit();
}

// Validate required fields
if (empty($username) || empty($email) || empty($full_name) || empty($role)) {
    header("Location: edit_user.php?id=$id&error=All fields are required");
    exit();
}

try {
    // Check if username or email already exists for other users
    $stmt = $pdo->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
    $stmt->execute([$username, $email, $id]);
    if ($stmt->fetch()) {
        header("Location: edit_user.php?id=$id&error=Username or email already exists");
        exit();
    }

    // Update user
    $stmt = $pdo->prepare("UPDATE users SET username = ?, email = ?, full_name = ?, role = ? WHERE id = ?");
    $stmt->execute([$username, $email, $full_name, $role, $id]);

    header("Location: users.php?message=User updated successfully");
    exit();

} catch (PDOException $e) {
    header("Location: edit_user.php?id=$id&error=Error updating user: " . $e->getMessage());
    exit();
}
?>
