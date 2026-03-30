<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();

$pageTitle = 'Табло';
$db = getDB();

// ========== FETCH STATISTICS ==========

// Last 7 days sales
$salesData = $db->query("
    SELECT DATE(created_at) as date, SUM(total_price) as total
    FROM sales
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date ASC
")->fetchAll();

$salesLabels = [];
$salesValues = [];
foreach ($salesData as $row) {
    $salesLabels[] = date('d.m', strtotime($row['date']));
    $salesValues[] = (float)$row['total'];
}

// Orders by status (CORRECT statuses: new, pending, in_production, completed)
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

// Production last 7 days (using work_orders)
$productionData = $db->query("
    SELECT DATE(created_at) as date, SUM(produced_rolls) as total
    FROM work_orders
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date ASC
")->fetchAll();

$productionLabels = [];
$productionValues = [];
foreach ($productionData as $row) {
    $productionLabels[] = date('d.m', strtotime($row['date']));
    $productionValues[] = (float)$row['total']; // Брой ролки
}

// Revenue vs Cost last 6 months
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

// Top 5 clients by sales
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
    'pending_orders' => $db->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn(),
    'active_work_orders' => $db->query("SELECT COUNT(*) FROM work_orders WHERE status IN ('new', 'working')")->fetchColumn(),
    'produced_rolls_today' => $db->query("SELECT COALESCE(SUM(produced_rolls), 0) FROM work_orders WHERE DATE(created_at) = CURDATE()")->fetchColumn()
];

include __DIR__ . '/includes/header.php';
?>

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
                <h6 class="mb-0">Продажби (последните 7 дни)</h6>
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
                <h6 class="mb-0">Производство - ролки (последните 7 дни)</h6>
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
<div class="row">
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
<!-- ВАЖНО: За production БЕЗ интернет, свали локално! -->
<!-- Свали от: https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js -->
<!-- Запази в: assets/js/chart.min.js -->
<!-- После промени на: <script src="<?= BASE_URL ?>/assets/js/chart.min.js"></script> -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<!-- Dashboard Charts JS -->
<script src="<?= BASE_URL ?>/assets/js/dashboard-charts.js"></script>

<?php include __DIR__ . '/includes/footer.php'; ?>
