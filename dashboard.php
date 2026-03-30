<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();

$pageTitle = 'Табло';
$db = getDB();

// ========== DATE RANGE HANDLING ==========
$dateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-7 days'));
$dateTo = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

// ========== FETCH STATISTICS ==========

// Sales in date range
$salesData = $db->prepare("
    SELECT DATE(created_at) as date, SUM(total_price) as total
    FROM sales
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY date ASC
");
$salesData->execute([$dateFrom, $dateTo]);
$salesData = $salesData->fetchAll();

$salesLabels = [];
$salesValues = [];
foreach ($salesData as $row) {
    $salesLabels[] = date('d.m', strtotime($row['date']));
    $salesValues[] = (float)$row['total'];
}

// Orders by status
$ordersData = $db->query("
    SELECT status, COUNT(*) as count
    FROM orders
    GROUP BY status
")->fetchAll();

$ordersMap = ['new' => 0, 'pending' => 0, 'in_production' => 0, 'completed' => 0];
foreach ($ordersData as $row) {
    if (isset($ordersMap[$row['status']])) {
        $ordersMap[$row['status']] = (int)$row['count'];
    }
}
$ordersValues = array_values($ordersMap);
$ordersLabels = ['Нови', 'Чакащи', 'В производство', 'Завършени'];

// Production in date range
$productionData = $db->prepare("
    SELECT DATE(created_at) as date, SUM(produced_rolls) as total
    FROM work_orders
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY date ASC
");
$productionData->execute([$dateFrom, $dateTo]);
$productionData = $productionData->fetchAll();

$productionLabels = [];
$productionValues = [];
foreach ($productionData as $row) {
    $productionLabels[] = date('d.m', strtotime($row['date']));
    $productionValues[] = (float)$row['total'];
}

// Revenue vs Cost - always last 6 months
$revenueData = $db->query("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        SUM(total_price) as revenue,
        SUM(total_cost) as cost
    FROM sales
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY month
    ORDER BY month ASC
")->fetchAll();

$revenueLabels = [];
$revenueValues = [];
$costValues = [];
foreach ($revenueData as $row) {
    $revenueLabels[] = date('m/Y', strtotime($row['month'] . '-01'));
    $revenueValues[] = (float)$row['revenue'];
    $costValues[] = (float)$row['cost'];
}

// Top 5 clients - always last 3 months
$topClients = $db->query("
    SELECT c.name, SUM(s.total_price) as total
    FROM sales s
    JOIN clients c ON s.client_id = c.id
    WHERE s.created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
    GROUP BY s.client_id
    ORDER BY total DESC
    LIMIT 5
")->fetchAll();

$clientLabels = [];
$clientValues = [];
foreach ($topClients as $row) {
    $clientLabels[] = $row['name'];
    $clientValues[] = (float)$row['total'];
}

// Quick stats
$stats = [
    'total_sales' => $db->query("SELECT COALESCE(SUM(total_price), 0) FROM sales WHERE MONTH(created_at) = MONTH(CURDATE())")->fetchColumn(),
    'total_orders' => $db->query("SELECT COUNT(*) FROM orders WHERE status IN ('new', 'pending', 'in_production')")->fetchColumn(),
    'total_clients' => $db->query("SELECT COUNT(*) FROM clients")->fetchColumn(),
    'produced_rolls_today' => $db->query("SELECT COALESCE(SUM(produced_rolls), 0) FROM work_orders WHERE DATE(created_at) = CURDATE()")->fetchColumn()
];

// ========== INVENTORY STATS ==========

// Low stock counts
$inventoryStats = [
    'low_stock_rolls' => $db->query("SELECT COUNT(*) FROM rolls WHERE remaining_length < 100 AND status = 'available'")->fetchColumn(),
    'reserved_rolls' => $db->query("SELECT COUNT(*) FROM rolls WHERE reserved_length > 0")->fetchColumn(),
    'ready_labels' => $db->query("SELECT COUNT(*) FROM labels WHERE status = 'available' AND quantity > 0")->fetchColumn(),
    'low_stock_labels' => $db->query("SELECT COUNT(*) FROM labels WHERE quantity < 10000 AND status = 'available'")->fetchColumn(),
    'low_stock_ribbons' => $db->query("SELECT COUNT(*) FROM ribbons WHERE remaining_length < 50 AND status = 'available'")->fetchColumn(),
];

include __DIR__ . '/includes/header.php';
?>

<!-- Date Range Filter -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row align-items-end">
            <div class="col-md-4">
                <label class="form-label">От дата:</label>
                <input type="date" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">До дата:</label>
                <input type="date" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-navy">
                    <i class="bi bi-funnel"></i> Филтрирай
                </button>
                <a href="dashboard.php" class="btn btn-outline-secondary">Нулирай</a>
            </div>
        </form>
    </div>
</div>

<!-- Quick Stats -->
<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-cash-coin text-success" style="font-size: 40px;"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <div class="text-muted small">Продажби този месец</div>
                        <h4 class="mb-0">€<?= number_format($stats['total_sales'], 2) ?></h4>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-clipboard2-pulse text-primary" style="font-size: 40px;"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <div class="text-muted small">Активни поръчки</div>
                        <h4 class="mb-0"><?= $stats['total_orders'] ?></h4>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-people-fill text-info" style="font-size: 40px;"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <div class="text-muted small">Общо клиенти</div>
                        <h4 class="mb-0"><?= $stats['total_clients'] ?></h4>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-gear-fill text-warning" style="font-size: 40px;"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <div class="text-muted small">Произведени днес</div>
                        <h4 class="mb-0"><?= $stats['produced_rolls_today'] ?> ролки</h4>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row 1 -->
<div class="row mb-4">
    <!-- Sales Chart -->
    <div class="col-lg-8 mb-3">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Продажби (<?= date('d.m.Y', strtotime($dateFrom)) ?> - <?= date('d.m.Y', strtotime($dateTo)) ?>)</h6>
            </div>
            <div class="card-body">
                <div style="height: 300px;">
                    <canvas id="salesChart" data-chart="sales" data-chart-data="salesData"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Orders Status Chart -->
    <div class="col-lg-4 mb-3">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Поръчки по статус</h6>
            </div>
            <div class="card-body">
                <div style="height: 300px;">
                    <canvas id="ordersChart" data-chart="orders" data-chart-data="ordersData"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row 2 -->
<div class="row mb-4">
    <!-- Production Chart -->
    <div class="col-lg-6 mb-3">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Производство - ролки (<?= date('d.m.Y', strtotime($dateFrom)) ?> - <?= date('d.m.Y', strtotime($dateTo)) ?>)</h6>
            </div>
            <div class="card-body">
                <div style="height: 250px;">
                    <canvas id="productionChart" data-chart="production" data-chart-data="productionData"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Top Clients Chart -->
    <div class="col-lg-6 mb-3">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Топ 5 клиента (последните 3 месеца)</h6>
            </div>
            <div class="card-body">
                <div style="height: 250px;">
                    <canvas id="clientsChart" data-chart="clients" data-chart-data="clientsData"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Revenue Chart -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Приходи vs Разходи (последните 6 месеца)</h6>
            </div>
            <div class="card-body">
                <div style="height: 300px;">
                    <canvas id="revenueChart" data-chart="revenue" data-chart-data="revenueData"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Inventory Cards (Clickable) -->
<div class="row">
    

    <!-- Rolls in Stock -->
    <div class="col-md-4 mb-3">
        <a href="modules/inventory/rolls.php" class="text-decoration-none">
            <div class="card hover-lift" style="cursor: pointer;">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="rounded-circle p-3" style="background: rgba(59, 130, 246, 0.1);">
                                <i class="bi bi-circle" style="font-size: 32px; color: #3b82f6;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-0"><?= $inventoryStats['reserved_rolls'] ?></h3>
                            <div class="text-muted">Рулони в склад</div>
                        </div>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <!-- Ready Labels -->
    <div class="col-md-4 mb-3">
        <a href="modules/inventory/labels.php?status=available" class="text-decoration-none">
            <div class="card hover-lift" style="cursor: pointer;">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="rounded-circle p-3" style="background: rgba(16, 185, 129, 0.1);">
                                <i class="bi bi-tag-fill" style="font-size: 32px; color: #10b981;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-0"><?= $inventoryStats['ready_labels'] ?></h3>
                            <div class="text-muted">Ролки готови етикети</div>
                        </div>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <!-- Reserved Rolls -->
    <div class="col-md-4 mb-3">
        <a href="modules/inventory/rolls.php?status=reserved" class="text-decoration-none">
            <div class="card hover-lift" style="cursor: pointer;">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="rounded-circle p-3" style="background: rgba(239, 68, 68, 0.1);">
                                <i class="bi bi-lock-fill" style="font-size: 32px; color: #ef4444;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-0"><?= $inventoryStats['reserved_rolls'] ?></h3>
                            <div class="text-muted">Резервирани рулони</div>
                        </div>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <!-- Low Stock Labels -->
    <div class="col-md-4 mb-3">
        <a href="modules/inventory/labels.php?low_stock=1" class="text-decoration-none">
            <div class="card hover-lift" style="cursor: pointer;">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="rounded-circle p-3" style="background: rgba(16, 185, 129, 0.1);">
                                <i class="bi bi-tag" style="font-size: 32px; color: #10b981;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-0"><?= $inventoryStats['low_stock_labels'] ?></h3>
                            <div class="text-muted">Етикети с нисък запас</div>
                        </div>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <!-- Low Stock Rolls -->
    <div class="col-md-4 mb-3">
        <a href="modules/inventory/rolls.php?low_stock=1" class="text-decoration-none">
            <div class="card hover-lift" style="cursor: pointer;">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="rounded-circle p-3" style="background: rgba(234, 179, 8, 0.1);">
                                <i class="bi bi-exclamation-triangle-fill" style="font-size: 32px; color: #eab308;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-0"><?= $inventoryStats['low_stock_rolls'] ?></h3>
                            <div class="text-muted">Рулони с нисък запас</div>
                        </div>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <!-- Low Stock Ribbons -->
    <div class="col-md-4 mb-3">
        <a href="modules/inventory/ribbons.php?low_stock=1" class="text-decoration-none">
            <div class="card hover-lift" style="cursor: pointer;">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="rounded-circle p-3" style="background: rgba(59, 130, 246, 0.1);">
                                <i class="bi bi-upc-scan" style="font-size: 32px; color: #3b82f6;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-0"><?= $inventoryStats['low_stock_ribbons'] ?></h3>
                            <div class="text-muted">Ленти с нисък запас</div>
                        </div>
                    </div>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Chart Data (hidden JSON) -->
<script type="application/json" id="salesData">
<?= json_encode(['labels' => $salesLabels, 'values' => $salesValues]) ?>
</script>

<script type="application/json" id="ordersData">
<?= json_encode(['labels' => $ordersLabels, 'values' => $ordersValues]) ?>
</script>

<script type="application/json" id="productionData">
<?= json_encode(['labels' => $productionLabels, 'values' => $productionValues]) ?>
</script>

<script type="application/json" id="revenueData">
<?= json_encode(['labels' => $revenueLabels, 'revenue' => $revenueValues, 'cost' => $costValues]) ?>
</script>

<script type="application/json" id="clientsData">
<?= json_encode(['labels' => $clientLabels, 'values' => $clientValues]) ?>
</script>

<!-- Chart.js Library -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<!-- Dashboard Charts JS -->
<script src="<?= BASE_URL ?>/assets/js/dashboard-charts.js"></script>

<style>
.hover-lift {
    transition: transform 0.2s, box-shadow 0.2s;
}

.hover-lift:hover {
    transform: translateY(-4px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
