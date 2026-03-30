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

// ========== LOW STOCK ITEMS ==========

// Rolls with low stock (remaining < 100m for example, or use stock_thresholds if configured)
$lowStockRolls = $db->query("
    SELECT r.code, r.remaining_length, r.width, rm.name as material_name
    FROM rolls r
    JOIN raw_materials rm ON r.material_id = rm.id
    WHERE r.remaining_length < 100 AND r.status = 'available'
    ORDER BY r.remaining_length ASC
    LIMIT 10
")->fetchAll();

// Reserved rolls
$reservedRolls = $db->query("
    SELECT r.code, r.reserved_length, r.width, rm.name as material_name
    FROM rolls r
    JOIN raw_materials rm ON r.material_id = rm.id
    WHERE r.reserved_length > 0
    ORDER BY r.reserved_length DESC
    LIMIT 10
")->fetchAll();

// Labels with low stock (quantity < 10000 for example)
$lowStockLabels = $db->query("
    SELECT l.code, l.name, l.quantity, lt.name as template_name
    FROM labels l
    LEFT JOIN label_templates lt ON l.template_id = lt.id
    WHERE l.quantity < 10000 AND l.status = 'available'
    ORDER BY l.quantity ASC
    LIMIT 10
")->fetchAll();

// Ribbons with low stock (remaining_length < 50m for example)
$lowStockRibbons = $db->query("
    SELECT r.code, r.remaining_length, r.width, rt.name as type_name
    FROM ribbons r
    JOIN ribbon_types rt ON r.ribbon_type_id = rt.id
    WHERE r.remaining_length < 50 AND r.status = 'available'
    ORDER BY r.remaining_length ASC
    LIMIT 10
")->fetchAll();

// Available labels (готови етикети)
$availableLabels = $db->query("
    SELECT l.code, l.name, l.quantity, l.production_date, lt.name as template_name
    FROM labels l
    LEFT JOIN label_templates lt ON l.template_id = lt.id
    WHERE l.status = 'available' AND l.quantity > 0
    ORDER BY l.production_date DESC
    LIMIT 10
")->fetchAll();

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

<!-- Low Stock & Availability Section -->
<div class="row mb-4">
    <!-- Low Stock Rolls -->
    <div class="col-lg-6 mb-3">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">⚠️ Рулони с нисък запас</h6>
                <span class="badge bg-warning"><?= count($lowStockRolls) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($lowStockRolls)): ?>
                    <div class="p-3 text-muted text-center">Няма рулони с нисък запас</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Код</th>
                                    <th>Материал</th>
                                    <th>Ширина</th>
                                    <th>Остават</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lowStockRolls as $roll): ?>
                                <tr>
                                    <td><strong><?= e($roll['code']) ?></strong></td>
                                    <td><?= e($roll['material_name']) ?></td>
                                    <td><?= e($roll['width']) ?>mm</td>
                                    <td><span class="badge bg-warning"><?= number_format($roll['remaining_length'], 1) ?>м</span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Reserved Rolls -->
    <div class="col-lg-6 mb-3">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">🔒 Резервирани рулони</h6>
                <span class="badge bg-info"><?= count($reservedRolls) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($reservedRolls)): ?>
                    <div class="p-3 text-muted text-center">Няма резервирани рулони</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Код</th>
                                    <th>Материал</th>
                                    <th>Ширина</th>
                                    <th>Резервирани</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reservedRolls as $roll): ?>
                                <tr>
                                    <td><strong><?= e($roll['code']) ?></strong></td>
                                    <td><?= e($roll['material_name']) ?></td>
                                    <td><?= e($roll['width']) ?>mm</td>
                                    <td><span class="badge bg-info"><?= number_format($roll['reserved_length'], 1) ?>м</span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Low Stock Labels & Ribbons -->
<div class="row mb-4">
    <!-- Low Stock Labels -->
    <div class="col-lg-6 mb-3">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">⚠️ Етикети с нисък запас</h6>
                <span class="badge bg-warning"><?= count($lowStockLabels) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($lowStockLabels)): ?>
                    <div class="p-3 text-muted text-center">Няма етикети с нисък запас</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Код</th>
                                    <th>Име</th>
                                    <th>Количество</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lowStockLabels as $label): ?>
                                <tr>
                                    <td><strong><?= e($label['code']) ?></strong></td>
                                    <td><?= e($label['name'] ?: $label['template_name']) ?></td>
                                    <td><span class="badge bg-warning"><?= number_format($label['quantity']) ?> бр.</span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Low Stock Ribbons -->
    <div class="col-lg-6 mb-3">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">⚠️ Ленти с нисък запас</h6>
                <span class="badge bg-warning"><?= count($lowStockRibbons) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($lowStockRibbons)): ?>
                    <div class="p-3 text-muted text-center">Няма ленти с нисък запас</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Код</th>
                                    <th>Тип</th>
                                    <th>Ширина</th>
                                    <th>Остават</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lowStockRibbons as $ribbon): ?>
                                <tr>
                                    <td><strong><?= e($ribbon['code']) ?></strong></td>
                                    <td><?= e($ribbon['type_name']) ?></td>
                                    <td><?= number_format($ribbon['width'], 0) ?>mm</td>
                                    <td><span class="badge bg-warning"><?= number_format($ribbon['remaining_length'], 1) ?>м</span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Available Labels -->
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">✅ Готови етикети</h6>
                <span class="badge bg-success"><?= count($availableLabels) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($availableLabels)): ?>
                    <div class="p-3 text-muted text-center">Няма готови етикети</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Код</th>
                                    <th>Име/Шаблон</th>
                                    <th>Количество</th>
                                    <th>Дата производство</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($availableLabels as $label): ?>
                                <tr>
                                    <td><strong><?= e($label['code']) ?></strong></td>
                                    <td><?= e($label['name'] ?: $label['template_name']) ?></td>
                                    <td><span class="badge bg-success"><?= number_format($label['quantity']) ?> бр.</span></td>
                                    <td><?= $label['production_date'] ? date('d.m.Y', strtotime($label['production_date'])) : '-' ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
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
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<!-- Dashboard Charts JS -->
<script src="<?= BASE_URL ?>/assets/js/dashboard-charts.js"></script>

<?php include __DIR__ . '/includes/footer.php'; ?>
