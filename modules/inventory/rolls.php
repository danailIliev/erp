<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE, ROLE_OPERATOR);

$pageTitle = 'Рулони';
$db = getDB();

// View: available (налични) или reserved (резервирани)
$view = get('view', 'available');

// ========== POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    if ($action === 'add') {
        $code = post('code');
        $materialId = (int)post('material_id');
        $width = (float)post('width');
        $totalLength = (float)post('total_length');
        $pricePerSqm = (float)post('price_per_sqm');
        $deliveryDate = post('delivery_date');
        $supplier = post('supplier');
        $notes = post('notes');
        
        $errors = validateRequired([
            'code' => 'КОД',
            'material_id' => 'Артикул материал',
            'width' => 'Широчина',
            'total_length' => 'Дължина',
            'price_per_sqm' => 'Цена'
        ], $_POST);
        
        if (empty($errors)) {
            try {
                $db->prepare(
                    "INSERT INTO rolls 
                     (code, material_id, width, total_length, remaining_length, price_per_sqm, 
                      delivery_date, supplier, notes, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'available')"
                )->execute([
                    $code, $materialId, $width, $totalLength, $totalLength, 
                    $pricePerSqm, $deliveryDate, $supplier, $notes
                ]);
                
                setFlash('success', 'Рулонът е добавен успешно!');
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), 'Duplicate') !== false) {
                    setFlash('danger', 'Рулон с този КОД вече съществува!');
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
    
    elseif ($action === 'split') {
        $rollId = (int)post('roll_id');
        $metersForNewRolls = (float)post('meters_for_new_rolls');
        $width1 = (float)post('width1');
        $width2 = (float)post('width2');
        $code1 = post('code1');
        $code2 = post('code2');
        
        // Вземи оригиналния рулон
        $stmt = $db->prepare("SELECT * FROM rolls WHERE id = ?");
        $stmt->execute([$rollId]);
        $original = $stmt->fetch();
        
        if (!$original) {
            setFlash('danger', 'Рулонът не е намерен!');
            redirect($_SERVER['PHP_SELF']);
        }
        
        // Провери налични метри
        $availableMeters = $original['remaining_length'];
        
        if ($metersForNewRolls <= 0) {
            setFlash('danger', 'Въведи валидни метри за новите рулони!');
            redirect($_SERVER['PHP_SELF']);
        }
        
        if ($metersForNewRolls > $availableMeters) {
            setFlash('danger', "Недостатъчни метри! Налични: {$availableMeters}м, Поискани: {$metersForNewRolls}м");
            redirect($_SERVER['PHP_SELF']);
        }
        
        if ($width1 + $width2 > $original['width']) {
            setFlash('danger', 'Сумата на широчините надвишава оригиналната!');
            redirect($_SERVER['PHP_SELF']);
        }
        
        $db->beginTransaction();
        
        try {
            // Създай нов рулон за широчина 1
            $db->prepare(
                "INSERT INTO rolls 
                 (code, material_id, width, total_length, remaining_length, reserved_length,
                  grouped_quantity, price_per_sqm, delivery_date, supplier, status, parent_id, notes)
                 VALUES (?, ?, ?, ?, ?, 0, 1, ?, ?, ?, 'available', ?, ?)"
            )->execute([
                $code1, 
                $original['material_id'], 
                $width1, 
                $metersForNewRolls,
                $metersForNewRolls,
                $original['price_per_sqm'],
                $original['delivery_date'], 
                $original['supplier'], 
                $rollId,
                "Разрязан от {$original['code']} ({$metersForNewRolls}м)"
            ]);
            
            // Създай нов рулон за широчина 2
            $db->prepare(
                "INSERT INTO rolls 
                 (code, material_id, width, total_length, remaining_length, reserved_length,
                  grouped_quantity, price_per_sqm, delivery_date, supplier, status, parent_id, notes)
                 VALUES (?, ?, ?, ?, ?, 0, 1, ?, ?, ?, 'available', ?, ?)"
            )->execute([
                $code2, 
                $original['material_id'], 
                $width2, 
                $metersForNewRolls,
                $metersForNewRolls,
                $original['price_per_sqm'],
                $original['delivery_date'], 
                $original['supplier'], 
                $rollId,
                "Разрязан от {$original['code']} ({$metersForNewRolls}м)"
            ]);
            
            // Намали метрите на оригинала
            $newTotalLength = $original['total_length'] - $metersForNewRolls;
            $newRemainingLength = $original['remaining_length'] - $metersForNewRolls;
            
            if ($newRemainingLength > 0) {
                // Остават метри в оригинала - само update метрите
                $db->prepare(
                    "UPDATE rolls 
                     SET total_length = ?,
                         remaining_length = ?
                     WHERE id = ?"
                )->execute([$newTotalLength, $newRemainingLength, $rollId]);
                
                $msg = "Разрязани успешно! Оригиналният рулон остава с {$newRemainingLength}м.";
            } else {
                // Няма останали метри - маркирай като изразходван
                $db->prepare(
                    "UPDATE rolls SET status = 'split', remaining_length = 0 WHERE id = ?"
                )->execute([$rollId]);
                
                $msg = "Всички метри са разрязани успешно!";
            }
            
            $db->commit();
            setFlash('success', $msg);
        } catch (PDOException $e) {
            $db->rollBack();
            setFlash('danger', 'Грешка при разрязване: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'edit_roll') {
        $id = (int)post('id');
        $code = post('code');
        $materialId = (int)post('material_id');
        $width = (float)post('width');
        $totalLength = (float)post('total_length');
        $groupedQuantity = (int)post('grouped_quantity', 1);
        $pricePerSqm = (float)post('price_per_sqm');
        $supplier = post('supplier');
        $notes = post('notes');
        
        try {
            $db->prepare(
                "UPDATE rolls 
                 SET code = ?, material_id = ?, width = ?, total_length = ?, 
                     remaining_length = ?, grouped_quantity = ?, price_per_sqm = ?, 
                     supplier = ?, notes = ?
                 WHERE id = ?"
            )->execute([
                $code, $materialId, $width, $totalLength, $totalLength, 
                $groupedQuantity, $pricePerSqm, $supplier, $notes, $id
            ]);
            
            setFlash('success', 'Рулонът е обновен успешно!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'delete') {
        $id = (int)post('id');
        
        try {
            $db->prepare("DELETE FROM rolls WHERE id = ?")->execute([$id]);
            setFlash('success', 'Рулонът е изтрит.');
        } catch (PDOException $e) {
            setFlash('danger', 'Не може да се изтрие рулон с резервации.');
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
}

// ========== GET DATA ==========

// Филтри
$filterCategory = (int)get('category', 0);
$filterArticle = (int)get('article', 0);
$filterWidth = get('width', '');
$search = get('search', '');

// SQL за рулони
$sql = "SELECT r.*, 
               m.name AS material_name,
               m.code AS material_code,
               c.name AS category_name,
               (r.remaining_length - r.reserved_length) AS free_length,
               COALESCE(r.grouped_quantity, 1) AS grouped_quantity,
               ROUND((r.remaining_length / NULLIF(r.total_length, 0)) * 100, 1) AS stock_pct
        FROM rolls r
        JOIN raw_materials m ON m.id = r.material_id
        JOIN material_categories c ON c.id = m.category_id
        WHERE 1=1";

if ($view === 'available') {
    $sql .= " AND r.status = 'available' AND (r.remaining_length - r.reserved_length) > 0";
} elseif ($view === 'reserved') {
    $sql .= " AND r.reserved_length > 0";
}

$params = [];

if ($filterCategory) {
    $sql .= " AND c.id = ?";
    $params[] = $filterCategory;
}

if ($filterArticle) {
    $sql .= " AND m.id = ?";
    $params[] = $filterArticle;
}

if ($filterWidth) {
    $sql .= " AND r.width = ?";
    $params[] = (float)$filterWidth;
}

if ($search) {
    $sql .= " AND (r.code LIKE ? OR m.name LIKE ? OR c.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY free_length ASC, r.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$rolls = $stmt->fetchAll();

// Категории за филтър
$categories = $db->query("SELECT * FROM material_categories ORDER BY name")->fetchAll();

// Артикули за dropdown
$articles = $db->query(
    "SELECT a.*, c.name AS category_name 
     FROM raw_materials a
     JOIN material_categories c ON c.id = a.category_id
     ORDER BY c.name, a.name"
)->fetchAll();

// Статистика
$totalRolls = count($rolls);
$totalLength = array_sum(array_column($rolls, 'remaining_length'));
$totalFree = array_sum(array_column($rolls, 'free_length'));
$totalReserved = array_sum(array_column($rolls, 'reserved_length'));

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-circle me-2"></i><?= $pageTitle ?></h1>
        <p class="text-muted mb-0">
            Общо: <?= $totalRolls ?> рулона | 
            <?= fNum($totalLength, 0) ?> м (<?= fNum($totalFree, 0) ?> м свободни)
        </p>
    </div>
    <button class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#modalAdd">
        <i class="bi bi-plus-lg me-1"></i>Добави рулон
    </button>
</div>

<?php renderFlash(); ?>

<!-- Tabs: Налични / Резервирани -->
<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link <?= $view === 'available' ? 'active' : '' ?>" 
           href="?view=available">
            <i class="bi bi-check-circle me-1"></i>Налични
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'reserved' ? 'active' : '' ?>" 
           href="?view=reserved">
            <i class="bi bi-lock me-1"></i>Резервирани
        </a>
    </li>
</ul>

<!-- Филтри -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            <input type="hidden" name="view" value="<?= $view ?>">
            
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
                <label class="form-label small">Артикул</label>
                <select name="article" class="form-select form-select-sm">
                    <option value="">Всички</option>
                    <?php foreach ($articles as $art): ?>
                    <option value="<?= $art['id'] ?>" <?= $filterArticle == $art['id'] ? 'selected' : '' ?>>
                        <?= e($art['category_name']) ?> - <?= e($art['name']) ?>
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
                       value="<?= e($search) ?>" placeholder="КОД, материал...">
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
                    <!--<th>Категория</th>-->
                    <th>Артикул</th>
                    <th>Ширина</th>
                    <!--<th>Начална дл.</th>-->
                    <th>Оставащи м</th>
                    <?php if ($view === 'available'): ?>
                    <th>Свободни м</th>
                    <?php else: ?>
                    <th>Резервирани м</th>
                    <?php endif; ?>
                    <th>%</th>
                    <th>Цена €/м²</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rolls)): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">
                        Няма рулони
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($rolls as $roll): 
                    $progressColor = $roll['stock_pct'] > 50 ? 'success' : ($roll['stock_pct'] > 20 ? 'warning' : 'danger');
                ?>
                <tr>
                    <td>
                        <strong><?= e($roll['code']) ?></strong>
                        <?php if ($roll['parent_id']): ?>
                        <br><small class="text-muted">
                            <i class="bi bi-arrow-return-right"></i> От #<?= $roll['parent_id'] ?>
                        </small>
                        <?php endif; ?>
                    </td>
                    <!--<td><?= e($roll['category_name']) ?></td>-->
                    <td>
                        <?= e($roll['material_name']) ?>
                        <br><small class="text-muted"><?= e($roll['material_code']) ?></small>
                    </td>
                    <td><?= fNum($roll['width'], 0) ?> мм</td>
                    <!--<td><?= fNum($roll['total_length'], 0) ?> м</td>-->
                    <td><?= fNum($roll['remaining_length'], 0) ?> м</td>
                    <?php if ($view === 'available'): ?>
                    <td><strong><?= fNum($roll['free_length'], 0) ?> м</strong></td>
                    <?php else: ?>
                    <td><strong class="text-warning"><?= fNum($roll['reserved_length'], 0) ?> м</strong></td>
                    <?php endif; ?>
                    <td>
                        <div class="progress" style="height: 20px; width: 60px;">
                            <div class="progress-bar bg-<?= $progressColor ?>" 
                                 style="width: <?= $roll['stock_pct'] ?>%">
                                <?= $roll['stock_pct'] ?>%
                            </div>
                        </div>
                    </td>
                    <td><?= fNum($roll['price_per_sqm'], 4) ?></td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <?php if ($view === 'available' && $roll['status'] === 'available'): ?>
                            <button class="btn btn-outline-primary btn-split-roll" 
                                    data-id="<?= $roll['id'] ?>"
                                    data-code="<?= e($roll['code']) ?>"
                                    data-width="<?= $roll['width'] ?>"
                                    data-grouped-qty="<?= $roll['grouped_quantity'] ?: 1 ?>"
                                    data-total-length="<?= $roll['total_length'] ?>"
                                    title="Разрежи">
                                <i class="bi bi-scissors"></i>
                            </button>
                            <?php endif; ?>
                            
                            <button class="btn btn-outline-primary btn-edit-roll" 
                                    data-id="<?= $roll['id'] ?>"
                                    title="Редакция">
                                <i class="bi bi-pencil"></i>
                            </button>
                            
                            <form method="POST" class="d-inline" 
                                  onsubmit="return confirm('Сигурни ли сте?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $roll['id'] ?>">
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

<!-- Modal: Add Roll -->
<div class="modal fade" id="modalAdd">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Добавяне на рулон</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle me-2"></i>
                        <strong>Групиране:</strong> Ако имате 20 рулона × 100м, въведете 
                        общо <strong>2000м</strong> и маркирайте всички с един КОД.
                    </div>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">КОД *</label>
                            <input type="text" name="code" class="form-control" required
                                   placeholder="напр. TEST-001">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Артикул материал *</label>
                            <select name="material_id" class="form-select" required>
                                <option value="">-- Избери --</option>
                                <?php foreach ($articles as $art): ?>
                                <option value="<?= $art['id'] ?>">
                                    <?= e($art['category_name']) ?> - <?= e($art['name']) ?>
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
                            <label class="form-label">Обща дължина (м) *</label>
                            <input type="number" name="total_length" class="form-control" required
                                   step="0.01" min="0">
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
                        
                        <div class="col-md-6">
                            <label class="form-label">Доставчик</label>
                            <input type="text" name="supplier" class="form-control">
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

<!-- Modal: Split Roll -->
<div class="modal fade" id="modalSplit">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Разрязване на рулон</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="split">
                    <input type="hidden" name="roll_id" id="split_roll_id">
                    
                    <div class="alert alert-info">
                        <i class="bi bi-scissors me-2"></i>
                        Разрязване на рулон на две нови ширини.
                    </div>
                    
                    <div class="mb-3">
                        <strong>Оригинален рулон:</strong>
                        <div id="split_original_info" class="text-muted"></div>
                    </div>
                    
                    <hr>
                    
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Метри за новите рулони *</label>
                            <input type="number" name="meters_for_new_rolls" id="metersForNewRolls" 
                                   class="form-control" step="0.01" min="0" required
                                   placeholder="напр. 5000">
                            <small class="text-muted">
                                Налични: <span id="availableMeters"></span> м<br>
                                Всеки от двата нови рулона ще има тази дължина
                            </small>
                        </div>
                        
                        <div class="col-12">
                            <div class="alert alert-warning">
                                <strong>Пример:</strong> Оригинал 250мм × 20000м, взимаш 5000м за разрязване:<br>
                                → Оригинал остава: 250мм × 15000м (20000 - 5000)<br>
                                → Нов рулон 1: 120мм × 5000м<br>
                                → Нов рулон 2: 130мм × 5000м
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Нова широчина 1 (мм) *</label>
                            <input type="number" name="width1" class="form-control" required
                                   step="0.01" min="0" id="width1">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">КОД за широчина 1 *</label>
                            <input type="text" name="code1" class="form-control" required
                                   id="code1" placeholder="напр. MAT-120">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Нова широчина 2 (мм) *</label>
                            <input type="number" name="width2" class="form-control" required
                                   step="0.01" min="0" id="width2">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">КОД за широчина 2 *</label>
                            <input type="text" name="code2" class="form-control" required
                                   id="code2" placeholder="напр. MAT-130">
                        </div>
                        
                        <div class="col-12">
                            <div id="splitPreview" class="alert alert-secondary" style="display: none;">
                                <strong>Резултат:</strong>
                                <ul class="mb-0" id="splitPreviewList"></ul>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-scissors me-1"></i>Разрежи
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let rollsData = <?= json_encode($rolls) ?>;
let articlesData = <?= json_encode($articles) ?>;

// Event listeners за бутони
document.addEventListener('DOMContentLoaded', function() {
    // Split buttons
    document.querySelectorAll('.btn-split-roll').forEach(btn => {
        btn.addEventListener('click', function() {
            const rollId = parseInt(this.dataset.id);
            const code = this.dataset.code;
            const width = parseFloat(this.dataset.width);
            const groupedQty = parseInt(this.dataset.groupedQty) || 1;
            const totalLength = parseFloat(this.dataset.totalLength);
            
            openSplitModal(rollId, code, width, groupedQty, totalLength);
        });
    });
    
    // Edit buttons
    document.querySelectorAll('.btn-edit-roll').forEach(btn => {
        btn.addEventListener('click', function() {
            const rollId = parseInt(this.dataset.id);
            editRoll(rollId);
        });
    });
});

function openSplitModal(rollId, code, width, groupedQty, totalLength) {
    try {
        // Validate inputs
        if (!rollId || !code) {
            throw new Error('Липсват задължителни данни');
        }
        
        // Use defaults for optional values
        totalLength = parseFloat(totalLength) || 0;
        width = parseFloat(width) || 0;
        
        console.log('Opening split modal:', {rollId, code, width, totalLength});
        
        // Set values
        document.getElementById('split_roll_id').value = rollId;
        document.getElementById('availableMeters').textContent = totalLength.toFixed(2);
        document.getElementById('metersForNewRolls').max = totalLength;
        
        document.getElementById('split_original_info').textContent = 
            `КОД: ${code} | Широчина: ${width} мм | Налични: ${totalLength} м`;
        
        // Auto-generate codes
        document.getElementById('code1').value = code + '-A';
        document.getElementById('code2').value = code + '-B';
        
        // Clear widths and meters
        document.getElementById('width1').value = '';
        document.getElementById('width2').value = '';
        document.getElementById('metersForNewRolls').value = '';
        
        // Show modal
        const modalElement = document.getElementById('modalSplit');
        if (!modalElement) {
            throw new Error('Modal element not found');
        }
        
        const modal = new bootstrap.Modal(modalElement);
        modal.show();
        
        console.log('Modal opened successfully');
    } catch (error) {
        console.error('Error opening split modal:', error);
        alert('Грешка при отваряне на прозореца: ' + error.message);
    }
}

function editRoll(id) {
    const roll = rollsData.find(r => r.id == id);
    if (!roll) return;
    
    let html = '<input type="hidden" name="action" value="edit_roll">';
    html += '<input type="hidden" name="id" value="' + id + '">';
    html += '<div class="row g-3">';
    
    html += '<div class="col-md-6"><label class="form-label">КОД *</label>';
    html += '<input type="text" name="code" class="form-control" value="' + (roll.code || '') + '" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Артикул материал *</label>';
    html += '<select name="material_id" class="form-select" required>';
    articlesData.forEach(art => {
        const selected = art.id == roll.material_id ? ' selected' : '';
        html += `<option value="${art.id}"${selected}>${art.category_name} - ${art.name}</option>`;
    });
    html += '</select></div>';
    
    html += '<div class="col-md-4"><label class="form-label">Широчина (мм) *</label>';
    html += '<input type="number" name="width" class="form-control" value="' + roll.width + '" step="0.01" required></div>';
    
    html += '<div class="col-md-4"><label class="form-label">Обща дължина (м) *</label>';
    html += '<input type="number" name="total_length" class="form-control" value="' + roll.total_length + '" step="0.01" required></div>';
    
    html += '<div class="col-md-4"><label class="form-label">Брой рулони</label>';
    html += '<input type="number" name="grouped_quantity" class="form-control" value="' + (roll.grouped_quantity || 1) + '" min="1"></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Цена €/м² *</label>';
    html += '<input type="number" name="price_per_sqm" class="form-control" value="' + roll.price_per_sqm + '" step="0.0001" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Доставчик</label>';
    html += '<input type="text" name="supplier" class="form-control" value="' + (roll.supplier || '') + '"></div>';
    
    html += '<div class="col-12"><label class="form-label">Бележки</label>';
    html += '<textarea name="notes" class="form-control" rows="2">' + (roll.notes || '') + '</textarea></div>';
    
    html += '</div>';
    
    document.getElementById('editRollContent').innerHTML = html;
    new bootstrap.Modal(document.getElementById('modalEditRoll')).show();
}
</script>

<!-- Modal: Edit Roll -->
<div class="modal fade" id="modalEditRoll">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Редакция на рулон</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="editRollContent">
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

<?php include __DIR__ . '/../../includes/footer.php'; ?>
