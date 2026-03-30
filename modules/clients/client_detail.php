<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$clientId = (int)get('id', 0);

if (!$clientId) {
    redirect('clients.php');
}

$db = getDB();

// Get client
$stmt = $db->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->execute([$clientId]);
$client = $stmt->fetch();

if (!$client) {
    setFlash('danger', 'Клиентът не е намерен!');
    redirect('clients.php');
}

$pageTitle = $client['name'];

// ========== POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    if ($action === 'add_price') {
        $templateId = (int)post('template_id');
        $pricePer1000 = (float)post('price_per_1000');
        $validFrom = post('valid_from') ?: date('Y-m-d');
        $notes = post('notes');
        
        $errors = validateRequired([
            'template_id' => 'Етикет',
            'price_per_1000' => 'Цена'
        ], $_POST);
        
        if (empty($errors)) {
            $db->beginTransaction();
            
            try {
                // Close old price if exists
                $db->prepare(
                    "UPDATE client_prices 
                     SET valid_to = DATE_SUB(?, INTERVAL 1 DAY)
                     WHERE client_id = ? AND template_id = ? AND valid_to IS NULL"
                )->execute([$validFrom, $clientId, $templateId]);
                
                // Insert new price
                $db->prepare(
                    "INSERT INTO client_prices 
                     (client_id, template_id, price_per_1000, valid_from, valid_to, notes, created_by)
                     VALUES (?, ?, ?, ?, NULL, ?, ?)"
                )->execute([
                    $clientId, $templateId, $pricePer1000, $validFrom, 
                    $notes, currentUser()['id']
                ]);
                
                $db->commit();
                setFlash('success', 'Цената е добавена успешно!');
                
            } catch (Exception $e) {
                $db->rollBack();
                setFlash('danger', 'Грешка: ' . $e->getMessage());
            }
        } else {
            foreach ($errors as $error) {
                setFlash('danger', $error);
            }
        }
        
        redirect($_SERVER['PHP_SELF'] . '?id=' . $clientId);
    }
    
    elseif ($action === 'close_price') {
        $priceId = (int)post('price_id');
        $validTo = post('valid_to') ?: date('Y-m-d');
        
        try {
            $db->prepare(
                "UPDATE client_prices SET valid_to = ? WHERE id = ? AND client_id = ?"
            )->execute([$validTo, $priceId, $clientId]);
            
            setFlash('success', 'Цената е приключена.');
        } catch (Exception $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?id=' . $clientId);
    }
}

// ========== GET DATA ==========

// Current prices
$stmt = $db->prepare(
    "SELECT cp.*, 
            t.name AS template_name,
            t.width, t.height,
            e.first_name, e.last_name
     FROM client_prices cp
     JOIN label_templates t ON t.id = cp.template_id
     JOIN employees e ON e.id = cp.created_by
     WHERE cp.client_id = ? AND cp.valid_to IS NULL
     ORDER BY t.name"
);
$stmt->execute([$clientId]);
$currentPrices = $stmt->fetchAll();

// Price history
$stmt = $db->prepare(
    "SELECT cp.*, 
            t.name AS template_name,
            t.width, t.height,
            e.first_name, e.last_name
     FROM client_prices cp
     JOIN label_templates t ON t.id = cp.template_id
     JOIN employees e ON e.id = cp.created_by
     WHERE cp.client_id = ?
     ORDER BY cp.created_at DESC"
);
$stmt->execute([$clientId]);
$priceHistory = $stmt->fetchAll();

// Available templates
$templates = $db->query(
    "SELECT * FROM label_templates ORDER BY name"
)->fetchAll();

// Orders
$stmt = $db->prepare(
    "SELECT * FROM orders WHERE client_id = ? ORDER BY created_at DESC LIMIT 10"
);
$stmt->execute([$clientId]);
$orders = $stmt->fetchAll();

// Sales
$stmt = $db->prepare(
    "SELECT * FROM sales WHERE client_id = ? ORDER BY created_at DESC LIMIT 10"
);
$stmt->execute([$clientId]);
$sales = $stmt->fetchAll();

// Stats
$stmt = $db->prepare(
    "SELECT 
        (SELECT COUNT(*) FROM orders WHERE client_id = ?) AS total_orders,
        (SELECT COUNT(*) FROM sales WHERE client_id = ?) AS total_sales,
        (SELECT SUM(total_price) FROM sales WHERE client_id = ?) AS total_revenue
     FROM dual"
);
$stmt->execute([$clientId, $clientId, $clientId]);
$stats = $stmt->fetch();

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-person-circle"></i> <?= e($pageTitle) ?></h1>
        <?php if ($client['vat']): ?>
        <p class="text-muted">ДДС: <?= e($client['vat']) ?></p>
        <?php endif; ?>
    </div>
    <div>
        <a href="clients.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i> Назад
        </a>
        <button class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#modalAddPrice">
            <i class="bi bi-cash-stack"></i> Нова цена
        </button>
    </div>
</div>

<div class="row">
    <!-- Left column -->
    <div class="col-lg-8">
        <!-- Current Prices -->
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-tag-fill"></i> Текущи цени</h5>
            </div>
            <?php if (empty($currentPrices)): ?>
            <div class="card-body text-center text-muted py-4">
                <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                Няма зададени цени
                <br>
                <button class="btn btn-sm btn-navy mt-2" data-bs-toggle="modal" data-bs-target="#modalAddPrice">
                    <i class="bi bi-plus-lg"></i> Добави първата цена
                </button>
            </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Етикет</th>
                            <th>Цена €/1000</th>
                            <th>Валидна от</th>
                            <th>Създадена от</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($currentPrices as $price): ?>
                        <tr>
                            <td>
                                <strong><?= e($price['template_name']) ?></strong>
                                <?php if ($price['width'] && $price['height']): ?>
                                <br><small class="text-muted">
                                    <?= fNum($price['width'], 0) ?>×<?= fNum($price['height'], 0) ?>мм
                                </small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong class="text-success">€<?= fNum($price['price_per_1000'], 2) ?></strong>
                            </td>
                            <td><?= date('d.m.Y', strtotime($price['valid_from'])) ?></td>
                            <td>
                                <?= e($price['first_name']) ?> <?= e($price['last_name']) ?>
                                <br><small class="text-muted">
                                    <?= date('d.m.Y', strtotime($price['created_at'])) ?>
                                </small>
                            </td>
                            <td>
                                <form method="POST" class="d-inline" 
                                      onsubmit="return confirm('Приключи тази цена?')">
                                    <input type="hidden" name="action" value="close_price">
                                    <input type="hidden" name="price_id" value="<?= $price['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning" 
                                            title="Приключи цената">
                                        <i class="bi bi-x-circle"></i> Приключи
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php if ($price['notes']): ?>
                        <tr>
                            <td colspan="5" class="bg-light">
                                <small><i class="bi bi-info-circle"></i> <?= nl2br(e($price['notes'])) ?></small>
                            </td>
                        </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Price History -->
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-clock-history"></i> История на цените</h5>
            </div>
            <?php if (empty($priceHistory)): ?>
            <div class="card-body text-center text-muted">
                Няма история
            </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Етикет</th>
                            <th>Цена €/1000</th>
                            <th>Валидна от</th>
                            <th>Валидна до</th>
                            <th>Период</th>
                            <th>Статус</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($priceHistory as $price): 
                        $isActive = is_null($price['valid_to']);
                        $validTo = $price['valid_to'] ?: 'Сега';
                        
                        // Calculate duration
                        $from = new DateTime($price['valid_from']);
                        $to = $price['valid_to'] ? new DateTime($price['valid_to']) : new DateTime();
                        $interval = $from->diff($to);
                        $duration = '';
                        if ($interval->y > 0) $duration .= $interval->y . ' г. ';
                        if ($interval->m > 0) $duration .= $interval->m . ' м. ';
                        $duration .= $interval->d . ' д.';
                    ?>
                        <tr class="<?= $isActive ? 'table-success' : '' ?>">
                            <td>
                                <?= e($price['template_name']) ?>
                                <?php if ($price['width'] && $price['height']): ?>
                                <br><small class="text-muted">
                                    <?= fNum($price['width'], 0) ?>×<?= fNum($price['height'], 0) ?>мм
                                </small>
                                <?php endif; ?>
                            </td>
                            <td><strong>€<?= fNum($price['price_per_1000'], 2) ?></strong></td>
                            <td><?= date('d.m.Y', strtotime($price['valid_from'])) ?></td>
                            <td>
                                <?php if ($price['valid_to']): ?>
                                    <?= date('d.m.Y', strtotime($price['valid_to'])) ?>
                                <?php else: ?>
                                    <span class="badge bg-success">Активна</span>
                                <?php endif; ?>
                            </td>
                            <td><small class="text-muted"><?= $duration ?></small></td>
                            <td>
                                <?php if ($isActive): ?>
                                    <span class="badge bg-success">Текуща</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Приключена</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if ($price['notes']): ?>
                        <tr>
                            <td colspan="6" class="bg-light">
                                <small><i class="bi bi-info-circle"></i> <?= nl2br(e($price['notes'])) ?></small>
                            </td>
                        </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Right column -->
    <div class="col-lg-4">
        <!-- Client info -->
        <div class="card mb-3">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-info-circle"></i> Информация</h6>
            </div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt>Име:</dt>
                    <dd><?= e($client['name']) ?></dd>
                    
                    <?php if ($client['vat']): ?>
                    <dt>ДДС:</dt>
                    <dd><?= e($client['vat']) ?></dd>
                    <?php endif; ?>
                    
                    <?php if ($client['email']): ?>
                    <dt>Email:</dt>
                    <dd>
                        <a href="mailto:<?= e($client['email']) ?>">
                            <?= e($client['email']) ?>
                        </a>
                    </dd>
                    <?php endif; ?>
                    
                    <?php if ($client['phone']): ?>
                    <dt>Телефон:</dt>
                    <dd><?= e($client['phone']) ?></dd>
                    <?php endif; ?>
                    
                    <?php if ($client['address']): ?>
                    <dt>Адрес:</dt>
                    <dd><?= nl2br(e($client['address'])) ?></dd>
                    <?php endif; ?>
                    
                    <?php if ($client['notes']): ?>
                    <dt>Бележки:</dt>
                    <dd><?= nl2br(e($client['notes'])) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
        
        <!-- Stats -->
        <div class="card mb-3">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-graph-up"></i> Статистика</h6>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span>Поръчки:</span>
                    <strong><?= number_format($stats['total_orders'] ?: 0) ?></strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span>Продажби:</span>
                    <strong><?= number_format($stats['total_sales'] ?: 0) ?></strong>
                </div>
                <hr>
                <div class="d-flex justify-content-between">
                    <span>Оборот:</span>
                    <h5 class="mb-0 text-success">€<?= number_format($stats['total_revenue'] ?: 0, 2) ?></h5>
                </div>
            </div>
        </div>
        
        <!-- Quick links -->
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-link-45deg"></i> Бързи връзки</h6>
            </div>
            <div class="list-group list-group-flush">
                <a href="../production/orders.php?client=<?= $client['id'] ?>" 
                   class="list-group-item list-group-item-action">
                    <i class="bi bi-clipboard2-pulse"></i> Поръчки на клиента
                </a>
                <a href="../sales/sales.php?client=<?= $client['id'] ?>" 
                   class="list-group-item list-group-item-action">
                    <i class="bi bi-cash-coin"></i> Продажби на клиента
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Add Price -->
<div class="modal fade" id="modalAddPrice">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="add_price">
                <div class="modal-header">
                    <h5 class="modal-title">Нова цена</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i>
                        Предишната цена за този етикет ще бъде автоматично приключена.
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Етикет *</label>
                        <select name="template_id" class="form-select" required>
                            <option value="">-- Избери етикет --</option>
                            <?php foreach ($templates as $tpl): ?>
                            <option value="<?= $tpl['id'] ?>">
                                <?= e($tpl['name']) ?>
                                <?php if ($tpl['width'] && $tpl['height']): ?>
                                    (<?= fNum($tpl['width'], 0) ?>×<?= fNum($tpl['height'], 0) ?>мм)
                                <?php endif; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Цена €/1000 бр. *</label>
                        <input type="number" name="price_per_1000" class="form-control" 
                               required step="0.01" min="0" placeholder="2.50">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Валидна от *</label>
                        <input type="date" name="valid_from" class="form-control" 
                               value="<?= date('Y-m-d') ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Бележки</label>
                        <textarea name="notes" class="form-control" rows="2"
                                  placeholder="Причина за промяна на цената..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-navy">Запази цена</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
