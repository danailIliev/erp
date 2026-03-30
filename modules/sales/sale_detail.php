<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$saleId = (int)get('id', 0);

if (!$saleId) {
    redirect('sales.php');
}

$db = getDB();

// Get sale
$stmt = $db->prepare(
    "SELECT s.*, 
            c.name AS client_name,
            c.email AS client_email,
            c.phone AS client_phone,
            c.address AS client_address,
            e.first_name, e.last_name
     FROM sales s
     JOIN clients c ON c.id = s.client_id
     JOIN employees e ON e.id = s.created_by
     WHERE s.id = ?"
);
$stmt->execute([$saleId]);
$sale = $stmt->fetch();

if (!$sale) {
    setFlash('danger', 'Продажбата не е намерена!');
    redirect('sales.php');
}

$pageTitle = 'Продажба ' . $sale['sale_number'];

// Get sale items with ribbon info
$stmt = $db->prepare(
    "SELECT si.*, r.code AS ribbon_code
     FROM sale_items si
     LEFT JOIN ribbons r ON r.id = si.ribbon_id
     WHERE si.sale_id = ? 
     ORDER BY si.position"
);
$stmt->execute([$saleId]);
$items = $stmt->fetchAll();

// Get batches for each label item
$itemBatches = [];
foreach ($items as $item) {
    if ($item['item_type'] === 'labels') {
        $stmt = $db->prepare(
            "SELECT sib.*, l.code AS label_code
             FROM sale_item_batches sib
             JOIN labels l ON l.id = sib.label_id
             WHERE sib.sale_item_id = ?"
        );
        $stmt->execute([$item['id']]);
        $itemBatches[$item['id']] = $stmt->fetchAll();
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-receipt"></i> <?= $pageTitle ?></h1>
        <p class="text-muted">Детайли на продажба</p>
    </div>
    <div>
        <a href="sales.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i> Назад
        </a>
        <?php if ($sale['status'] === 'confirmed'): ?>
        <button class="btn btn-warning" onclick="alert('Функционалността за фактуриране предстои')">
            <i class="bi bi-file-earmark-text"></i> Фактурирай
        </button>
        <?php endif; ?>
    </div>
</div>

<div class="row">
    <!-- Left column -->
    <div class="col-lg-8">
        <!-- Sale info -->
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-info-circle"></i> Информация</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <strong>Номер:</strong><br>
                        <h4><?= e($sale['sale_number']) ?></h4>
                    </div>
                    <div class="col-md-6">
                        <strong>Статус:</strong><br>
                        <?php
                        $statusColors = [
                            'draft' => 'secondary',
                            'confirmed' => 'success',
                            'invoiced' => 'warning',
                            'cancelled' => 'danger'
                        ];
                        $statusLabels = [
                            'draft' => 'Чернова',
                            'confirmed' => 'Потвърдена',
                            'invoiced' => 'Фактурирана',
                            'cancelled' => 'Отказана'
                        ];
                        $statusColor = $statusColors[$sale['status']] ?? 'secondary';
                        $statusLabel = $statusLabels[$sale['status']] ?? $sale['status'];
                        ?>
                        <h4><span class="badge bg-<?= $statusColor ?>"><?= $statusLabel ?></span></h4>
                    </div>
                    <div class="col-md-6">
                        <strong>Дата:</strong><br>
                        <?= date('d.m.Y H:i', strtotime($sale['created_at'])) ?>
                    </div>
                    <div class="col-md-6">
                        <strong>Създадена от:</strong><br>
                        <?= e($sale['first_name']) ?> <?= e($sale['last_name']) ?>
                    </div>
                    <?php if ($sale['notes']): ?>
                    <div class="col-12">
                        <strong>Бележки:</strong><br>
                        <?= nl2br(e($sale['notes'])) ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Sale items -->
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-list-ol"></i> Позиции (<?= count($items) ?>)</h5>
            </div>
            <div class="card-body">
                <?php foreach ($items as $idx => $item): ?>
                <div class="card mb-3 <?= $idx === count($items) - 1 ? 'mb-0' : '' ?>">
                    <div class="card-header bg-light">
                        <div class="d-flex justify-content-between align-items-center">
                            <h6 class="mb-0">Позиция <?= $item['position'] ?>: <?= e($item['description']) ?></h6>
                            <span class="badge bg-<?= $item['item_type'] === 'labels' ? 'primary' : 'secondary' ?>">
                                <?= $item['item_type'] === 'labels' ? 'Етикети' : 'Друго' ?>
                            </span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <dl class="row mb-0">
                                    <dt class="col-sm-5">Количество:</dt>
                                    <dd class="col-sm-7"><?= number_format($item['quantity'], 2) ?> <?= e($item['unit']) ?></dd>
                                    
                                    <dt class="col-sm-5">Себестойност:</dt>
                                    <dd class="col-sm-7">
                                        €<?= fNum($item['cost_price'], 4) ?> / <?= e($item['unit']) ?>
                                        <br><small class="text-muted">Общо: €<?= fNum($item['subtotal_cost'], 2) ?></small>
                                    </dd>
                                    
                                    <dt class="col-sm-5">Продажна цена:</dt>
                                    <dd class="col-sm-7">
                                        €<?= fNum($item['sale_price'], 4) ?> / <?= e($item['unit']) ?>
                                        <br><small class="text-success">Общо: €<?= fNum($item['subtotal_price'], 2) ?></small>
                                    </dd>
                                </dl>
                            </div>
                            <div class="col-md-6">
                                <div class="alert alert-warning mb-0">
                                    <h6>Печалба на позицията:</h6>
                                    <h4 class="mb-0">€<?= fNum($item['subtotal_profit'], 2) ?></h4>
                                    <small>
                                        <?php 
                                        $itemProfitPercent = $item['subtotal_cost'] > 0 
                                            ? ($item['subtotal_profit'] / $item['subtotal_cost']) * 100 
                                            : 0;
                                        ?>
                                        <?= fNum($itemProfitPercent, 1) ?>%
                                    </small>
                                </div>
                            </div>
                        </div>
                        
                        <?php if ($item['item_type'] === 'labels' && isset($itemBatches[$item['id']])): ?>
                        <hr>
                        <h6 class="mb-2">Партиди:</h6>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>КОД</th>
                                        <th>Количество</th>
                                        <th>Цена €/1000</th>
                                        <th>Себестойност</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($itemBatches[$item['id']] as $batch): ?>
                                    <tr>
                                        <td><strong><?= e($batch['label_code']) ?></strong></td>
                                        <td><?= number_format($batch['quantity']) ?> бр.</td>
                                        <td>€<?= fNum($batch['cost_per_1000'], 2) ?></td>
                                        <td>€<?= fNum($batch['subtotal_cost'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($item['has_print'] && $item['ribbon_cost']): ?>
                        <hr>
                        <div class="alert alert-info mb-0">
                            <strong>Transfer печат:</strong><br>
                            Ribbon: <?= $item['ribbon_code'] ? e($item['ribbon_code']) . ' - ' : '' ?><?= fNum($item['ribbon_meters'], 2) ?>м <br>
                            Цена: €<?= fNum($item['ribbon_cost'], 2) ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    
    <!-- Right column -->
    <div class="col-lg-4">
        <!-- Client info -->
        <div class="card mb-3">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-person"></i> Клиент</h6>
            </div>
            <div class="card-body">
                <h5><?= e($sale['client_name']) ?></h5>
                
                <?php if ($sale['client_email']): ?>
                <p class="mb-1">
                    <i class="bi bi-envelope"></i>
                    <a href="mailto:<?= e($sale['client_email']) ?>">
                        <?= e($sale['client_email']) ?>
                    </a>
                </p>
                <?php endif; ?>
                
                <?php if ($sale['client_phone']): ?>
                <p class="mb-1">
                    <i class="bi bi-telephone"></i>
                    <?= e($sale['client_phone']) ?>
                </p>
                <?php endif; ?>
                
                <?php if ($sale['client_address']): ?>
                <p class="mb-0">
                    <i class="bi bi-geo-alt"></i>
                    <?= nl2br(e($sale['client_address'])) ?>
                </p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Summary -->
        <div class="card">
            <div class="card-header bg-navy text-white">
                <h6 class="mb-0"><i class="bi bi-calculator"></i> Обобщение</h6>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span>Позиции:</span>
                    <strong><?= count($items) ?></strong>
                </div>
                <hr>
                <div class="d-flex justify-content-between mb-2">
                    <span>Себестойност:</span>
                    <strong>€<?= fNum($sale['total_cost'], 2) ?></strong>
                </div>
                <div class="d-flex justify-content-between mb-3">
                    <span>Продажна цена:</span>
                    <strong class="text-success">€<?= fNum($sale['total_price'], 2) ?></strong>
                </div>
                <hr>
                <div class="d-flex justify-content-between">
                    <h5 class="mb-0">Печалба:</h5>
                    <div class="text-end">
                        <h4 class="mb-0 text-warning">€<?= fNum($sale['total_profit'], 2) ?></h4>
                        <small class="text-muted"><?= fNum($sale['profit_percent'], 1) ?>%</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
