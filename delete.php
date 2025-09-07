<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ✅ Login check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'db_connect.php';

if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['error'] = "Invalid item ID";
    header("Location: index.php");
    exit();
}

$id = (int)$_GET['id'];

try {
    // Optional: check if item exists before deleting
    $checkStmt = $pdo->prepare("SELECT id FROM items WHERE id = ?");
    $checkStmt->execute([$id]);
    if (!$checkStmt->fetch()) {
        $_SESSION['error'] = "Item not found";
        header("Location: index.php");
        exit();
    }

    // Delete the item
    $stmt = $pdo->prepare("DELETE FROM items WHERE id = ?");
    $stmt->execute([$id]);

    $_SESSION['message'] = "Item deleted successfully";
    header("Location: index.php");
    exit();
} catch (PDOException $e) {
    $_SESSION['error'] = "Error deleting item";
    header("Location: index.php");
    exit();
}
?>
