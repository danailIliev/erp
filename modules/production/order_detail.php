<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$orderId = (int)get('id');
if (!$orderId) {
    redirect('orders.php');
}

$db = getDB();

// GET order
$stmt = $db->prepare(
    "SELECT o.*, 
            c.name AS client_name, c.vat AS client_vat,
            mc.name AS material_name,
            d.width AS die_width, d.height AS die_height, d.shaft_number,
            CONCAT(e.first_name, ' ', e.last_name) AS employee_name
     FROM orders o
     JOIN clients c ON c.id = o.client_id
     JOIN material_categories mc ON mc.id = o.material_category_id
     LEFT JOIN dies d ON d.id = o.die_id
     JOIN employees e ON e.id = o.employee_id
     WHERE o.id = ?"
);
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    setFlash('danger', 'Поръчката не е намерена!');
    redirect('orders.php');
}

$pageTitle = 'Поръчка #' . $orderId;

// Reservations
$reservations = $db->prepare(
    "SELECT r.*, 
            ro.code, ro.width,
            m.name AS material_name,
            CONCAT(e.first_name, ' ', e.last_name) AS reserved_by
     FROM reservations r
     JOIN rolls ro ON ro.id = r.roll_id
     JOIN raw_materials m ON m.id = ro.material_id
     LEFT JOIN employees e ON e.id = r.created_by
     WHERE r.order_id = ? AND r.status = 'active'"
);
$reservations->execute([$orderId]);
$reservations = $reservations->fetchAll();

// Files
$files = $db->prepare("SELECT * FROM order_files WHERE order_id = ?");
$files->execute([$orderId]);
$files = $files->fetchAll();

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    if ($action === 'change_status') {
        $newStatus = post('new_status');
        
        $db->prepare("UPDATE orders SET status = ? WHERE id = ?")
           ->execute([$newStatus, $orderId]);
        
        setFlash('success', 'Статусът е променен!');
        redirect($_SERVER['PHP_SELF'] . '?id=' . $orderId);
    }
    
    elseif ($action === 'delete') {
        try {
            // Release reservations
            $db->prepare(
                "UPDATE rolls r
                 JOIN reservations res ON res.roll_id = r.id
                 SET r.reserved_length = r.reserved_length - res.reserved_length
                 WHERE res.order_id = ?"
            )->execute([$orderId]);
            
            // Delete reservations
            $db->prepare("DELETE FROM reservations WHERE order_id = ?")->execute([$orderId]);
            
            // Delete order
            $db->prepare("DELETE FROM orders WHERE id = ?")->execute([$orderId]);
            
            setFlash('success', 'Поръчката е изтрита!');
            redirect('orders.php');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
    }
}

$statusConfig = [
    'new' => ['Нова', 'primary'],
    'pending' => ['Изчакване', 'warning'],
    'in_production' => ['В производство', 'info'],
    'completed' => ['Приключена', 'success']
];
[$statusText, $statusColor] = $statusConfig[$order['status']] ?? ['—', 'secondary'];

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>
            <a href="orders.php" class="text-decoration-none text-muted">
                <i class="bi bi-arrow-left me-2"></i>
            </a>
            Поръчка #<?= $orderId ?>
        </h1>
        <span class="badge bg-<?= $statusColor ?> fs-6"><?= $statusText ?></span>
    </div>
    <div>
        <?php if ($order['status'] !== 'completed'): ?>
        <a href="order_create.php?id=<?= $orderId ?>" class="btn btn-outline-secondary">
            <i class="bi bi-pencil me-1"></i>Редакция
        </a>
        <?php endif; ?>
    </div>
</div>

<?php renderFlash(); ?>

<div class="row g-4">
    <!-- Лява колона -->
    <div class="col-lg-8">
        
        <!-- Детайли на поръчката -->
        <div class="card mb-3">
            <div class="card-header">
                <i class="bi bi-info-circle me-2"></i>Детайли на поръчката
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-0">Клиент</label>
                        <div><strong><?= e($order['client_name']) ?></strong></div>
                        <?php if ($order['client_vat']): ?>
                        <div class="small text-muted">ДДС: <?= e($order['client_vat']) ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-0">Материал</label>
                        <div><?= e($order['material_name']) ?></div>
                    </div>
                    
                    <div class="col-md-12">
                        <label class="form-label small text-muted mb-0">Име на етикет</label>
                        <div><strong><?= e($order['label_name']) ?></strong></div>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-0">Размер (Щанца)</label>
                        <div>
                            <?php if ($order['die_width'] && $order['die_height']): ?>
                            <?= fNum($order['die_width'], 0) ?> × <?= fNum($order['die_height'], 0) ?> мм
                            <?php else: ?>
                            —
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-0">ВАЛ</label>
                        <div>
                            <?php if ($order['shaft_number']): ?>
                            <span class="badge bg-primary"><?= e($order['shaft_number']) ?></span>
                            <?php else: ?>
                            —
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-0">Шпула</label>
                        <div><?= $order['core_diameter'] ?> мм</div>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-0">Етикети на ред</label>
                        <div><?= $order['labels_per_row'] ?></div>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-0">Етикети в ролка</label>
                        <div><?= fNum($order['labels_per_roll'], 0) ?></div>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-0">Общо ролки</label>
                        <div><strong><?= $order['total_rolls'] ?></strong></div>
                    </div>
                    
                    <?php if ($order['price']): ?>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-0">Цена</label>
                        <div>
                            <?= fNum($order['price'], 2) ?> €
                            <?php 
                            $priceLabels = [
                                'per_1000' => 'за 1000 бр.',
                                'per_roll' => 'за ролка',
                                'per_piece' => 'за брой'
                            ];
                            ?>
                            <small class="text-muted">(<?= $priceLabels[$order['price_unit']] ?? '' ?>)</small>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-0">С печат</label>
                        <div>
                            <?php if ($order['has_print']): ?>
                            <span class="badge bg-secondary">Да</span>
                            <?php else: ?>
                            <span class="text-muted">Чист етикет</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if ($order['deadline']): ?>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-0">Срок за изработка</label>
                        <div><?= fDate($order['deadline']) ?></div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($order['notes']): ?>
                    <div class="col-md-12">
                        <label class="form-label small text-muted mb-0">Забележки</label>
                        <div class="alert alert-info mb-0"><?= nl2br(e($order['notes'])) ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Резервирани рулони -->
        <?php if (!empty($reservations)): ?>
        <div class="card mb-3">
            <div class="card-header">
                <i class="bi bi-lock me-2"></i>Резервирани рулони
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>КОД</th>
                            <th>Материал</th>
                            <th>Широчина</th>
                            <th>Резервирани метри</th>
                            <th>Резервирал</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($reservations as $res): ?>
                        <tr>
                            <td><code><?= e($res['code']) ?></code></td>
                            <td><?= e($res['material_name']) ?></td>
                            <td><?= fNum($res['width'], 0) ?> мм</td>
                            <td><strong><?= fNum($res['reserved_length'], 2) ?> м</strong></td>
                            <td><?= e($res['reserved_by']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Файлове -->
        <?php if (!empty($files)): ?>
        <div class="card mb-3">
            <div class="card-header">
                <i class="bi bi-paperclip me-2"></i>Прикачени файлове
            </div>
            <div class="list-group list-group-flush">
                <?php foreach ($files as $file): ?>
                <a href="<?= BASE_URL ?>/assets/uploads/<?= e($file['filepath']) ?>" 
                   target="_blank" class="list-group-item list-group-item-action">
                    <i class="bi bi-file-earmark me-2"></i><?= e($file['filename']) ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
    </div>
    
    <!-- Дясна колона -->
    <div class="col-lg-4">
        
        <!-- Метаданни -->
        <div class="card mb-3">
            <div class="card-header">
                <i class="bi bi-clock-history me-2"></i>Информация
            </div>
            <div class="card-body">
                <div class="mb-2">
                    <small class="text-muted">Създадена</small>
                    <div><?= fDate($order['created_at'], 'd.m.Y H:i') ?></div>
                </div>
                <div class="mb-2">
                    <small class="text-muted">Създал</small>
                    <div><?= e($order['employee_name']) ?></div>
                </div>
                <?php if ($order['completed_at']): ?>
                <div class="mb-2">
                    <small class="text-muted">Завършена</small>
                    <div><?= fDate($order['completed_at'], 'd.m.Y H:i') ?></div>
                </div>
                <?php endif; ?>
                <div>
                    <small class="text-muted">Прогрес</small>
                    <div><?= $order['completed_rolls'] ?> / <?= $order['total_rolls'] ?> ролки</div>
                    <?php 
                    $progress = $order['total_rolls'] > 0 ? round(($order['completed_rolls'] / $order['total_rolls']) * 100) : 0;
                    ?>
                    <div class="progress" style="height: 8px;">
                        <div class="progress-bar bg-info" style="width: <?= $progress ?>%"></div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Действия -->
        <div class="card mb-3">
            <div class="card-header">
                <i class="bi bi-gear me-2"></i>Действия
            </div>
            <div class="card-body">
                
                <?php if ($order['status'] === 'new'): ?>
                <form method="POST" class="mb-2">
                    <input type="hidden" name="action" value="change_status">
                    <input type="hidden" name="new_status" value="in_production">
                    <button type="submit" class="btn btn-info w-100">
                        <i class="bi bi-play me-1"></i>Започни производство
                    </button>
                </form>
                <?php endif; ?>
                
                <?php if ($order['status'] === 'pending'): ?>
                <form method="POST" class="mb-2">
                    <input type="hidden" name="action" value="change_status">
                    <input type="hidden" name="new_status" value="new">
                    <button type="submit" class="btn btn-success w-100">
                        <i class="bi bi-check me-1"></i>Премахни от изчакване
                    </button>
                </form>
                <?php endif; ?>
                
                <?php if ($order['status'] === 'in_production'): ?>
                <a href="../production/work_order.php?order_id=<?= $orderId ?>" class="btn btn-primary w-100 mb-2">
                    <i class="bi bi-clipboard-check me-1"></i>Работна карта
                </a>
                <?php endif; ?>
                
                <?php if ($order['status'] !== 'completed'): ?>
                <hr>
                <form method="POST" onsubmit="return confirm('Сигурни ли сте?')">
                    <input type="hidden" name="action" value="delete">
                    <button type="submit" class="btn btn-outline-danger w-100">
                        <i class="bi bi-trash me-1"></i>Изтрий поръчката
                    </button>
                </form>
                <?php endif; ?>
                
            </div>
        </div>
        
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
