<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE, ROLE_OPERATOR);

$db = getDB();
$orderId = (int)get('order_id');
$workOrderId = (int)get('id', 0);

// Ако има order_id но няма work_order → създай нова
if ($orderId && !$workOrderId) {
    // Провери дали вече има работна карта за тази поръчка
    $stmt = $db->prepare("SELECT id FROM work_orders WHERE order_id = ? AND status != 'cancelled'");
    $stmt->execute([$orderId]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        $workOrderId = $existing['id'];
    } else {
        // Създай нова работна карта
        $db->prepare(
            "INSERT INTO work_orders (order_id, created_by, status) VALUES (?, ?, 'in_progress')"
        )->execute([$orderId, currentUser()['id']]);
        $workOrderId = $db->lastInsertId();
    }
    
    redirect($_SERVER['PHP_SELF'] . '?id=' . $workOrderId);
}

if (!$workOrderId) {
    setFlash('danger', 'Не е избрана работна карта!');
    redirect('orders.php');
}

// GET работна карта
$stmt = $db->prepare(
    "SELECT wo.*, 
            o.label_name, o.material_category_id, o.labels_per_roll, o.total_rolls,
            o.core_diameter, o.has_print, o.notes,
            c.name AS client_name,
            mc.name AS material_category_name,
            d.width AS die_width, d.height AS die_height
     FROM work_orders wo
     JOIN orders o ON o.id = wo.order_id
     JOIN clients c ON c.id = o.client_id
     JOIN material_categories mc ON mc.id = o.material_category_id
     LEFT JOIN dies d ON d.id = o.die_id
     WHERE wo.id = ?"
);
$stmt->execute([$workOrderId]);
$workOrder = $stmt->fetch();

if (!$workOrder) {
    setFlash('danger', 'Работната карта не е намерена!');
    redirect('orders.php');
}

if ($workOrder['status'] === 'completed') {
    setFlash('info', 'Работната карта е вече приключена.');
}

// Get order_id for title
$orderStmt = $db->prepare("SELECT id FROM orders WHERE id = (SELECT order_id FROM work_orders WHERE id = ?)");
$orderStmt->execute([$workOrderId]);
$orderId = $orderStmt->fetchColumn();

$pageTitle = 'Работна карта за Поръчка №' . $orderId;

// GET прикачени файлове за тази поръчка
$filesStmt = $db->prepare(
    "SELECT id, filename, filepath, file_type, uploaded_at
     FROM order_files
     WHERE order_id = ?
     ORDER BY uploaded_at DESC"
);
$filesStmt->execute([$orderId]);
$orderFiles = $filesStmt->fetchAll();

// DEBUG
error_log("Order ID: " . $orderId);
error_log("Files found: " . count($orderFiles));
if (!empty($orderFiles)) {
    foreach ($orderFiles as $f) {
        error_log("File: " . $f['filename'] . " at " . $f['filepath']);
    }
}

// GET използвани материали
$materials = $db->prepare(
    "SELECT wm.*, 
            r.code, r.width AS roll_width, r.price_per_sqm,
            m.name AS material_name,
            mc.name AS category_name,
            CONCAT(e.first_name, ' ', e.last_name) AS added_by_name
     FROM work_order_materials wm
     JOIN rolls r ON r.id = wm.roll_id
     JOIN raw_materials m ON m.id = r.material_id
     JOIN material_categories mc ON mc.id = m.category_id
     LEFT JOIN employees e ON e.id = wm.added_by
     WHERE wm.work_order_id = ?
     ORDER BY wm.created_at DESC"
);
$materials->execute([$workOrderId]);
$materials = $materials->fetchAll();

// GET резервирани рулони за тази поръчка
$reservedRolls = [];
try {
    $stmt = $db->prepare(
        "SELECT res.*, 
                r.code, r.width, r.remaining_length,
                m.name AS material_name,
                mc.name AS category_name
         FROM reservations res
         JOIN rolls r ON r.id = res.roll_id
         JOIN raw_materials m ON m.id = r.material_id
         JOIN material_categories mc ON mc.id = m.category_id
         WHERE res.order_id = ? AND res.status = 'active'
         ORDER BY r.code"
    );
    $stmt->execute([$orderId]);
    $reservedRolls = $stmt->fetchAll();
} catch (PDOException $e) {
    // Ако има грешка - продължаваме без резервирани рулони
    $reservedRolls = [];
}

// GET оператори
$operators = $db->prepare(
    "SELECT DISTINCT e.id, CONCAT(e.first_name, ' ', e.last_name) AS name,
            COUNT(wm.id) AS materials_added
     FROM work_order_operators woo
     JOIN employees e ON e.id = woo.employee_id
     LEFT JOIN work_order_materials wm ON wm.added_by = e.id AND wm.work_order_id = ?
     WHERE woo.work_order_id = ?
     GROUP BY e.id"
);
$operators->execute([$workOrderId, $workOrderId]);
$operators = $operators->fetchAll();

// Всички оператори за dropdown
$allOperators = $db->query(
    "SELECT id, CONCAT(first_name, ' ', last_name) AS name 
     FROM employees 
     WHERE role IN ('operator', 'admin') AND is_active = 1 
     ORDER BY first_name"
)->fetchAll();

// Изчисляване на себестойност
$totalMaterialCost = 0;
$totalMeters = 0;

foreach ($materials as $mat) {
    $cost = ($mat['roll_width'] / 1000) * $mat['meters_used'] * $mat['price_per_sqm'];
    $totalMaterialCost += $cost;
    $totalMeters += $mat['meters_used'];
}

// Core cost - формула: брой ролки × широчина етикет (в метри) × цена шпула
$coreStmt = $db->prepare("SELECT price_per_meter FROM cores WHERE diameter = ?");
$coreStmt->execute([$workOrder['core_diameter']]);
$corePrice = $coreStmt->fetchColumn() ?: 0;
$completedRolls = (int)($workOrder['produced_rolls'] ?? 0);
$totalCoreCost = $completedRolls * ($workOrder['die_width'] / 1000) * $corePrice;

// UV print surcharge
$uvCost = 0;
if ($workOrder['has_print']) {
    $uvCost = $totalMaterialCost * UV_PRINT_SURCHARGE;
}

$totalCost = $totalMaterialCost + $totalCoreCost + $uvCost;
$totalLabels = $completedRolls * $workOrder['labels_per_roll'];
$costPerLabel = $totalLabels > 0 ? $totalCost / $totalLabels : 0;

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>
            <a href="orders.php" class="text-decoration-none text-muted">
                <i class="bi bi-arrow-left me-2"></i>
            </a>
            <?= $pageTitle ?>
        </h1>
        <span class="badge bg-<?= $workOrder['status'] === 'completed' ? 'success' : 'info' ?>">
            <?= $workOrder['status'] === 'completed' ? 'Приключена' : 'В процес' ?>
        </span>
    </div>
</div>

<?php renderFlash(); ?>

<div class="row g-4">
    <!-- Лява колона -->
    <div class="col-lg-8">
        
        <!-- 1. Информация за поръчката -->
        <div class="card mb-3">
            <div class="card-header bg-primary text-white">
                <i class="bi bi-info-circle me-2"></i>Информация за поръчката
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="small text-muted">Клиент</label>
                        <div><strong><?= e($workOrder['client_name']) ?></strong></div>
                    </div>
                    <div class="col-md-6">
                        <label class="small text-muted">Етикет</label>
                        <div><?= e($workOrder['label_name']) ?></div>
                    </div>
                    <div class="col-md-4">
                        <label class="small text-muted">Материал (категория)</label>
                        <div><span class="badge bg-secondary"><?= e($workOrder['material_category_name']) ?></span></div>
                    </div>
                    <div class="col-md-4">
                        <label class="small text-muted">Размер</label>
                        <div>
                            <?php if ($workOrder['die_width']): ?>
                            <?= fNum($workOrder['die_width'], 0) ?> × <?= fNum($workOrder['die_height'], 0) ?> мм
                            <?php else: ?>
                            —
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="small text-muted">Етикети/ролка</label>
                        <div><?= fNum($workOrder['labels_per_roll'], 0) ?></div>
                    </div>
                    
                    <!-- ПЕЧАТ -->
                    <div class="col-md-4">
                        <label class="small text-muted">Печат</label>
                        <div>
                            <?php if ($workOrder['has_print']): ?>
                                <span class="badge bg-success fs-6">
                                    <i class="bi bi-printer-fill me-1"></i>С ПЕЧАТ
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Без печат</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- ПРИКАЧЕНИ ФАЙЛОВЕ -->
                    <!-- DEBUG INFO -->
                    <div class="col-md-12 mt-2">
                        <small class="text-muted">
                            DEBUG: Order ID = <?= $orderId ?> | 
                            Files count = <?= count($orderFiles) ?> |
                            Empty? <?= empty($orderFiles) ? 'YES' : 'NO' ?>
                        </small>
                    </div>
                    
                    <?php if (!empty($orderFiles)): ?>
                    <div class="col-md-12 mt-3">
                        <label class="small text-muted">Прикачени файлове (спецификация/проект/схема)</label>
                        <div>
                            <?php foreach ($orderFiles as $file): ?>
                                <a href="<?= BASE_URL ?>/<?= e($file['filepath']) ?>" 
                                   target="_blank" 
                                   class="btn btn-outline-primary me-2 mb-2">
                                    <i class="bi bi-file-earmark-<?= strpos(strtolower($file['file_type']), 'pdf') !== false ? 'pdf' : 'text' ?>-fill me-2"></i>
                                    <?= e($file['filename']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="col-md-12 mt-3">
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle me-2"></i>
                            Няма прикачени файлове за тази поръчка.
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- ЗАБЕЛЕЖКИ/ИНСТРУКЦИИ -->
                    <?php if (!empty($workOrder['notes'])): ?>
                    <div class="col-md-12 mt-3">
                        <label class="small text-muted">Забележки / Инструкции за оператора</label>
                        <div class="alert alert-warning mb-0">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <strong>ВАЖНО ЗА ОПЕРАТОРА:</strong><br>
                            <?= nl2br(e($workOrder['notes'])) ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Резервирани рулони за тази поръчка -->
        <?php if (!empty($reservedRolls)): ?>
        <div class="card mb-3">
            <div class="card-header bg-info text-white">
                <i class="bi bi-box-seam me-2"></i>Резервирани рулони за тази поръчка
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th>КОД</th>
                                <th>Материал</th>
                                <th>Категория</th>
                                <th>Широчина</th>
                                <th>Остатък</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reservedRolls as $roll): ?>
                            <tr>
                                <td><strong><?= e($roll['code']) ?></strong></td>
                                <td><?= e($roll['material_name']) ?></td>
                                <td><span class="badge bg-secondary"><?= e($roll['category_name']) ?></span></td>
                                <td><?= $roll['width'] ?> мм</td>
                                <td><?= fNum($roll['remaining_length'], 2) ?> м</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- 2. Въвеждане на материали -->
        <?php if ($workOrder['status'] !== 'completed'): ?>
        <div class="card mb-3">
            <div class="card-header bg-warning">
                <i class="bi bi-plus-circle me-2"></i>Добавяне на материал
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <i class="bi bi-info-circle me-2"></i>
                    Скенирай или въведи <strong>КОД</strong> на рулон
                </div>
                
                <div class="input-group mb-3">
                    <input type="text" id="rollCodeInput" class="form-control form-control-lg" 
                           placeholder="Въведи КОД на рулон..." autofocus>
                    <button class="btn btn-primary" type="button" onclick="addMaterial()">
                        <i class="bi bi-search me-1"></i>Добави
                    </button>
                </div>
                
                <div id="rollPreview" style="display: none;">
                    <div class="card bg-light">
                        <div class="card-body">
                            <h6>Информация за рулона:</h6>
                            <div class="row g-2 mb-3">
                                <div class="col-md-6">
                                    <small class="text-muted">КОД:</small>
                                    <div><strong id="previewCode"></strong></div>
                                </div>
                                <div class="col-md-6">
                                    <small class="text-muted">Материал:</small>
                                    <div id="previewMaterial"></div>
                                </div>
                                <div class="col-md-4">
                                    <small class="text-muted">Категория:</small>
                                    <div id="previewCategory"></div>
                                </div>
                                <div class="col-md-4">
                                    <small class="text-muted">Широчина:</small>
                                    <div id="previewWidth"></div>
                                </div>
                                <div class="col-md-4">
                                    <small class="text-muted">Налични метри:</small>
                                    <div id="previewAvailable"></div>
                                </div>
                            </div>
                            
                            <div id="categoryWarning" class="alert alert-warning" style="display: none;">
                                <i class="bi bi-exclamation-triangle me-2"></i>
                                <strong>ВНИМАНИЕ:</strong> Материалът не съвпада с очакваната категория!
                            </div>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Изразходвани метри *</label>
                                    <input type="number" id="metersUsed" class="form-control" 
                                           value="2000" step="0.01" min="0" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Добавен от</label>
                                    <select id="operatorSelect" class="form-select">
                                        <option value="<?= currentUser()['id'] ?>"><?= e(currentUser()['name']) ?></option>
                                        <?php foreach ($allOperators as $op): ?>
                                            <?php if ($op['id'] != currentUser()['id']): ?>
                                            <option value="<?= $op['id'] ?>"><?= e($op['name']) ?></option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="mt-3">
                                <button class="btn btn-success" onclick="confirmAddMaterial()">
                                    <i class="bi bi-check2 me-1"></i>Потвърди добавянето
                                </button>
                                <button class="btn btn-secondary" onclick="cancelAddMaterial()">
                                    Откажи
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- 3. Използвани материали -->
        <div class="card mb-3">
            <div class="card-header">
                <i class="bi bi-list-ul me-2"></i>Използвани материали
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>КОД</th>
                            <th>Материал</th>
                            <th>Категория</th>
                            <th>Ширина</th>
                            <th>Метри</th>
                            <th>Цена €/м²</th>
                            <th>Себест. €</th>
                            <th>Добавил</th>
                            <?php if ($workOrder['status'] !== 'completed'): ?>
                            <th></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="materialsTable">
                    <?php if (empty($materials)): ?>
                        <tr>
                            <td colspan="<?= $workOrder['status'] !== 'completed' ? 9 : 8 ?>" class="text-center text-muted py-3">
                                Все още няма добавени материали
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($materials as $mat): 
                            $cost = ($mat['roll_width'] / 1000) * $mat['meters_used'] * $mat['price_per_sqm'];
                            $categoryMatch = $mat['category_name'] === $workOrder['material_category_name'];
                        ?>
                        <tr>
                            <td><code><?= e($mat['code']) ?></code></td>
                            <td>
                                <?= e($mat['material_name']) ?>
                                <?php if (!$categoryMatch): ?>
                                <br><span class="badge bg-warning text-dark">⚠️ Различна категория</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($mat['category_name']) ?></td>
                            <td><?= fNum($mat['roll_width'], 0) ?> мм</td>
                            <td><?= fNum($mat['meters_used'], 2) ?> м</td>
                            <td><?= fNum($mat['price_per_sqm'], 4) ?></td>
                            <td><?= fNum($cost, 2) ?></td>
                            <td><small><?= e($mat['added_by_name']) ?></small></td>
                            <?php if ($workOrder['status'] !== 'completed'): ?>
                            <td>
                                <button class="btn btn-sm btn-outline-danger" 
                                        onclick="removeMaterial(<?= $mat['id'] ?>)"
                                        title="Премахни">
                                    <i class="bi bi-x"></i>
                                </button>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
    </div>
    
    <!-- Дясна колона -->
    <div class="col-lg-4">
        
        <!-- Оператори -->
        <div class="card mb-3">
            <div class="card-header">
                <i class="bi bi-people me-2"></i>Оператори
            </div>
            <div class="card-body">
                <?php if (empty($operators)): ?>
                    <p class="text-muted small mb-0">Все още няма оператори</p>
                <?php else: ?>
                    <?php foreach ($operators as $op): ?>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <strong><?= e($op['name']) ?></strong>
                            <br><small class="text-muted"><?= $op['materials_added'] ?> рулона</small>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Себестойност -->
        <div class="card mb-3">
            <div class="card-header bg-dark text-white">
                <i class="bi bi-calculator me-2"></i>Себестойност
            </div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <tr>
                        <td>Материал:</td>
                        <td class="text-end"><strong><?= fNum($totalMaterialCost, 2) ?> €</strong></td>
                    </tr>
                    <tr>
                        <td>Шпули:</td>
                        <td class="text-end"><?= fNum($totalCoreCost, 2) ?> €</td>
                    </tr>
                    <?php if ($uvCost > 0): ?>
                    <tr>
                        <td>UV печат (+5%):</td>
                        <td class="text-end"><?= fNum($uvCost, 2) ?> €</td>
                    </tr>
                    <?php endif; ?>
                    <tr class="table-active">
                        <td><strong>Общо:</strong></td>
                        <td class="text-end"><strong><?= fNum($totalCost, 2) ?> €</strong></td>
                    </tr>
                    <tr class="table-primary">
                        <td><strong>За етикет:</strong></td>
                        <td class="text-end"><strong><?= fNum($costPerLabel, 4) ?> €</strong></td>
                    </tr>
                </table>
                
                <hr>
                
                <div class="small">
                    <div class="d-flex justify-content-between mb-1">
                        <span>Общо метри:</span>
                        <strong><?= fNum($totalMeters, 0) ?> м</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span>Завършени ролки:</span>
                        <strong><?= $completedRolls ?> / <?= $workOrder['total_rolls'] ?></strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span>Общо етикети:</span>
                        <strong><?= fNum($totalLabels, 0) ?></strong>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Действия -->
        <?php if ($workOrder['status'] !== 'completed'): ?>
        <div class="card">
            <div class="card-body">
                <?php if (!empty($materials)): ?>
                
                <!-- Поле за произведени ролки -->
                <div class="mb-3">
                    <label class="form-label fw-bold">
                        <i class="bi bi-boxes me-1"></i>Брой готови ролки за предаване
                    </label>
                    <div class="input-group">
                        <input type="number" id="producedRolls" class="form-control" 
                               placeholder="Брой..." 
                               min="0" 
                               max="<?= $workOrder['total_rolls'] ?>"
                               value="<?= $workOrder['produced_rolls'] ?? 0 ?>">
                        <button class="btn btn-primary" onclick="saveProducedRolls()">
                            <i class="bi bi-plus-circle me-1"></i>Добави
                        </button>
                    </div>
                    <small class="text-muted">
                        План: <?= $workOrder['total_rolls'] ?> бр. | 
                        Текущо: <span id="currentProducedRolls"><?= $workOrder['produced_rolls'] ?? 0 ?></span> бр.
                    </small>
                </div>
                
                <!-- Бутони -->
                <button class="btn btn-success w-100 mb-2" onclick="completeWorkOrder()">
                    <i class="bi bi-check-circle me-1"></i>Приключи работната карта
                </button>
                
                <button class="btn btn-warning w-100" onclick="pauseWorkOrder()">
                    <i class="bi bi-pause-circle me-1"></i>Постави на пауза
                </button>
                
                <?php else: ?>
                <div class="alert alert-warning mb-0">
                    Добави поне един материал за да можеш да приключиш картата
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        
    </div>
</div>

<script>
let currentRoll = null;
const expectedCategory = '<?= e($workOrder['material_category_name']) ?>';
const workOrderId = <?= $workOrderId ?>;

// Резервирани рулони за тази поръчка
const reservedRollCodes = [
    <?php foreach ($reservedRolls as $rr): ?>
    '<?= e($rr['code']) ?>',
    <?php endforeach; ?>
];

console.log('Резервирани рулони:', reservedRollCodes);
console.log('Очаквана категория:', expectedCategory);

// Въвеждане при Enter
document.getElementById('rollCodeInput').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        addMaterial();
    }
});

function addMaterial() {
    const code = document.getElementById('rollCodeInput').value.trim();
    if (!code) return;
    
    // AJAX заявка за информация за рулона
    fetch('../../api/get_roll_by_code.php?code=' + encodeURIComponent(code))
        .then(r => r.json())
        .then(data => {
            if (!data || data.error) {
                alert('❌ Рулон с КОД "' + code + '" не е намерен!');
                return;
            }
            
            currentRoll = data;
            
            // Попълни preview
            document.getElementById('previewCode').textContent = data.code;
            document.getElementById('previewMaterial').textContent = data.material_name;
            document.getElementById('previewCategory').textContent = data.category_name;
            document.getElementById('previewWidth').textContent = data.width + ' мм';
            document.getElementById('previewAvailable').textContent = data.free_meters + ' м';
            
            // ВАЛИДАЦИЯ
            const isReserved = reservedRollCodes.includes(data.code);
            const categoryMatch = data.category_name === expectedCategory;
            
            console.log('Рулон:', data.code);
            console.log('Резервиран?', isReserved);
            console.log('Категория съвпада?', categoryMatch);
            
            // ПРОВЕРКИ
            if (!isReserved && !categoryMatch) {
                // НЕ Е резервиран И грешна категория → БЛОКИРАЙ!
                alert('❌ ГРЕШКА!\n\n' +
                      'Този рулон НЕ Е резервиран за тази поръчка\n' +
                      'И е от РАЗЛИЧНА категория материал!\n\n' +
                      'Очаквана категория: ' + expectedCategory + '\n' +
                      'Категория на рулона: ' + data.category_name + '\n\n' +
                      'Моля, използвай резервиран рулон или рулон от правилната категория!');
                document.getElementById('rollCodeInput').value = '';
                return; // БЛОКИРАЙ добавянето!
            }
            
            if (!isReserved && categoryMatch) {
                // НЕ Е резервиран НО категорията е правилна → ПРЕДУПРЕЖДЕНИЕ
                document.getElementById('categoryWarning').innerHTML = 
                    '<i class="bi bi-exclamation-triangle me-2"></i>' +
                    '<strong>ВНИМАНИЕ:</strong> Този рулон НЕ Е резервиран за тази поръчка, но е от правилната категория материал. ' +
                    'Можеш да го използваш, но препоръчваме да използваш резервираните рулони.';
                document.getElementById('categoryWarning').style.display = 'block';
            } else if (isReserved && !categoryMatch) {
                // Е резервиран НО грешна категория → ПРЕДУПРЕЖДЕНИЕ (не трябва да се случва, но за сигурност)
                document.getElementById('categoryWarning').innerHTML = 
                    '<i class="bi bi-exclamation-triangle me-2"></i>' +
                    '<strong>СТРАННО:</strong> Рулонът е резервиран за тази поръчка, но е от различна категория?!';
                document.getElementById('categoryWarning').style.display = 'block';
            } else if (isReserved && categoryMatch) {
                // Е резервиран И правилна категория → ОТЛИЧНО!
                document.getElementById('categoryWarning').innerHTML = 
                    '<i class="bi bi-check-circle me-2"></i>' +
                    '<strong>ОТЛИЧНО:</strong> Този рулон Е резервиран за тази поръчка!';
                document.getElementById('categoryWarning').className = 'alert alert-success';
                document.getElementById('categoryWarning').style.display = 'block';
            } else {
                document.getElementById('categoryWarning').style.display = 'none';
            }
            
            // Покажи preview
            document.getElementById('rollPreview').style.display = 'block';
            document.getElementById('metersUsed').focus();
        })
        .catch(err => {
            alert('Грешка при зареждане на данните!');
            console.error(err);
        });
}

function confirmAddMaterial() {
    if (!currentRoll) return;
    
    const meters = parseFloat(document.getElementById('metersUsed').value);
    const operatorId = document.getElementById('operatorSelect').value;
    
    if (!meters || meters <= 0) {
        alert('Въведи валидни метри!');
        return;
    }
    
    if (meters > currentRoll.free_meters) {
        if (!confirm(`Въведените метри (${meters}) надвишават наличните (${currentRoll.free_meters}). Продължи?`)) {
            return;
        }
    }
    
    // AJAX добавяне
    const formData = new FormData();
    formData.append('work_order_id', workOrderId);
    formData.append('roll_id', currentRoll.id);
    formData.append('meters_used', meters);
    formData.append('operator_id', operatorId);
    
    fetch('../../api/add_work_order_material.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Грешка: ' + (data.error || 'Неизвестна грешка'));
        }
    })
    .catch(err => {
        alert('Грешка при добавяне!');
        console.error(err);
    });
}

function cancelAddMaterial() {
    document.getElementById('rollCodeInput').value = '';
    document.getElementById('rollPreview').style.display = 'none';
    document.getElementById('rollCodeInput').focus();
    currentRoll = null;
}

function removeMaterial(id) {
    if (!confirm('Сигурен ли си?')) return;
    
    fetch('../../api/remove_work_order_material.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({id: id})
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Грешка: ' + (data.error || 'Неизвестна грешка'));
        }
    });
}

function completeWorkOrder() {
    const producedRolls = parseInt(document.getElementById('producedRolls').value) || 0;
    
    if (producedRolls === 0) {
        alert('Моля въведи брой произведени ролки!');
        return;
    }
    
    if (!confirm('Сигурен ли си че искаш да приключиш работната карта?\n\nПроизведени ролки: ' + producedRolls + ' бр.\n\nСлед това няма да можеш да я редактираш.')) {
        return;
    }
    
    fetch('../../api/complete_work_order.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            work_order_id: workOrderId,
            produced_rolls: producedRolls
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('Работната карта е приключена успешно!\nПроизведени ролки: ' + producedRolls + ' бр.');
            location.href = 'orders.php';
        } else {
            alert('Грешка: ' + (data.error || 'Неизвестна грешка'));
        }
    });
}

function saveProducedRolls() {
    const producedRolls = parseInt(document.getElementById('producedRolls').value) || 0;
    
    if (producedRolls === 0) {
        alert('Моля въведи брой произведени ролки!');
        return;
    }
    
    fetch('../../api/save_produced_rolls.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            work_order_id: workOrderId,
            produced_rolls: producedRolls
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            document.getElementById('currentProducedRolls').textContent = producedRolls;
            alert('Записани ' + producedRolls + ' ролки!');
            location.reload();
        } else {
            alert('Грешка: ' + (data.error || 'Неизвестна грешка'));
        }
    });
}

function pauseWorkOrder() {
    const producedRolls = parseInt(document.getElementById('producedRolls').value) || 0;
    
    if (!confirm('Постави работната карта на пауза?\n\nПроизведени до момента: ' + producedRolls + ' ролки')) {
        return;
    }
    
    fetch('../../api/pause_work_order.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            work_order_id: workOrderId,
            produced_rolls: producedRolls
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('Работната карта е поставена на пауза!');
            location.href = 'orders.php';
        } else {
            alert('Грешка: ' + (data.error || 'Неизвестна грешка'));
        }
    });
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
