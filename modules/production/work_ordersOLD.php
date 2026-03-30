<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE, ROLE_OPERATOR);

$pageTitle = 'Работни карти';
$db = getDB();

// Get work orders with order details, grouped by VAL
$sql = "SELECT 
            wo.id AS work_order_id,
            wo.status AS wo_status,
            wo.produced_rolls,
            o.id AS order_id,
            o.label_name,
            o.core_diameter AS val,
            o.labels_per_roll,
            o.total_rolls,
            o.has_print,
            c.name AS client_name,
            mc.name AS material_name,
            d.width AS die_width,
            d.height AS die_height
        FROM work_orders wo
        JOIN orders o ON o.id = wo.order_id
        JOIN clients c ON c.id = o.client_id
        JOIN material_categories mc ON mc.id = o.material_category_id
        LEFT JOIN dies d ON d.id = o.die_id
        WHERE wo.status IN ('in_progress', 'paused')
        ORDER BY o.core_diameter, wo.id";

$stmt = $db->query($sql);
$workOrders = $stmt->fetchAll();

// Group by VAL
$groupedByVal = [];
foreach ($workOrders as $wo) {
    $val = $wo['val'] ?: 'Няма ВАЛ';
    if (!isset($groupedByVal[$val])) {
        $groupedByVal[$val] = [];
    }
    $groupedByVal[$val][] = $wo;
}

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-list-check"></i> <?= $pageTitle ?></h1>
        <p class="text-muted">Работни карти групирани по ВАЛ</p>
    </div>
</div>

<?php if (empty($groupedByVal)): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle"></i> Няма активни работни карти
    </div>
<?php else: ?>
    <?php foreach ($groupedByVal as $val => $orders): ?>
    <div class="card mb-4">
        <div class="card-header bg-navy text-white">
            <h4 class="mb-0">
                <i class="bi bi-gear-wide-connected"></i> ВАЛ: <?= $val ?>
            </h4>
        </div>
        <div class="card-body p-0">
            <?php foreach ($orders as $wo): ?>
            <div class="border-bottom p-3 <?= $wo['wo_status'] === 'paused' ? 'bg-warning bg-opacity-10' : '' ?>">
                <div class="row align-items-center">
                    <div class="col-md-2">
                        <span class="badge bg-dark fs-6">Поръчка №<?= $wo['order_id'] ?></span>
                        <?php if ($wo['wo_status'] === 'paused'): ?>
                        <br><span class="badge bg-warning text-dark mt-1">Пауза</span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="col-md-4">
                        <strong><?= e($wo['client_name']) ?></strong><br>
                        <small class="text-muted">
                            <?= e($wo['label_name']) ?> | 
                            <?= $wo['die_width'] ?>×<?= $wo['die_height'] ?>мм
                        </small>
                    </div>
                    
                    <div class="col-md-3">
                        <small class="text-muted">План:</small> <strong><?= $wo['total_rolls'] ?> ролки</strong><br>
                        <small class="text-muted">Изработени:</small> 
                        <strong class="text-success"><?= $wo['produced_rolls'] ?: 0 ?> ролки</strong>
                    </div>
                    
                    <div class="col-md-3 text-end">
                        <div class="btn-group">
                            <a href="work_order.php?id=<?= $wo['work_order_id'] ?>" 
                               class="btn btn-primary">
                                <i class="bi bi-play-fill"></i> Работи се
                            </a>
                            <a href="work_order_print.php?id=<?= $wo['work_order_id'] ?>" 
                               class="btn btn-outline-secondary" target="_blank">
                                <i class="bi bi-printer"></i> Печат
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
