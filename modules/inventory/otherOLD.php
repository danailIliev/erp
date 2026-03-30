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
            setFlash('danger', 'Грешка при изтриване.');
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=products');
    }
}

// ========== GET DATA ==========

if ($type === 'dies') {
    $items = $db->query(
        "SELECT d.*,
                COUNT(DISTINCT o.id) AS orders_count
         FROM dies d
         LEFT JOIN orders o ON o.die_id = d.id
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
                    <!--<th>Име</th>-->
                    <th>Размер (Ш×В)</th>
                    <th>Гап (редове/колони)</th>
                    <th>Редове×Колони</th>
                    <th>ВАЛ</th>
                    <th>Използвана в</th>
                    <th>Общо метри</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($items)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">Няма щанци</td>
                </tr>
            <?php else: ?>
                <?php foreach ($items as $die): ?>
                <tr style="cursor: pointer;" onclick="viewDie(<?= $die['id'] ?>)">
                    <!--<td><?= e($die['name']) ?: '—' ?></td>-->
                    <td><strong><?= fNum($die['width'], 0) ?> × <?= fNum($die['height'], 0) ?> мм</strong></td>
                    <td><?= fNum($die['gap_rows'], 4) ?> / <?= fNum($die['gap_cols'], 1) ?> мм</td>
                    <td><?= $die['num_rows'] ?> × <?= $die['num_cols'] ?></td>
                    <td>
                        <?php if ($die['shaft_number']): ?>
                        <span class="badge bg-primary"><?= e($die['shaft_number']) ?></span>
                        <?php else: ?>
                        —
                        <?php endif; ?>
                    </td>
                    <td><?= $die['orders_count'] ?> поръчки</td>
                    <td><?= fNum($die['total_meters_used'], 0) ?> м</td>
                    <td onclick="event.stopPropagation()">
                        <div class="btn-group btn-group-sm">
                            <button class="btn btn-outline-primary" 
                                    onclick="event.stopPropagation(); editDie(<?= $die['id'] ?>)"
                                    title="Редакция">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <form method="POST" class="d-inline" 
                                  onsubmit="return confirm('Сигурни ли сте?')">
                                <input type="hidden" name="action" value="delete_die">
                                <input type="hidden" name="id" value="<?= $die['id'] ?>">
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
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Име</label>
                            <input type="text" name="name" class="form-control">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">ВАЛ *</label>
                            <input type="text" name="shaft_number" class="form-control" required>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Широчина (мм) *</label>
                            <input type="number" name="width" class="form-control" required step="0.01">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Височина (мм) *</label>
                            <input type="number" name="height" class="form-control" required step="0.01">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Гап редове (мм) *</label>
                            <input type="number" name="gap_rows" class="form-control" required step="0.0001" min="0">
                            <small class="text-muted">Пример: 2.6125</small>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Гап колони (мм) *</label>
                            <input type="number" name="gap_cols" class="form-control" required step="0.0001" min="0">
                            <small class="text-muted">Пример: 3.0000</small>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Брой редове *</label>
                            <input type="number" name="num_rows" class="form-control" value="1" min="1">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Брой колони *</label>
                            <input type="number" name="num_cols" class="form-control" value="1" min="1">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Спецификация (PDF)</label>
                            <input type="file" name="spec_file" class="form-control" accept=".pdf">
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

<!-- Modal: View Die -->
<div class="modal fade" id="modalViewDie">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Преглед на щанца</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="dieViewContent">
                <div class="text-center py-4">
                    <div class="spinner-border" role="status">
                        <span class="visually-hidden">Зареждане...</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Затвори</button>
                <button type="button" class="btn btn-primary" id="btnEditFromView">
                    <i class="bi bi-pencil me-1"></i>Редакция
                </button>
            </div>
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
                <div class="modal-body" id="dieEditContent">
                    <div class="text-center py-4">
                        <div class="spinner-border" role="status">
                            <span class="visually-hidden">Зареждане...</span>
                        </div>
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
let diesData = <?= json_encode($items) ?>;

function viewDie(id) {
    const die = diesData.find(d => d.id == id);
    if (!die) return;
    
    let html = '<div class="row g-3">';
    
    html += '<div class="col-md-6"><label class="small text-muted">Име</label><div>' + (die.name || '—') + '</div></div>';
    html += '<div class="col-md-6"><label class="small text-muted">ВАЛ</label><div><span class="badge bg-primary">' + (die.shaft_number || '—') + '</span></div></div>';
    
    html += '<div class="col-md-6"><label class="small text-muted">Размер (Ш × В)</label><div><strong>' + parseFloat(die.width).toFixed(0) + ' × ' + parseFloat(die.height).toFixed(0) + ' мм</strong></div></div>';
    
    html += '<div class="col-md-6"><label class="small text-muted">Гап редове</label><div>' + parseFloat(die.gap_rows).toFixed(4) + ' мм</div></div>';
    html += '<div class="col-md-6"><label class="small text-muted">Гап колони</label><div>' + parseFloat(die.gap_cols).toFixed(4) + ' мм</div></div>';
    
    html += '<div class="col-md-6"><label class="small text-muted">Редове × Колони</label><div>' + die.num_rows + ' × ' + die.num_cols + '</div></div>';
    
    html += '<div class="col-md-6"><label class="small text-muted">Използвана в</label><div>' + die.orders_count + ' поръчки</div></div>';
    html += '<div class="col-md-6"><label class="small text-muted">Общо метри</label><div>' + parseFloat(die.total_meters_used).toFixed(0) + ' м</div></div>';
    
    if (die.spec_file) {
        html += '<div class="col-12"><label class="small text-muted">Спецификация</label><div>';
        html += '<a href="<?= BASE_URL ?>/assets/uploads/dies/' + die.spec_file + '" target="_blank" class="btn btn-sm btn-outline-primary">';
        html += '<i class="bi bi-file-pdf me-1"></i>Отвори PDF</a></div></div>';
    }
    
    if (die.notes) {
        html += '<div class="col-12"><label class="small text-muted">Бележки</label><div class="alert alert-info mb-0">' + die.notes + '</div></div>';
    }
    
    html += '</div>';
    
    document.getElementById('dieViewContent').innerHTML = html;
    document.getElementById('btnEditFromView').onclick = () => {
        bootstrap.Modal.getInstance(document.getElementById('modalViewDie')).hide();
        editDie(id);
    };
    
    new bootstrap.Modal(document.getElementById('modalViewDie')).show();
}

function editDie(id) {
    const die = diesData.find(d => d.id == id);
    if (!die) return;
    
    let html = '<input type="hidden" name="action" value="edit_die">';
    html += '<input type="hidden" name="id" value="' + die.id + '">';
    html += '<div class="row g-3">';
    
    html += '<div class="col-md-6"><label class="form-label">Име</label>';
    html += '<input type="text" name="name" class="form-control" value="' + (die.name || '') + '"></div>';
    
    html += '<div class="col-md-6"><label class="form-label">ВАЛ *</label>';
    html += '<input type="text" name="shaft_number" class="form-control" value="' + (die.shaft_number || '') + '" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Широчина (мм) *</label>';
    html += '<input type="number" name="width" class="form-control" value="' + die.width + '" step="0.01" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Височина (мм) *</label>';
    html += '<input type="number" name="height" class="form-control" value="' + die.height + '" step="0.01" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Гап редове (мм) *</label>';
    html += '<input type="number" name="gap_rows" class="form-control" value="' + die.gap_rows + '" step="0.0001" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Гап колони (мм) *</label>';
    html += '<input type="number" name="gap_cols" class="form-control" value="' + die.gap_cols + '" step="0.0001" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Брой редове *</label>';
    html += '<input type="number" name="num_rows" class="form-control" value="' + die.num_rows + '" min="1" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Брой колони *</label>';
    html += '<input type="number" name="num_cols" class="form-control" value="' + die.num_cols + '" min="1" required></div>';
    
    if (die.spec_file) {
        html += '<div class="col-12"><label class="small text-muted">Текущ файл:</label><div>';
        html += '<a href="<?= BASE_URL ?>/assets/uploads/dies/' + die.spec_file + '" target="_blank">';
        html += '<i class="bi bi-file-pdf me-1"></i>' + die.spec_file + '</a></div></div>';
    }
    
    html += '<div class="col-md-6"><label class="form-label">Нова спецификация (PDF)</label>';
    html += '<input type="file" name="spec_file" class="form-control" accept=".pdf"></div>';
    
    html += '<div class="col-12"><label class="form-label">Бележки</label>';
    html += '<textarea name="notes" class="form-control" rows="2">' + (die.notes || '') + '</textarea></div>';
    
    html += '</div>';
    
    document.getElementById('dieEditContent').innerHTML = html;
    new bootstrap.Modal(document.getElementById('modalEditDie')).show();
}
</script>

<?php endif; ?>

<!-- ШПУЛИ -->
<?php if ($type === 'cores'): ?>

<div class="card">
    <div class="card-header">Управление на шпули</div>
    <div class="card-body">
        <form method="POST">
            <input type="hidden" name="action" value="update_cores">
            
            <div class="row g-4">
                <?php foreach ($items as $core): ?>
                <div class="col-md-4">
                    <div class="card bg-light">
                        <div class="card-body text-center">
                            <div class="display-4 mb-3">
                                <i class="bi bi-record-circle"></i>
                            </div>
                            <h5>Шпула <?= $core['diameter'] ?> мм</h5>
                            
                            <div class="mb-3">
                                <label class="form-label">Налично количество</label>
                                <input type="number" 
                                       name="core<?= $core['diameter'] ?>_qty" 
                                       class="form-control text-center" 
                                       value="<?= $core['quantity'] ?>" 
                                       min="0">
                            </div>
                            
                            <div class="mb-0">
                                <label class="form-label">Цена €/метър</label>
                                <input type="number" 
                                       name="core<?= $core['diameter'] ?>_price" 
                                       class="form-control text-center" 
                                       value="<?= $core['price_per_meter'] ?>" 
                                       step="0.0001" 
                                       min="0"
                                       required>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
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
                        <?php if (isset($product['stock_quantity']) && $product['stock_quantity'] == 0): ?>
                        <br><span class="badge bg-warning text-dark">Няма наличност</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($product['serial_number']) ?: '—' ?></td>
                    <td>
                        <?php 
                        $qty = isset($product['stock_quantity']) ? $product['stock_quantity'] : $product['quantity'];
                        echo $qty;
                        if ($qty == 0) echo ' <span class="text-danger">(изчерпан)</span>';
                        ?>
                    </td>
                    <td><?= fNum($product['price_per_unit'], 2) ?></td>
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

<?php if ($type === 'products'): ?>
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

<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
