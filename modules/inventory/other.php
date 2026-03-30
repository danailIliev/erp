<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$db = getDB();

// Type: dies, cores, products
$type = get('type', 'dies');

$pageTitle = [
    'dies' => 'Щанци',
    'cores' => 'Шпули',
    'products' => 'Принтери и части'
][$type] ?? 'Склад';

// ========== POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    // ЩАНЦИ
    if ($action === 'add_die') {
        $name = post('name');
        $width = (float)post('width');
        $height = (float)post('height');
        $gapRows = (float)post('gap_rows');
        $gapCols = (float)post('gap_cols');
        $numRows = (int)post('num_rows', 1);
        $numCols = (int)post('num_cols', 1);
        $shaftNumber = post('shaft_number');
        $notes = post('notes');
        
        // File upload
        $specFile = null;
        if (!empty($_FILES['spec_file']['name'])) {
            $specFile = uploadFile($_FILES['spec_file'], 'dies');
        }
        
        try {
            $db->prepare(
                "INSERT INTO dies (name, width, height, gap_rows, gap_cols, num_rows, num_cols, 
                                   shaft_number, spec_file, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $name, $width, $height, $gapRows, $gapCols, $numRows, $numCols,
                $shaftNumber, $specFile, $notes
            ]);
            
            setFlash('success', 'Щанцата е добавена!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=dies');
    }
    
    elseif ($action === 'edit_die') {
        $id = (int)post('id');
        $name = post('name');
        $width = (float)post('width');
        $height = (float)post('height');
        $gapRows = (float)post('gap_rows');
        $gapCols = (float)post('gap_cols');
        $numRows = (int)post('num_rows', 1);
        $numCols = (int)post('num_cols', 1);
        $shaftNumber = post('shaft_number');
        $notes = post('notes');
        
        // File upload
        $specFile = null;
        if (!empty($_FILES['spec_file']['name'])) {
            $specFile = uploadFile($_FILES['spec_file'], 'dies');
        }
        
        try {
            if ($specFile) {
                // With new file
                $db->prepare(
                    "UPDATE dies SET 
                        name = ?, width = ?, height = ?, gap_rows = ?, gap_cols = ?,
                        num_rows = ?, num_cols = ?, shaft_number = ?, spec_file = ?, notes = ?
                     WHERE id = ?"
                )->execute([
                    $name, $width, $height, $gapRows, $gapCols, $numRows, $numCols,
                    $shaftNumber, $specFile, $notes, $id
                ]);
            } else {
                // Without new file
                $db->prepare(
                    "UPDATE dies SET 
                        name = ?, width = ?, height = ?, gap_rows = ?, gap_cols = ?,
                        num_rows = ?, num_cols = ?, shaft_number = ?, notes = ?
                     WHERE id = ?"
                )->execute([
                    $name, $width, $height, $gapRows, $gapCols, $numRows, $numCols,
                    $shaftNumber, $notes, $id
                ]);
            }
            
            setFlash('success', 'Щанцата е обновена!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=dies');
    }
    
    elseif ($action === 'delete_die') {
        $id = (int)post('id');
        
        try {
            $db->prepare("DELETE FROM dies WHERE id = ?")->execute([$id]);
            setFlash('success', 'Щанцата е изтрита.');
        } catch (PDOException $e) {
            setFlash('danger', 'Не може да се изтрие щанца с поръчки.');
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=dies');
    }
    
    // ШПУЛИ
    elseif ($action === 'update_cores') {
        $db->beginTransaction();
        
        try {
            // Update 25mm
            if (isset($_POST['core25_qty'])) {
                $qty = (int)$_POST['core25_qty'];
                $price = (float)$_POST['core25_price'];
                $db->prepare(
                    "UPDATE cores SET quantity = ?, price_per_meter = ? WHERE diameter = 25"
                )->execute([$qty, $price]);
            }
            
            // Update 40mm
            if (isset($_POST['core40_qty'])) {
                $qty = (int)$_POST['core40_qty'];
                $price = (float)$_POST['core40_price'];
                $db->prepare(
                    "UPDATE cores SET quantity = ?, price_per_meter = ? WHERE diameter = 40"
                )->execute([$qty, $price]);
            }
            
            // Update 76mm
            if (isset($_POST['core76_qty'])) {
                $qty = (int)$_POST['core76_qty'];
                $price = (float)$_POST['core76_price'];
                $db->prepare(
                    "UPDATE cores SET quantity = ?, price_per_meter = ? WHERE diameter = 76"
                )->execute([$qty, $price]);
            }
            
            $db->commit();
            setFlash('success', 'Шпулите са обновени!');
        } catch (PDOException $e) {
            $db->rollBack();
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=cores');
    }
    
    // ПРОДУКТИ
    elseif ($action === 'add_product') {
        $name = post('name');
        $serialNumber = post('serial_number');
        $quantity = (int)post('quantity');
        $pricePerUnit = (float)post('price_per_unit');
        $notes = post('notes');
        
        try {
            $db->prepare(
                "INSERT INTO products (name, serial_number, quantity, price_per_unit, notes)
                 VALUES (?, ?, ?, ?, ?)"
            )->execute([$name, $serialNumber, $quantity, $pricePerUnit, $notes]);
            
            setFlash('success', 'Продуктът е добавен!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=products');
    }
    
    elseif ($action === 'edit_product') {
        $id = (int)post('id');
        $name = post('name');
        $serialNumber = post('serial_number');
        $quantity = (int)post('quantity');
        $pricePerUnit = (float)post('price_per_unit');
        $notes = post('notes');
        
        try {
            $db->prepare(
                "UPDATE products 
                 SET name = ?, serial_number = ?, quantity = ?, price_per_unit = ?, notes = ?
                 WHERE id = ?"
            )->execute([$name, $serialNumber, $quantity, $pricePerUnit, $notes, $id]);
            
            setFlash('success', 'Продуктът е обновен!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=products');
    }
    
    elseif ($action === 'delete_product') {
        $id = (int)post('id');
        
        try {
            $db->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
            setFlash('success', 'Продуктът е изтрит.');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=products');
    }
}

// ========== FETCH DATA ==========

if ($type === 'dies') {
    // IMPORTANT: Get REAL meters from work_order_materials, not calculated!
    $items = $db->query(
        "SELECT d.*,
                COUNT(DISTINCT o.id) AS orders_count,
                COALESCE(SUM(wom.meters_used), 0) AS total_meters_used
         FROM dies d
         LEFT JOIN orders o ON o.die_id = d.id
         LEFT JOIN work_orders wo ON wo.order_id = o.id
         LEFT JOIN work_order_materials wom ON wom.work_order_id = wo.id
         GROUP BY d.id
         ORDER BY d.created_at DESC"
    )->fetchAll();
} elseif ($type === 'cores') {
    $items = $db->query("SELECT * FROM cores ORDER BY diameter")->fetchAll();
} elseif ($type === 'products') {
    $items = $db->query("SELECT * FROM products ORDER BY created_at DESC")->fetchAll();
}

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-box me-2"></i><?= $pageTitle ?></h1>
</div>

<?php renderFlash(); ?>

<!-- Type Selector -->
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $type === 'dies' ? 'active' : '' ?>" href="?type=dies">
            <i class="bi bi-scissors me-1"></i>Щанци
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $type === 'cores' ? 'active' : '' ?>" href="?type=cores">
            <i class="bi bi-record-circle me-1"></i>Шпули
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $type === 'products' ? 'active' : '' ?>" href="?type=products">
            <i class="bi bi-printer me-1"></i>Принтери/Части
        </a>
    </li>
</ul>

<!-- ЩАНЦИ -->
<?php if ($type === 'dies'): ?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Списък щанци</span>
        <button class="btn btn-sm btn-navy" data-bs-toggle="modal" data-bs-target="#modalAddDie">
            <i class="bi bi-plus-lg me-1"></i>Добави
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Име</th>
                    <th>Размер (Ш×В)</th>
                    <th>Редове×Колони</th>
                    <th>ВАЛ №</th>
                    <th>📊 Статистика</th>
                    <th>Действие</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($items)): ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">Няма щанци</td>
                </tr>
            <?php else: ?>
                <?php foreach ($items as $die): ?>
                <tr>
                    <td>
                        <strong><?= e($die['name']) ?></strong>
                        <?php if ($die['notes']): ?>
                        <br><small class="text-muted"><?= e($die['notes']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge bg-secondary">
                            <?= number_format($die['width'], 0) ?>×<?= number_format($die['height'], 0) ?>mm
                        </span>
                    </td>
                    <td>
                        <?= e($die['num_rows']) ?>×<?= e($die['num_cols']) ?>
                        <small class="text-muted">(<?= $die['num_rows'] * $die['num_cols'] ?> етикета)</small>
                    </td>
                    <td>
                        <?php if ($die['shaft_number']): ?>
                            <span class="badge bg-secondary"><?= e($die['shaft_number']) ?></span>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="small">
                            <div class="mb-1">
                                <i class="bi bi-clipboard-check text-primary"></i>
                                <strong><?= $die['orders_count'] ?></strong> поръчки
                            </div>
                            <div>
                                <i class="bi bi-rulers text-success"></i>
                                <strong><?= number_format($die['total_meters_used'], 1) ?>м</strong> материал
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <button class="btn btn-outline-primary" 
                                    onclick="viewDieDetails(<?= $die['id'] ?>)"
                                    title="Детайли">
                                <i class="bi bi-eye"></i>
                            </button>
                            <button class="btn btn-outline-secondary" 
                                    onclick="editDie(<?= $die['id'] ?>)"
                                    title="Редактирай">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <form method="POST" class="d-inline" 
                                  onsubmit="return confirm('Сигурни ли сте?')">
                                <input type="hidden" name="action" value="delete_die">
                                <input type="hidden" name="id" value="<?= $die['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger">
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

<!-- Modal: Add Die -->
<div class="modal fade" id="modalAddDie">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title">Добавяне на щанца</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_die">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Име</label>
                            <input type="text" name="name" class="form-control">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">ВАЛ №</label>
                            <input type="text" name="shaft_number" class="form-control">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Широчина (мм) *</label>
                            <input type="number" name="width" class="form-control" step="0.01" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Височина (мм) *</label>
                            <input type="number" name="height" class="form-control" step="0.01" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Разстояние редове (мм) *</label>
                            <input type="number" name="gap_rows" class="form-control" step="0.0001" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Разстояние колони (мм) *</label>
                            <input type="number" name="gap_cols" class="form-control" step="0.0001" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Брой редове *</label>
                            <input type="number" name="num_rows" class="form-control" value="1" min="1" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Брой колони *</label>
                            <input type="number" name="num_cols" class="form-control" value="1" min="1" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Файл спецификация</label>
                        <input type="file" name="spec_file" class="form-control">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Бележки</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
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

<!-- Modal: Edit Die -->
<div class="modal fade" id="modalEditDie">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data" id="formEditDie">
                <div class="modal-header">
                    <h5 class="modal-title">Редакция на щанца</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit_die">
                    <input type="hidden" name="id" id="editDieId">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Име</label>
                            <input type="text" name="name" id="editDieName" class="form-control">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">ВАЛ №</label>
                            <input type="text" name="shaft_number" id="editDieShaft" class="form-control">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Широчина (мм) *</label>
                            <input type="number" name="width" id="editDieWidth" class="form-control" step="0.01" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Височина (мм) *</label>
                            <input type="number" name="height" id="editDieHeight" class="form-control" step="0.01" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Разстояние редове (мм) *</label>
                            <input type="number" name="gap_rows" id="editDieGapRows" class="form-control" step="0.0001" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Разстояние колони (мм) *</label>
                            <input type="number" name="gap_cols" id="editDieGapCols" class="form-control" step="0.0001" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Брой редове *</label>
                            <input type="number" name="num_rows" id="editDieNumRows" class="form-control" min="1" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Брой колони *</label>
                            <input type="number" name="num_cols" id="editDieNumCols" class="form-control" min="1" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Файл спецификация</label>
                        <input type="file" name="spec_file" class="form-control">
                        <small class="text-muted" id="editDieCurrentFile"></small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Бележки</label>
                        <textarea name="notes" id="editDieNotes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-navy">Запази промените</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Die Details Modal -->
<div class="modal fade" id="dieDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Детайли за щанца</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="dieDetailsContent">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Зареждане...</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let diesData = <?= json_encode($items) ?>;

function editDie(id) {
    const die = diesData.find(d => d.id == id);
    if (!die) return;
    
    document.getElementById('editDieId').value = die.id;
    document.getElementById('editDieName').value = die.name || '';
    document.getElementById('editDieShaft').value = die.shaft_number || '';
    document.getElementById('editDieWidth').value = die.width;
    document.getElementById('editDieHeight').value = die.height;
    document.getElementById('editDieGapRows').value = die.gap_rows;
    document.getElementById('editDieGapCols').value = die.gap_cols;
    document.getElementById('editDieNumRows').value = die.num_rows;
    document.getElementById('editDieNumCols').value = die.num_cols;
    document.getElementById('editDieNotes').value = die.notes || '';
    
    const fileInfo = die.spec_file ? 'Текущ файл: ' + die.spec_file : '';
    document.getElementById('editDieCurrentFile').textContent = fileInfo;
    
    new bootstrap.Modal(document.getElementById('modalEditDie')).show();
}

function viewDieDetails(dieId) {
    const modal = new bootstrap.Modal(document.getElementById('dieDetailsModal'));
    const content = document.getElementById('dieDetailsContent');
    
    // Show loading
    content.innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Зареждане...</span>
            </div>
        </div>
    `;
    
    modal.show();
    
    // Fetch details
    fetch('../../api/get_die_details.php?id=' + dieId)
        .then(r => r.json())
        .then(data => {
            if (data.error) {
                content.innerHTML = `<div class="alert alert-danger">${data.error}</div>`;
                return;
            }
            
            const die = data.die;
            const orders = data.orders;
            
            let html = `
                <div class="row mb-4">
                    <div class="col-md-6">
                        <h6 class="text-muted">Информация за щанцата</h6>
                        <table class="table table-sm">
                            <tr>
                                <th width="40%">Име:</th>
                                <td><strong>${die.name || '-'}</strong></td>
                            </tr>
                            <tr>
                                <th>Размер:</th>
                                <td>${die.width}mm × ${die.height}mm</td>
                            </tr>
                            <tr>
                                <th>Редове × Колони:</th>
                                <td>${die.num_rows} × ${die.num_cols} = ${die.num_rows * die.num_cols} етикета</td>
                            </tr>
                            <tr>
                                <th>ВАЛ №:</th>
                                <td>${die.shaft_number ? '<span class="badge bg-info">' + die.shaft_number + '</span>' : '-'}</td>
                            </tr>
                            <tr>
                                <th>Разстояния:</th>
                                <td>Редове: ${die.gap_rows}mm, Колони: ${die.gap_cols}mm</td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-muted">Статистика</h6>
                        <div class="card bg-light">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span>Общо поръчки:</span>
                                    <span class="badge bg-primary fs-6">${die.orders_count}</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span>Общо метри материал:</span>
                                    <span class="badge bg-success fs-6">${parseFloat(die.total_meters_used).toFixed(1)}м</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span>Първо използване:</span>
                                    <span class="text-muted">${die.first_used_date || '-'}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <hr>
                
                <h6 class="text-muted mb-3">Поръчки с тази щанца (${orders.length})</h6>
            `;
            
            if (orders.length === 0) {
                html += '<div class="alert alert-info">Няма поръчки с тази щанца</div>';
            } else {
                html += `
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>Поръчка</th>
                                    <th>Клиент</th>
                                    <th>Рулони</th>
                                    <th>Етикети/рулон</th>
                                    <th>Метри материал</th>
                                    <th>Статус</th>
                                    <th>Дата</th>
                                </tr>
                            </thead>
                            <tbody>
                `;
                
                orders.forEach(order => {
                    const statusBadges = {
                        'new': 'bg-secondary',
                        'pending': 'bg-warning',
                        'in_production': 'bg-primary',
                        'completed': 'bg-success'
                    };
                    
                    const statusNames = {
                        'new': 'Нова',
                        'pending': 'Чакаща',
                        'in_production': 'В производство',
                        'completed': 'Завършена'
                    };
                    
                    const metersUsed = parseFloat(order.meters_used).toFixed(1);
                    
                    html += `
                        <tr>
                            <td><strong>${order.label_name}</strong></td>
                            <td>${order.client_name}</td>
                            <td>${order.total_rolls}</td>
                            <td>${parseInt(order.labels_per_roll).toLocaleString()}</td>
                            <td><span class="badge bg-success">${metersUsed}м</span></td>
                            <td><span class="badge ${statusBadges[order.status]}">${statusNames[order.status]}</span></td>
                            <td>${new Date(order.created_at).toLocaleDateString('bg-BG')}</td>
                        </tr>
                    `;
                });
                
                html += `
                            </tbody>
                        </table>
                    </div>
                `;
            }
            
            content.innerHTML = html;
        })
        .catch(err => {
            content.innerHTML = `<div class="alert alert-danger">Грешка при зареждане: ${err.message}</div>`;
        });
}
</script>

<?php endif; ?>

<!-- ШПУЛИ -->
<?php if ($type === 'cores'): ?>

<div class="card">
    <div class="card-header">
        Наличност шпули
    </div>
    <div class="card-body">
        <form method="POST">
            <input type="hidden" name="action" value="update_cores">
            
            <?php foreach ($items as $core): ?>
            <div class="row align-items-end mb-3">
                <div class="col-md-3">
                    <label class="form-label"><strong>Шпула <?= $core['diameter'] ?>мм</strong></label>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Количество (бр.)</label>
                    <input type="number" 
                           name="core<?= $core['diameter'] ?>_qty" 
                           class="form-control" 
                           value="<?= $core['quantity'] ?>" 
                           min="0" 
                           required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Цена €/м</label>
                    <input type="number" 
                           name="core<?= $core['diameter'] ?>_price" 
                           class="form-control" 
                           value="<?= $core['price_per_meter'] ?>" 
                           step="0.0001" 
                           min="0" 
                           required>
                </div>
            </div>
            <?php endforeach; ?>
            
            <div class="mt-4">
                <button type="submit" class="btn btn-navy">
                    <i class="bi bi-check2 me-1"></i>Запази промените
                </button>
            </div>
        </form>
    </div>
</div>

<?php endif; ?>

<!-- ПРОДУКТИ -->
<?php if ($type === 'products'): ?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Списък продукти</span>
        <button class="btn btn-sm btn-navy" data-bs-toggle="modal" data-bs-target="#modalAddProduct">
            <i class="bi bi-plus-lg me-1"></i>Добави
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Наименование</th>
                    <th>Сериен №</th>
                    <th>Количество</th>
                    <th>Цена €/бр.</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($items)): ?>
                <tr>
                    <td colspan="5" class="text-center text-muted py-4">Няма продукти</td>
                </tr>
            <?php else: ?>
                <?php foreach ($items as $product): ?>
                <tr>
                    <td>
                        <strong><?= e($product['name']) ?></strong>
                        <?php if (isset($product['notes']) && $product['notes']): ?>
                        <br><small class="text-muted"><?= e($product['notes']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?= e($product['serial_number']) ?: '—' ?></td>
                    <td>
                        <?= $product['quantity'] ?>
                        <?php if ($product['quantity'] == 0): ?>
                            <span class="text-danger">(изчерпан)</span>
                        <?php endif; ?>
                    </td>
                    <td><?= number_format($product['price_per_unit'], 2) ?> €</td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <button class="btn btn-outline-primary" 
                                    onclick="editProduct(<?= $product['id'] ?>)"
                                    title="Редакция">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <form method="POST" class="d-inline" 
                                  onsubmit="return confirm('Сигурни ли сте?')">
                                <input type="hidden" name="action" value="delete_product">
                                <input type="hidden" name="id" value="<?= $product['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger">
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

<!-- Modal: Add Product -->
<div class="modal fade" id="modalAddProduct">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Добавяне на продукт</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_product">
                    
                    <div class="mb-3">
                        <label class="form-label">Наименование *</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Сериен номер</label>
                        <input type="text" name="serial_number" class="form-control">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Количество *</label>
                        <input type="number" name="quantity" class="form-control" value="1" min="0">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Цена €/бр. *</label>
                        <input type="number" name="price_per_unit" class="form-control" 
                               step="0.01" min="0" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Бележки</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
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

<!-- Modal: Edit Product -->
<div class="modal fade" id="modalEditProduct">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="formEditProduct">
                <div class="modal-header">
                    <h5 class="modal-title">Редакция на продукт</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit_product">
                    <input type="hidden" name="id" id="editProductId">
                    
                    <div class="mb-3">
                        <label class="form-label">Наименование *</label>
                        <input type="text" name="name" id="editProductName" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Сериен номер</label>
                        <input type="text" name="serial_number" id="editProductSerial" class="form-control">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Количество *</label>
                        <input type="number" name="quantity" id="editProductQty" class="form-control" min="0">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Цена €/бр. *</label>
                        <input type="number" name="price_per_unit" id="editProductPrice" 
                               class="form-control" step="0.01" min="0" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Бележки</label>
                        <textarea name="notes" id="editProductNotes" class="form-control" rows="2"></textarea>
                    </div>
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
let productsData = <?= json_encode($items) ?>;

function editProduct(id) {
    const product = productsData.find(p => p.id == id);
    if (!product) return;
    
    document.getElementById('editProductId').value = product.id;
    document.getElementById('editProductName').value = product.name;
    document.getElementById('editProductSerial').value = product.serial_number || '';
    document.getElementById('editProductQty').value = product.quantity;
    document.getElementById('editProductPrice').value = product.price_per_unit;
    document.getElementById('editProductNotes').value = product.notes || '';
    
    new bootstrap.Modal(document.getElementById('modalEditProduct')).show();
}
</script>

<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
