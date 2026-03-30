<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE, ROLE_OPERATOR);

$pageTitle = 'Термотрансферни ленти';
$db = getDB();

// ========== POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    if ($action === 'add') {
        $code = post('code');
        $ribbonTypeId = (int)post('ribbon_type_id');
        $width = (float)post('width');
        $lengthPerRibbon = (float)post('total_length');
        $quantity = (int)post('quantity', 1);
        $coreDiameter = post('core_diameter') ?: null;
        $unwind = post('unwind');
        $pricePerSqm = (float)post('price_per_sqm');
        $deliveryDate = post('delivery_date');
        $notes = post('notes');
        
        $errors = validateRequired([
            'code' => 'КОД',
            'ribbon_type_id' => 'Тип лента',
            'width' => 'Широчина',
            'total_length' => 'Дължина',
            'price_per_sqm' => 'Цена'
        ], $_POST);
        
        if (empty($errors)) {
            try {
                // Изчисли общи метри: количество × метри на една лента
                $totalMeters = $quantity * $lengthPerRibbon;
                
                $db->prepare(
                    "INSERT INTO ribbons 
                     (code, ribbon_type_id, width, total_length, remaining_length, length_per_piece, quantity,
                      core_diameter, unwind, price_per_sqm, delivery_date, notes, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'available')"
                )->execute([
                    $code, $ribbonTypeId, $width, $totalMeters, $totalMeters, $lengthPerRibbon, $quantity,
                    $coreDiameter, $unwind, $pricePerSqm, $deliveryDate, $notes
                ]);
                
                setFlash('success', "Лентата е добавена успешно! Общо: {$totalMeters}м ({$quantity} × {$lengthPerRibbon}м)");
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), 'Duplicate') !== false) {
                    setFlash('danger', 'Лента с този КОД вече съществува!');
                } else {
                    setFlash('danger', 'Грешка: ' . $e->getMessage());
                }
            }
        } else {
            foreach ($errors as $error) {
                setFlash('danger', $error);
            }
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'edit_ribbon') {
        $id = (int)post('id');
        $code = post('code');
        $ribbonTypeId = (int)post('ribbon_type_id');
        $width = (float)post('width');
        $lengthPerRibbon = (float)post('total_length');
        $quantity = (int)post('quantity', 1);
        $coreDiameter = post('core_diameter') ?: null;
        $unwind = post('unwind');
        $pricePerSqm = (float)post('price_per_sqm');
        $deliveryDate = post('delivery_date');
        $notes = post('notes');
        
        try {
            // Изчисли общи метри
            $totalMeters = $quantity * $lengthPerRibbon;
            
            $db->prepare(
                "UPDATE ribbons 
                 SET code = ?, ribbon_type_id = ?, width = ?, total_length = ?, 
                     remaining_length = ?, length_per_piece = ?, quantity = ?, core_diameter = ?, unwind = ?,
                     price_per_sqm = ?, delivery_date = ?, notes = ?
                 WHERE id = ?"
            )->execute([
                $code, $ribbonTypeId, $width, $totalMeters, $totalMeters, $lengthPerRibbon,
                $quantity, $coreDiameter, $unwind, $pricePerSqm, 
                $deliveryDate, $notes, $id
            ]);
            
            setFlash('success', 'Лентата е обновена успешно!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'delete') {
        $id = (int)post('id');
        
        try {
            $db->prepare("DELETE FROM ribbons WHERE id = ?")->execute([$id]);
            setFlash('success', 'Лентата е изтрита.');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка при изтриване.');
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
}

// ========== GET DATA ==========

// Филтри
$filterCategory = (int)get('category', 0);
$filterType = (int)get('type', 0);
$filterWidth = get('width', '');
$search = get('search', '');

$sql = "SELECT r.*, 
               t.name AS type_name,
               t.code AS type_code,
               c.name AS category_name,
               (r.remaining_length - r.reserved_length) AS free_length,
               ROUND((r.remaining_length / NULLIF(r.total_length, 0)) * 100, 1) AS stock_pct
        FROM ribbons r
        JOIN ribbon_types t ON t.id = r.ribbon_type_id
        JOIN ribbon_categories c ON c.id = t.category_id
        WHERE r.remaining_length > 0";

$params = [];

if ($filterCategory) {
    $sql .= " AND c.id = ?";
    $params[] = $filterCategory;
}

if ($filterType) {
    $sql .= " AND t.id = ?";
    $params[] = $filterType;
}

if ($filterWidth) {
    $sql .= " AND r.width = ?";
    $params[] = (float)$filterWidth;
}

if ($search) {
    $sql .= " AND (r.code LIKE ? OR t.name LIKE ? OR c.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY r.remaining_length ASC, r.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$ribbons = $stmt->fetchAll();

// Категории
$categories = $db->query("SELECT * FROM ribbon_categories ORDER BY name")->fetchAll();

// Типове ленти
$ribbonTypes = $db->query(
    "SELECT t.*, c.name AS category_name 
     FROM ribbon_types t
     JOIN ribbon_categories c ON c.id = t.category_id
     ORDER BY c.name, t.name"
)->fetchAll();

// Статистика
$totalRibbons = count($ribbons);
$totalLength = array_sum(array_column($ribbons, 'remaining_length'));
$totalFree = array_sum(array_column($ribbons, 'free_length'));

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-upc-scan me-2"></i><?= $pageTitle ?></h1>
        <p class="text-muted mb-0">
            Общо: <?= $totalRibbons ?> ленти | <?= fNum($totalLength, 0) ?> м 
            (<?= fNum($totalFree, 0) ?> м свободни)
        </p>
    </div>
    <button class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#modalAdd">
        <i class="bi bi-plus-lg me-1"></i>Добави лента
    </button>
</div>

<?php renderFlash(); ?>

<!-- Филтри -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small">Категория</label>
                <select name="category" class="form-select form-select-sm">
                    <option value="">Всички</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= $filterCategory == $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-3">
                <label class="form-label small">Тип</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">Всички</option>
                    <?php foreach ($ribbonTypes as $type): ?>
                    <option value="<?= $type['id'] ?>" <?= $filterType == $type['id'] ? 'selected' : '' ?>>
                        <?= e($type['category_name']) ?> - <?= e($type['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-2">
                <label class="form-label small">Широчина</label>
                <input type="number" name="width" class="form-control form-control-sm" 
                       value="<?= e($filterWidth) ?>" step="0.01" placeholder="мм">
            </div>
            
            <div class="col-md-3">
                <label class="form-label small">Търсене</label>
                <input type="text" name="search" class="form-control form-control-sm" 
                       value="<?= e($search) ?>" placeholder="КОД, тип...">
            </div>
            
            <div class="col-md-1">
                <button type="submit" class="btn btn-sm btn-navy w-100">
                    <i class="bi bi-search"></i>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Таблица -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>КОД</th>
                    <th>Категория</th>
                    <th>Тип</th>
                    <th>Размер (Ш / Д)</th>
                    <!--<th>Дължина на 1</th>-->
                    <th>Брой</th>
                    <th>Общо метри</th>
                    <th>%</th>
                    <th>Цена €/м²</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($ribbons)): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">
                        Няма ленти
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($ribbons as $ribbon): 
                    $progressColor = $ribbon['stock_pct'] > 50 ? 'success' : ($ribbon['stock_pct'] > 20 ? 'warning' : 'danger');
                    $lengthPerRibbon = $ribbon['quantity'] > 0 ? ($ribbon['total_length'] / $ribbon['quantity']) : $ribbon['total_length'];
                ?>
                <tr>
                    <td><strong><?= e($ribbon['code']) ?></strong></td>
                    <td><?= e($ribbon['category_name']) ?></td>
                    <td>
                        <?= e($ribbon['type_name']) ?>
                        <br><small class="text-muted"><?= e($ribbon['type_code']) ?></small>
                    </td>
                    <td><?= fNum($ribbon['width'], 0) ?> мм / <?= fNum($ribbon['length_per_piece'], 0) ?> м</td>
                    <td><span class="badge bg-info"><?= $ribbon['quantity'] ?></span></td>
                    <td><strong><?= fNum($ribbon['remaining_length'], 0) ?> м</strong></td>
                    <td>
                        <div class="progress" style="height: 20px; width: 60px;">
                            <div class="progress-bar bg-<?= $progressColor ?>" 
                                 style="width: <?= $ribbon['stock_pct'] ?>%">
                                <?= $ribbon['stock_pct'] ?>%
                            </div>
                        </div>
                    </td>
                    <td><?= fNum($ribbon['price_per_sqm'], 4) ?></td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <button class="btn btn-outline-primary btn-edit-ribbon" 
                                    data-id="<?= $ribbon['id'] ?>"
                                    title="Редакция">
                                <i class="bi bi-pencil"></i>
                            </button>
                            
                            <form method="POST" class="d-inline" 
                                  onsubmit="return confirm('Сигурни ли сте?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $ribbon['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger" title="Изтрий">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Add Ribbon -->
<div class="modal fade" id="modalAdd">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Добавяне на лента</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">КОД *</label>
                            <input type="text" name="code" class="form-control" required>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Тип лента *</label>
                            <select name="ribbon_type_id" class="form-select" required>
                                <option value="">-- Избери --</option>
                                <?php foreach ($ribbonTypes as $type): ?>
                                <option value="<?= $type['id'] ?>">
                                    <?= e($type['category_name']) ?> - <?= e($type['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Широчина (мм) *</label>
                            <input type="number" name="width" class="form-control" required
                                   step="0.01" min="0">
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Дължина на 1 лента (м) *</label>
                            <input type="number" name="total_length" class="form-control" required
                                   step="0.01" min="0">
                            <small class="text-muted">Метри на една лента</small>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Брой ленти *</label>
                            <input type="number" name="quantity" class="form-control" 
                                   value="1" min="1" required>
                            <small class="text-muted">Общо метри = брой × дължина</small>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Размер шпула (ribbon core)</label>
                            <select name="core_diameter" class="form-select">
                                <option value="">—</option>
                                <option value="1 inch">1 inch (1")</option>
                                <option value="0.5 inch">1/2 inch (0.5")</option>
                            </select>
                            <small class="text-muted">Диаметър на шпулата на лентата</small>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Намотка</label>
                            <select name="unwind" class="form-select">
                                <option value="">—</option>
                                <option value="IN">IN</option>
                                <option value="OUT">OUT</option>
                            </select>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Цена €/м² *</label>
                            <input type="number" name="price_per_sqm" class="form-control" required
                                   step="0.0001" min="0">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Дата на доставка</label>
                            <input type="date" name="delivery_date" class="form-control">
                        </div>
                        
                        <div class="col-12">
                            <label class="form-label">Бележки</label>
                            <textarea name="notes" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-navy">Запази</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Edit Ribbon -->
<div class="modal fade" id="modalEditRibbon">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Редакция на лента</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="editRibbonContent">
                    <!-- Ще се попълни от JavaScript -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-navy">Запази промените</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let ribbonsData = <?= json_encode($ribbons) ?>;
let ribbonTypesData = <?= json_encode($ribbonTypes) ?>;

// Event listeners за бутони
document.addEventListener('DOMContentLoaded', function() {
    // Edit buttons
    document.querySelectorAll('.btn-edit-ribbon').forEach(btn => {
        btn.addEventListener('click', function() {
            const ribbonId = parseInt(this.dataset.id);
            editRibbon(ribbonId);
        });
    });
});

function editRibbon(id) {
    const ribbon = ribbonsData.find(r => r.id == id);
    if (!ribbon) return;
    
    // Изчисли дължина на една лента
    const lengthPerRibbon = ribbon.length_per_piece || (ribbon.quantity > 0 ? (ribbon.total_length / ribbon.quantity) : ribbon.total_length);
    
    let html = '<input type="hidden" name="action" value="edit_ribbon">';
    html += '<input type="hidden" name="id" value="' + id + '">';
    html += '<div class="row g-3">';
    
    html += '<div class="col-md-6"><label class="form-label">КОД *</label>';
    html += '<input type="text" name="code" class="form-control" value="' + (ribbon.code || '') + '" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Тип лента *</label>';
    html += '<select name="ribbon_type_id" class="form-select" required>';
    ribbonTypesData.forEach(type => {
        const selected = type.id == ribbon.ribbon_type_id ? ' selected' : '';
        html += `<option value="${type.id}"${selected}>${type.category_name} - ${type.name}</option>`;
    });
    html += '</select></div>';
    
    html += '<div class="col-md-4"><label class="form-label">Широчина (мм) *</label>';
    html += '<input type="number" name="width" class="form-control" value="' + ribbon.width + '" step="0.01" required></div>';
    
    html += '<div class="col-md-4"><label class="form-label">Дължина на 1 лента (м) *</label>';
    html += '<input type="number" name="total_length" class="form-control" value="' + lengthPerRibbon.toFixed(2) + '" step="0.01" required>';
    html += '<small class="text-muted">Метри на една лента</small></div>';
    
    html += '<div class="col-md-4"><label class="form-label">Брой ленти *</label>';
    html += '<input type="number" name="quantity" class="form-control" value="' + (ribbon.quantity || 1) + '" min="1" required>';
    html += '<small class="text-muted">Общо: ' + ribbon.total_length + 'м</small></div>';
    
    html += '<div class="col-md-4"><label class="form-label">Размер шпула</label>';
    html += '<select name="core_diameter" class="form-select">';
    html += '<option value="">—</option>';
    html += '<option value="1 inch"' + (ribbon.core_diameter == '1 inch' ? ' selected' : '') + '>1 inch (1")</option>';
    html += '<option value="0.5 inch"' + (ribbon.core_diameter == '0.5 inch' ? ' selected' : '') + '>1/2 inch (0.5")</option>';
    html += '</select></div>';
    
    html += '<div class="col-md-4"><label class="form-label">Намотка</label>';
    html += '<select name="unwind" class="form-select">';
    html += '<option value="">—</option>';
    html += '<option value="IN"' + (ribbon.unwind == 'IN' ? ' selected' : '') + '>IN</option>';
    html += '<option value="OUT"' + (ribbon.unwind == 'OUT' ? ' selected' : '') + '>OUT</option>';
    html += '</select></div>';
    
    html += '<div class="col-md-4"><label class="form-label">Цена €/м² *</label>';
    html += '<input type="number" name="price_per_sqm" class="form-control" value="' + ribbon.price_per_sqm + '" step="0.0001" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Дата на доставка</label>';
    html += '<input type="date" name="delivery_date" class="form-control" value="' + (ribbon.delivery_date || '') + '"></div>';
    
    html += '<div class="col-12"><label class="form-label">Бележки</label>';
    html += '<textarea name="notes" class="form-control" rows="2">' + (ribbon.notes || '') + '</textarea></div>';
    
    html += '</div>';
    
    document.getElementById('editRibbonContent').innerHTML = html;
    new bootstrap.Modal(document.getElementById('modalEditRibbon')).show();
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
