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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = isset($_POST['name']) ? trim($_POST['name']) : '';
    $sku = isset($_POST['sku']) ? trim($_POST['sku']) : '';
    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 0;
    $price = isset($_POST['price']) ? (float)$_POST['price'] : 0;

    // ✅ Basic validation
    if ($id <= 0 || empty($name) || empty($sku) || $quantity < 0 || $price < 0) {
        header("Location: edit.php?id=$id&error=Invalid input data");
        exit();
    }

    try {
        // Check if SKU is already used by another item
        $checkStmt = $pdo->prepare("SELECT id FROM items WHERE sku = ? AND id != ?");
        $checkStmt->execute([$sku, $id]);
        if ($checkStmt->fetch()) {
            header("Location: edit.php?id=$id&error=SKU already exists");
            exit();
        }

        // Update item
        $stmt = $pdo->prepare("UPDATE items SET name = ?, sku = ?, quantity = ?, price = ? WHERE id = ?");
        $stmt->execute([$name, $sku, $quantity, $price, $id]);

        $_SESSION['message'] = "Item updated successfully";
        header("Location: index.php");
        exit();
    } catch (PDOException $e) {
        header("Location: edit.php?id=$id&error=Error updating item");
        exit();
    }
} else {
    header("Location: index.php");
    exit();
}
?>
