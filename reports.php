<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'auth.php';
requireLogin();
require_once 'db_connect.php';

// Check user role
$isAdmin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$isManager = (isset($_SESSION['role']) && in_array($_SESSION['role'], ['manager', 'admin'], true));

// Default date range (last 30 days)
$endDate = date('Y-m-d');
$startDate = date('Y-m-d', strtotime('-30 days'));

// Handle date filter
if ($_SERVER['REQUEST_METHOD'] === 'GET' && 
    isset($_GET['start_date'], $_GET['end_date']) && 
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date']) && 
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date'])) {
    
    $startDate = $_GET['start_date'];
    $endDate   = $_GET['end_date'];
}

try {
    // Inventory summary
    $summaryStmt = $pdo->query("
        SELECT 
            COUNT(*) as total_items,
            SUM(quantity) as total_quantity,
            SUM(quantity * price) as total_value,
            SUM(CASE WHEN quantity = 0 THEN 1 ELSE 0 END) as out_of_stock,
            SUM(CASE WHEN quantity > 0 AND quantity <= min_stock_level THEN 1 ELSE 0 END) as low_stock
        FROM items
    ");
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

    // Transactions by type
    $transactionsStmt = $pdo->prepare("
        SELECT type, COUNT(*) as count, SUM(quantity) as total_quantity
        FROM transactions 
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY type
    ");
    $transactionsStmt->execute([$startDate, $endDate]);
    $transactionsByType = $transactionsStmt->fetchAll(PDO::FETCH_ASSOC);

    // Top items
    $topItemsStmt = $pdo->prepare("
        SELECT i.name, SUM(t.quantity) as total_quantity, COUNT(t.id) as transaction_count
        FROM transactions t
        JOIN items i ON t.item_id = i.id
        WHERE DATE(t.created_at) BETWEEN ? AND ?
        GROUP BY t.item_id
        ORDER BY total_quantity DESC
        LIMIT 10
    ");
    $topItemsStmt->execute([$startDate, $endDate]);
    $topItems = $topItemsStmt->fetchAll(PDO::FETCH_ASSOC);

    // Daily trends
    $dailyTrendsStmt = $pdo->prepare("
        SELECT DATE(created_at) as date, type, COUNT(*) as count, SUM(quantity) as total_quantity
        FROM transactions
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY DATE(created_at), type
        ORDER BY date
    ");
    $dailyTrendsStmt->execute([$startDate, $endDate]);
    $dailyTrends = $dailyTrendsStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error = "Error generating reports: " . htmlspecialchars($e->getMessage());
    $summary = [];
    $transactionsByType = [];
    $topItems = [];
    $dailyTrends = [];
}

// Prepare chart data
$incomingData = [];
$outgoingData = [];
$dates = [];

if (!empty($dailyTrends)) {
    $dates = array_unique(array_column($dailyTrends, 'date'));
    sort($dates);

    foreach ($dates as $date) {
        $incomingData[$date] = 0;
        $outgoingData[$date] = 0;
    }

    foreach ($dailyTrends as $trend) {
        if ($trend['type'] === 'in') {
            $incomingData[$trend['date']] = (int)$trend['total_quantity'];
        } elseif ($trend['type'] === 'out') {
            $outgoingData[$trend['date']] = (int)$trend['total_quantity'];
        }
    }
}

$message = $_GET['message'] ?? '';
$error   = $_GET['error'] ?? ($error ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Inventory Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { background-color: #f5f7fb; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .card { border-radius: 10px; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08); border: none; margin-bottom: 24px; }
        .btn-primary { background-color: #4361ee; border-color: #4361ee; }
        .btn-primary:hover { background-color: #3f37c9; border-color: #3f37c9; }
        .stats-card { border-left: 4px solid; }
        .stats-card.total { border-left-color: #4361ee; }
        .stats-card.quantity { border-left-color: #06d6a0; }
        .stats-card.value { border-left-color: #3a0ca3; }
        .stats-card.outofstock { border-left-color: #e63946; }
        .stats-card.lowstock { border-left-color: #ffd166; }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-chart-bar me-2"></i>Reports & Analytics</h2>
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

        <!-- Filter Form -->
        <div class="card mb-4">
            <div class="card-header bg-white">
                <i class="fas fa-filter me-2 text-primary"></i>Filter Reports
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Start Date</label>
                        <input type="date" name="start_date" class="form-control" value="<?php echo htmlspecialchars($startDate); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">End Date</label>
                        <input type="date" name="end_date" class="form-control" value="<?php echo htmlspecialchars($endDate); ?>" required>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary">Apply Filter</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="row">
            <div class="col-md-2 mb-3">
                <div class="card stats-card total"><div class="card-body"><h6 class="text-muted">Total Items</h6><h3><?php echo $summary['total_items'] ?? 0; ?></h3></div></div>
            </div>
            <div class="col-md-2 mb-3">
                <div class="card stats-card quantity"><div class="card-body"><h6 class="text-muted">Total Quantity</h6><h3><?php echo $summary['total_quantity'] ?? 0; ?></h3></div></div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card stats-card value"><div class="card-body"><h6 class="text-muted">Inventory Value</h6><h3>$<?php echo number_format($summary['total_value'] ?? 0, 2); ?></h3></div></div>
            </div>
            <div class="col-md-2 mb-3">
                <div class="card stats-card outofstock"><div class="card-body"><h6 class="text-muted">Out of Stock</h6><h3><?php echo $summary['out_of_stock'] ?? 0; ?></h3></div></div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card stats-card lowstock"><div class="card-body"><h6 class="text-muted">Low Stock Items</h6><h3><?php echo $summary['low_stock'] ?? 0; ?></h3></div></div>
            </div>
        </div>

        <!-- Charts -->
        <div class="row">
            <div class="col-md-6 mb-4">
                <div class="card"><div class="card-header bg-white"><i class="fas fa-chart-pie me-2 text-primary"></i>Transactions by Type</div>
                    <div class="card-body"><canvas id="transactionTypeChart" height="250"></canvas></div>
                </div>
            </div>
            <div class="col-md-6 mb-4">
                <div class="card"><div class="card-header bg-white"><i class="fas fa-chart-line me-2 text-primary"></i>Daily Transaction Trends</div>
                    <div class="card-body"><canvas id="dailyTrendsChart" height="250"></canvas></div>
                </div>
            </div>
        </div>

        <!-- Top Items -->
        <div class="card">
            <div class="card-header bg-white"><i class="fas fa-trophy me-2 text-primary"></i>Top 10 Items by Transaction Volume</div>
            <div class="card-body">
                <?php if (count($topItems) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead><tr><th>Item Name</th><th>Total Quantity</th><th>Transaction Count</th></tr></thead>
                            <tbody>
                                <?php foreach ($topItems as $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['name']); ?></td>
                                        <td><?php echo (int)$item['total_quantity']; ?></td>
                                        <td><?php echo (int)$item['transaction_count']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4"><i class="fas fa-info-circle fa-2x text-muted mb-3"></i><p class="text-muted">No transaction data available for the selected period.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Transaction Types Chart
        const typeCtx = document.getElementById('transactionTypeChart').getContext('2d');
        new Chart(typeCtx, {
            type: 'doughnut',
            data: {
                labels: ['Stock In', 'Stock Out'],
                datasets: [{
                    data: [
                        <?php 
                        $inCount = 0; $outCount = 0;
                        foreach ($transactionsByType as $type) {
                            if ($type['type'] === 'in') $inCount = $type['total_quantity'];
                            if ($type['type'] === 'out') $outCount = $type['total_quantity'];
                        }
                        echo (int)$inCount . ', ' . (int)$outCount;
                        ?>
                    ],
                    backgroundColor: ['#06d6a0', '#e63946'],
                    borderWidth: 0
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
        });

        // Daily Trends Chart
        const trendsCtx = document.getElementById('dailyTrendsChart').getContext('2d');
        new Chart(trendsCtx, {
            type: 'line',
            data: {
                labels: [<?php echo '"' . implode('","', $dates) . '"'; ?>],
                datasets: [
                    { label: 'Stock In', data: [<?php echo implode(',', $incomingData); ?>], backgroundColor: 'rgba(6,214,160,0.2)', borderColor: '#06d6a0', borderWidth: 2, tension: 0.3, fill: true },
                    { label: 'Stock Out', data: [<?php echo implode(',', $outgoingData); ?>], backgroundColor: 'rgba(230,57,70,0.2)', borderColor: '#e63946', borderWidth: 2, tension: 0.3, fill: true }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true } } }
        });
    </script>
</body>
</html>
