<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();

$pageTitle = 'Табло';
$db = getDB();
$user = currentUser();

// Stats
$stats = [
    'active_orders' => $db->query("SELECT COUNT(*) FROM orders WHERE status IN ('new','pending','in_production')")->fetchColumn() ?? 0,
    'rolls_count' => $db->query("SELECT COUNT(*) FROM rolls WHERE remaining_length > 0")->fetchColumn() ?? 0,
    'labels_stock' => $db->query("SELECT COALESCE(SUM(stock_rolls),0) FROM labels WHERE stock_rolls > 0")->fetchColumn() ?? 0,
    'ribbons_count' => $db->query("SELECT COUNT(*) FROM ribbons WHERE remaining_length > 0")->fetchColumn() ?? 0,
];

// Recent orders
$recentOrders = $db->query(
    "SELECT o.id, o.label_name, o.status, o.deadline, o.created_at,
            c.name AS client_name,
            mc.name AS material_name
     FROM orders o
     JOIN clients c ON c.id = o.client_id
     JOIN material_categories mc ON mc.id = o.material_category_id
     ORDER BY o.created_at DESC
     LIMIT 5"
)->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Добро утро, <?= e($user['first_name']) ?> 👋</h1>
        <p class="text-muted mb-0">
            <?= fDate(date('Y-m-d'), 'l, d F Y') ?>
        </p>
    </div>
</div>

<?php renderFlash(); ?>

<!-- Stats Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-clipboard2-pulse fs-1 text-warning"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <div class="fs-3 fw-bold"><?= $stats['active_orders'] ?></div>
                        <div class="text-muted small">Активни поръчки</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-6 col-lg-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-circle fs-1 text-primary"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <div class="fs-3 fw-bold"><?= $stats['rolls_count'] ?></div>
                        <div class="text-muted small">Рулони в склад</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-6 col-lg-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-tags fs-1 text-success"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <div class="fs-3 fw-bold"><?= $stats['labels_stock'] ?></div>
                        <div class="text-muted small">Ролки етикети</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-6 col-lg-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="bi bi-upc-scan fs-1 text-info"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <div class="fs-3 fw-bold"><?= $stats['ribbons_count'] ?></div>
                        <div class="text-muted small">Ленти в склад</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Recent Orders -->
<?php if (!empty($recentOrders)): ?>
<div class="card">
    <div class="card-header">
        <i class="bi bi-clock-history me-2"></i>Последни поръчки
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Клиент</th>
                    <th>Етикет</th>
                    <th>Материал</th>
                    <th>Дата</th>
                    <th>Срок</th>
                    <th>Статус</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recentOrders as $order): 
                $statusLabels = [
                    'new' => ['Нова', 'primary'],
                    'pending' => ['Изчакване', 'warning'],
                    'in_production' => ['В производство', 'info'],
                    'completed' => ['Приключена', 'success']
                ];
                [$statusText, $statusColor] = $statusLabels[$order['status']] ?? ['—', 'secondary'];
            ?>
                <tr>
                    <td><?= $order['id'] ?></td>
                    <td><?= e($order['client_name']) ?></td>
                    <td><?= e($order['label_name']) ?></td>
                    <td><?= e($order['material_name']) ?></td>
                    <td><?= fDate($order['created_at']) ?></td>
                    <td><?= fDate($order['deadline']) ?></td>
                    <td>
                        <span class="badge bg-<?= $statusColor ?>"><?= $statusText ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="card-body text-center py-5">
        <i class="bi bi-inbox fs-1 text-muted d-block mb-3"></i>
        <p class="text-muted">Няма поръчки все още</p>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
