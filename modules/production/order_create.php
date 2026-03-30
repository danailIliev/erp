<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$db = getDB();
$orderId = (int)get('id', 0);
$isEdit = $orderId > 0;

// GET order за редакция
$order = null;
$existingReservations = [];
$isViewOnly = false; // View-only mode за приключени поръчки

if ($isEdit) {
    $stmt = $db->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        setFlash('danger', 'Поръчката не е намерена!');
        redirect('orders.php');
    }
    
    // View-only mode за приключени поръчки
    if ($order['status'] === 'completed') {
        $isViewOnly = true;
        // Ако се опита да submit приключена поръчка (без view параметър)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            setFlash('danger', 'Не може да редактираш приключена поръчка! Материалите са изразходвани и етикетите са произведени.');
            redirect('orders.php');
        }
    }
    
    // Get existing reservations
    $stmt = $db->prepare("SELECT roll_id, reserved_length FROM reservations WHERE order_id = ?");
    $stmt->execute([$orderId]);
    foreach ($stmt->fetchAll() as $res) {
        $existingReservations[$res['roll_id']] = $res['reserved_length'];
    }
}

// Page title според режима
$pageTitle = $isViewOnly ? 'Преглед на поръчка' : ($isEdit ? 'Редакция на поръчка' : 'Нова поръчка');

// POST: Създаване/обновяване
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientId = (int)post('client_id');
    $materialCategoryId = (int)post('material_category_id');
    $labelTemplateId = post('label_template_id') ? (int)post('label_template_id') : null;
    $labelName = post('label_name');
    $dieId = post('die_id') ? (int)post('die_id') : null;
    $coreDiameter = (int)post('core_diameter');
    $labelsPerRow = (int)post('labels_per_row');
    $labelsPerRoll = (int)post('labels_per_roll');
    $totalRolls = (int)post('total_rolls');
    $price = post('price') ? (float)post('price') : null;
    $priceUnit = post('price_unit');
    $deadline = post('deadline') ?: null;
    $hasPrint = post('has_print') ? 1 : 0;
    $isPending = post('is_pending') ? 1 : 0;
    $notes = post('notes');
    $reservedRolls = post('reserved_rolls', []);
    $productionBatchId = post('production_batch_id') ?: null; // ВАЛ номер
    
    $status = $isPending ? 'pending' : 'new';
    
    $errors = validateRequired([
        'client_id' => 'Клиент',
        'material_category_id' => 'Материал',
        'label_name' => 'Име на етикет',
        'core_diameter' => 'Шпула',
        'labels_per_row' => 'Етикети на ред',
        'labels_per_roll' => 'Етикети в ролка',
        'total_rolls' => 'Общо ролки'
    ], $_POST);
    
    if (empty($errors)) {
        $db->beginTransaction();
        
        try {
            // File upload
            $uploadedFile = null;
            if (!empty($_FILES['spec_file']['name'])) {
                $uploadedFile = uploadFile($_FILES['spec_file'], 'orders');
            }
            
            if ($isEdit) {
                // UPDATE
                $db->prepare(
                    "UPDATE orders SET
                        client_id = ?, material_category_id = ?, label_template_id = ?,
                        label_name = ?, die_id = ?, core_diameter = ?,
                        labels_per_row = ?, labels_per_roll = ?, total_rolls = ?,
                        price = ?, price_unit = ?, deadline = ?, has_print = ?,
                        status = ?, notes = ?
                     WHERE id = ?"
                )->execute([
                    $clientId, $materialCategoryId, $labelTemplateId,
                    $labelName, $dieId, $coreDiameter,
                    $labelsPerRow, $labelsPerRoll, $totalRolls,
                    $price, $priceUnit, $deadline, $hasPrint,
                    $status, $notes, $orderId
                ]);
                
                $newOrderId = $orderId;
                
                // Auto-create label template if new (same as INSERT)
                if (!$labelTemplateId && $dieId) {
                    $db->prepare(
                        "INSERT INTO label_templates 
                         (client_id, material_category_id, name, die_id, core_diameter,
                          labels_per_row, labels_per_roll, last_price, last_price_unit)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    )->execute([
                        $clientId, $materialCategoryId, $labelName, $dieId, $coreDiameter,
                        $labelsPerRow, $labelsPerRoll, $price, $priceUnit
                    ]);
                    
                    // ПОПРАВКА: Обнови orders с новия template_id
                    $newTemplateId = $db->lastInsertId();
                    $db->prepare(
                        "UPDATE orders SET label_template_id = ? WHERE id = ?"
                    )->execute([$newTemplateId, $orderId]);
                }
                // Update last_price for existing template
                elseif ($labelTemplateId && $price) {
                    $db->prepare(
                        "UPDATE label_templates 
                         SET last_price = ?, last_price_unit = ?
                         WHERE id = ?"
                    )->execute([$price, $priceUnit, $labelTemplateId]);
                }
                
                // Delete old file entry if new file uploaded
                if ($uploadedFile) {
                    $db->prepare("DELETE FROM order_files WHERE order_id = ?")->execute([$orderId]);
                }
                
            } else {
                // INSERT
                $db->prepare(
                    "INSERT INTO orders 
                     (client_id, employee_id, label_template_id, material_category_id,
                      label_name, die_id, core_diameter, labels_per_row, labels_per_roll,
                      total_rolls, price, price_unit, deadline, has_print, status, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $clientId, currentUser()['id'], $labelTemplateId, $materialCategoryId,
                    $labelName, $dieId, $coreDiameter, $labelsPerRow, $labelsPerRoll,
                    $totalRolls, $price, $priceUnit, $deadline, $hasPrint, $status, $notes
                ]);
                
                $newOrderId = $db->lastInsertId();
                
                // Auto-create label template if new
                if (!$labelTemplateId && $dieId) {
                    $db->prepare(
                        "INSERT INTO label_templates 
                         (client_id, material_category_id, name, die_id, core_diameter,
                          labels_per_row, labels_per_roll, last_price, last_price_unit)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    )->execute([
                        $clientId, $materialCategoryId, $labelName, $dieId, $coreDiameter,
                        $labelsPerRow, $labelsPerRoll, $price, $priceUnit
                    ]);
                    
                    // ПОПРАВКА: Обнови orders с новия template_id
                    $newTemplateId = $db->lastInsertId();
                    $db->prepare(
                        "UPDATE orders SET label_template_id = ? WHERE id = ?"
                    )->execute([$newTemplateId, $newOrderId]);
                } 
                // Update last_price for existing template
                elseif ($labelTemplateId && $price) {
                    $db->prepare(
                        "UPDATE label_templates 
                         SET last_price = ?, last_price_unit = ?
                         WHERE id = ?"
                    )->execute([$price, $priceUnit, $labelTemplateId]);
                }
            }
            
            // Upload file
            if ($uploadedFile) {
                $db->prepare(
                    "INSERT INTO order_files (order_id, filename, filepath, file_type)
                     VALUES (?, ?, ?, 'spec')"
                )->execute([$newOrderId, $_FILES['spec_file']['name'], $uploadedFile]);
            }
            
            // Резервации
            if (!empty($reservedRolls)) {
                // Delete old reservations
                $db->prepare("DELETE FROM reservations WHERE order_id = ?")->execute([$newOrderId]);
                
                foreach ($reservedRolls as $rollId => $meters) {
                    if ($meters > 0) {
                        // Insert reservation
                        $db->prepare(
                            "INSERT INTO reservations (order_id, roll_id, reserved_length, created_by)
                             VALUES (?, ?, ?, ?)"
                        )->execute([$newOrderId, $rollId, $meters, currentUser()['id']]);
                        
                        // Update roll reserved_length
                        $db->prepare(
                            "UPDATE rolls SET reserved_length = reserved_length + ? WHERE id = ?"
                        )->execute([$meters, $rollId]);
                    }
                }
            }
            
            // Auto-create work_order for new orders
            if (!$isEdit) {
                $db->prepare(
                    "INSERT INTO work_orders (order_id, production_batch_id, status, created_by)
                     VALUES (?, ?, 'new', ?)"
                )->execute([$newOrderId, $productionBatchId, currentUser()['id']]);
            }
            
            $db->commit();
            
            setFlash('success', $isEdit ? 'Поръчката е обновена!' : 'Поръчката е създадена!');
            redirect('orders.php');
            
        } catch (PDOException $e) {
            $db->rollBack();
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
    } else {
        foreach ($errors as $error) {
            setFlash('danger', $error);
        }
    }
}

// GET данни за формата
$clients = $db->query("SELECT * FROM clients ORDER BY name")->fetchAll();
$materialCategories = $db->query("SELECT * FROM material_categories ORDER BY name")->fetchAll();
$dies = $db->query("SELECT * FROM dies ORDER BY width, height")->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <h1>
        <a href="orders.php" class="text-decoration-none text-muted">
            <i class="bi bi-arrow-left me-2"></i>
        </a>
        <?= $pageTitle ?>
    </h1>
</div>

<?php renderFlash(); ?>

<?php if ($isViewOnly): ?>
<div class="alert alert-info">
    <i class="bi bi-info-circle me-2"></i>
    <strong>Режим на преглед:</strong> Това е приключена поръчка и не може да се редактира. Материалите са изразходвани и етикетите са произведени.
</div>
<?php endif; ?>

<?php $disabled = $isViewOnly ? 'disabled' : ''; ?>

<form method="POST" enctype="multipart/form-data" id="orderForm">
    <div class="row g-4">
        <!-- Лява колона -->
        <div class="col-lg-8">
            
            <!-- 1. Основна информация (Клиент и Материал) -->
            <div class="card mb-3">
                <div class="card-header bg-primary text-white">
                    <i class="bi bi-1-circle me-2"></i>Основна информация (Клиент и Материал)
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Клиент *</label>
                            <select name="client_id" id="clientSelect" class="form-select autocomplete" required <?= $disabled ?>>
                                <option value="">-- Избери клиент --</option>
                                <?php foreach ($clients as $client): ?>
                                <option value="<?= $client['id'] ?>" 
                                    <?= ($order && $order['client_id'] == $client['id']) ? 'selected' : '' ?>>
                                    <?= e($client['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Или <a href="#" data-bs-toggle="modal" data-bs-target="#modalAddClient">добави нов клиент</a></small>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Категория материал *</label>
                            <select name="material_category_id" id="categorySelect" class="form-select" required>
                                <option value="">-- Избери материал --</option>
                                <?php foreach ($materialCategories as $cat): ?>
                                <option value="<?= $cat['id'] ?>"
                                    <?= ($order && $order['material_category_id'] == $cat['id']) ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- 2. Артикул (Етикет) -->
            <div class="card mb-3">
                <div class="card-header bg-info text-white">
                    <i class="bi bi-2-circle me-2"></i>Артикул (Етикет)
                </div>
                <div class="card-body">
                    <div id="templateSection" style="display: none;">
                        <div class="alert alert-info mb-3">
                            <strong>Намерени предишни поръчки:</strong><br>
                            Избери етикет за автоматично попълване или създай нов
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Избери етикет от история</label>
                            <select id="templateSelect" class="form-select">
                                <option value="">-- Избери вече произвеждан --</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Име на етикет *</label>
                        <input type="hidden" name="label_template_id" id="labelTemplateId" value="">
                        <input type="text" name="label_name" id="labelName" class="form-control" 
                               placeholder="напр. Етикет Вино Шардоне"
                               value="<?= e($order['label_name'] ?? '') ?>" required>
                    </div>
                </div>
            </div>
            
            <!-- 3. Технически параметри -->
            <div class="card mb-3">
                <div class="card-header bg-dark text-white">
                    <i class="bi bi-3-circle me-2"></i>Технически параметри
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Размер / Щанца</label>
                            <select name="die_id" id="dieSelect" class="form-select autocomplete">
                                <option value="">-- Избери --</option>
                                <?php foreach ($dies as $die): ?>
                                <option value="<?= $die['id'] ?>" 
                                    data-shaft="<?= e($die['shaft_number']) ?>"
                                    data-rows="<?= $die['num_rows'] ?>"
                                    data-cols="<?= $die['num_cols'] ?>"
                                    <?= ($order && $order['die_id'] == $die['id']) ? 'selected' : '' ?>>
                                    <?= fNum($die['width'], 0) ?> × <?= fNum($die['height'], 0) ?> мм
                                    <?php if ($die['name']): ?>(<?= e($die['name']) ?>)<?php endif; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">ВАЛ</label>
                            <input type="text" id="shaftNumber" class="form-control" readonly
                                   placeholder="Автоматично от щанца">
                            <!-- Скрито поле за production_batch_id -->
                            <input type="hidden" name="production_batch_id" id="productionBatchId" value="">
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Шпула *</label>
                            <select name="core_diameter" id="coreDiameter" class="form-select" required>
                                <option value="">-- Избери --</option>
                                <option value="25" <?= ($order && $order['core_diameter'] == 25) ? 'selected' : '' ?>>25 мм</option>
                                <option value="40" <?= ($order && $order['core_diameter'] == 40) ? 'selected' : '' ?>>40 мм</option>
                                <option value="76" <?= ($order && $order['core_diameter'] == 76) ? 'selected' : '' ?>>76 мм</option>
                            </select>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Етикети на ред *</label>
                            <input type="number" name="labels_per_row" id="labelsPerRow" 
                                   class="form-control" min="1" value="<?= $order['labels_per_row'] ?? 1 ?>" required>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Етикети в ролка *</label>
                            <input type="number" name="labels_per_roll" id="labelsPerRoll" 
                                   class="form-control" min="1" value="<?= $order['labels_per_roll'] ?? '' ?>" required>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- 4. Количество и цена -->
            <div class="card mb-3">
                <div class="card-header bg-warning">
                    <i class="bi bi-4-circle me-2"></i>Количество и цена
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Общо ролки *</label>
                            <input type="number" name="total_rolls" id="totalRolls" 
                                   class="form-control" min="1" value="<?= $order['total_rolls'] ?? '' ?>" required>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Цена €</label>
                            <input type="number" name="price" id="price" class="form-control" 
                                   step="0.01" min="0" value="<?= $order['price'] ?? '' ?>">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Тип цена</label>
                            <select name="price_unit" id="priceUnit" class="form-select">
                                <option value="per_1000" <?= ($order && $order['price_unit'] == 'per_1000') ? 'selected' : '' ?>>За 1000 бр.</option>
                                <option value="per_roll" <?= ($order && $order['price_unit'] == 'per_roll') ? 'selected' : '' ?>>За ролка</option>
                                <option value="per_piece" <?= ($order && $order['price_unit'] == 'per_piece') ? 'selected' : '' ?>>За брой</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            
        </div>
        
        <!-- Дясна колона -->
        <div class="col-lg-4">
            
            <!-- 5. Резервиране на рулони -->
            <div class="card mb-3">
                <div class="card-header bg-secondary text-white">
                    <i class="bi bi-5-circle me-2"></i>Резервиране на рулони
                </div>
                <div class="card-body">
                    <div id="reservationSection">
                        <p class="text-muted small">Избери клиент и материал</p>
                    </div>
                </div>
            </div>
            
            <!-- 6. Инструкции и файлове -->
            <div class="card mb-3">
                <div class="card-header">
                    <i class="bi bi-6-circle me-2"></i>Инструкции и файлове
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" name="has_print" id="hasPrint" 
                                   class="form-check-input" value="1"
                                   <?= ($order && $order['has_print']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="hasPrint">
                                С печат
                            </label>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" name="is_pending" id="isPending" 
                                   class="form-check-input" value="1"
                                   <?= ($order && $order['status'] == 'pending') ? 'checked' : '' ?>>
                            <label class="form-check-label" for="isPending">
                                На изчакване
                            </label>
                        </div>
                        <small class="text-muted">Опиши причината в Забележки</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Срок за изработка</label>
                        <input type="date" name="deadline" class="form-control"
                               value="<?= $order['deadline'] ?? '' ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Прикачен файл (Проект/Схема)</label>
                        <input type="file" name="spec_file" class="form-control" 
                               accept=".pdf,.jpg,.jpeg,.png">
                        <small class="text-muted">PDF, JPG, PNG</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Забележки</label>
                        <textarea name="notes" class="form-control" rows="4"><?= e($order['notes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            
            <!-- Actions -->
            <div class="d-grid gap-2">
                <?php if (!$isViewOnly): ?>
                <button type="submit" class="btn btn-lg btn-navy">
                    <i class="bi bi-check2 me-2"></i><?= $isEdit ? 'Запази промените' : 'Създай поръчката' ?>
                </button>
                <?php endif; ?>
                
                <?php if ($isEdit && ($order['status'] === 'new' || $order['status'] === 'pending')): ?>
                <button type="button" class="btn btn-lg btn-danger" onclick="deleteOrder()">
                    <i class="bi bi-trash me-2"></i>Изтрий поръчката
                </button>
                <?php endif; ?>
                
                <a href="orders.php" class="btn btn-lg <?= $isViewOnly ? 'btn-primary' : 'btn-outline-secondary' ?>">
                    <?= $isViewOnly ? 'Назад към списъка' : 'Откажи' ?>
                </a>
            </div>
        </div>
    </div>
</form>

<!-- Modal: Add Client -->
<div class="modal fade" id="modalAddClient">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formAddClient">
                <div class="modal-header">
                    <h5 class="modal-title">Добави клиент</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Име на фирма *</label>
                        <input type="text" name="client_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">ДДС номер</label>
                        <input type="text" name="client_vat" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-primary">Запази</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Existing reservations for edit mode
const existingReservations = <?= json_encode($existingReservations) ?>;

<?php if ($isViewOnly): ?>
// View-only mode: Disable всички input, select, textarea, checkbox полета
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('orderForm');
    if (form) {
        // Disable всички input, select, textarea
        form.querySelectorAll('input, select, textarea').forEach(function(field) {
            field.disabled = true;
        });
        
        // Скрий линкове за добавяне на нов клиент и upload файлове
        form.querySelectorAll('a[data-bs-toggle="modal"], input[type="file"]').forEach(function(el) {
            el.style.display = 'none';
        });
    }
});
<?php endif; ?>



// Auto-fill from щанца
const dieSelect = document.getElementById('dieSelect');

function updateDieFields() {
    const selectedValue = dieSelect.value;
    if (!selectedValue) return;
    
    const option = Array.from(dieSelect.options).find(opt => opt.value === selectedValue);
    if (!option) return;
    
    const shaftValue = option.dataset.shaft || '';
    const colsValue = parseInt(option.dataset.cols) || 1;
    
    console.log('Updating fields with shaft:', shaftValue, 'cols:', colsValue);
    
    // Update полетата
    const shaftField = document.getElementById('shaftNumber');
    const batchField = document.getElementById('productionBatchId');
    const colsField = document.getElementById('labelsPerRow');
    
    if (shaftField) {
        shaftField.value = shaftValue;
        console.log('✅ shaftNumber set to:', shaftValue);
    }
    
    if (batchField) {
        batchField.value = shaftValue;
        console.log('✅ productionBatchId set to:', shaftValue);
    }
    
    // ✅ ВАЖНО: НЕ update-вай labelsPerRow ако има избран template
    const templateSelect = document.getElementById('templateSelect');
    const hasTemplate = templateSelect && templateSelect.value;
    
    if (colsField && !hasTemplate) {
        // Само ако НЯМА избран темплейт
        colsField.value = colsValue;
        console.log('✅ labelsPerRow set to:', colsValue, '(from die)');
    } else if (hasTemplate) {
        console.log('⏭️ Skipping labelsPerRow - template selected');
    }
    
    // Update autocomplete input визуално
    setTimeout(() => {
        if (dieSelect._autocomplete) {
            const wrapper = dieSelect.closest('.autocomplete-wrapper');
            if (wrapper) {
                const input = wrapper.querySelector('input[type="text"]');
                if (input) {
                    input.value = option.text;
                    console.log('✅ Updated dieSelect visual input');
                }
            }
        }
    }, 50);
}

// Слушай 'change' и 'input' events
dieSelect.addEventListener('change', updateDieFields);
dieSelect.addEventListener('input', updateDieFields);



// Load templates when client + category selected
let templatesCache = {};

function loadTemplates() {
    const clientId = document.getElementById('clientSelect').value;
    const categoryId = document.getElementById('categorySelect').value;
    
    if (!clientId || !categoryId) {
        document.getElementById('templateSection').style.display = 'none';
        return;
    }
    
    const cacheKey = `${clientId}-${categoryId}`;
    
    // Check cache
    if (templatesCache[cacheKey]) {
        displayTemplates(templatesCache[cacheKey]);
        return;
    }
    
    // Fetch from API
    fetch(`../../api/get_label_templates.php?client_id=${clientId}&category_id=${categoryId}`)
        .then(r => r.json())
        .then(data => {
            templatesCache[cacheKey] = data;
            displayTemplates(data);
        });
}

function displayTemplates(templates) {
    const select = document.getElementById('templateSelect');
    const section = document.getElementById('templateSection');
    
    select.innerHTML = '<option value="">-- Избери вече произвеждан --</option>';
    
    if (templates.length > 0) {
        templates.forEach(t => {
            const opt = document.createElement('option');
            opt.value = t.id;
            opt.textContent = `${t.name} (${t.last_price || '—'} €)`;
            opt.dataset.template = JSON.stringify(t);
            select.appendChild(opt);
        });
        section.style.display = 'block';
        
        // ✅ ИНИЦИАЛИЗИРАЙ AUTOCOMPLETE
        if (typeof AutocompleteSelect !== 'undefined') {
            // Изтрий стария autocomplete ако съществува
            if (select._autocomplete) {
                select._autocomplete.destroy();
            }
            // Създай нов autocomplete
            select._autocomplete = new AutocompleteSelect(select);
        }
    } else {
        section.style.display = 'none';
        
        // Изтрий autocomplete ако няма опции
        if (select._autocomplete) {
            select._autocomplete.destroy();
            delete select._autocomplete;
        }
    }
}

// Auto-fill from template
document.getElementById('templateSelect').addEventListener('change', function() {
    if (!this.value) return;
    
    const template = JSON.parse(this.options[this.selectedIndex].dataset.template);
    
    document.getElementById('labelTemplateId').value = template.id;
    document.getElementById('labelName').value = template.name;
    if (template.die_id) document.getElementById('dieSelect').value = template.die_id;
    document.getElementById('coreDiameter').value = template.core_diameter;
    document.getElementById('labelsPerRow').value = template.labels_per_row;
    document.getElementById('labelsPerRoll').value = template.labels_per_roll;
    if (template.last_price) document.getElementById('price').value = template.last_price;
    if (template.last_price_unit) document.getElementById('priceUnit').value = template.last_price_unit;
    
    // Trigger die change
    document.getElementById('dieSelect').dispatchEvent(new Event('change'));
});

document.getElementById('clientSelect').addEventListener('change', loadTemplates);
document.getElementById('categorySelect').addEventListener('change', loadTemplates);

// Add client via modal
document.getElementById('formAddClient').addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    
    fetch('../../api/add_client.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const opt = document.createElement('option');
            opt.value = data.client_id;
            opt.textContent = formData.get('client_name');
            opt.selected = true;
            document.getElementById('clientSelect').appendChild(opt);
            
            bootstrap.Modal.getInstance(document.getElementById('modalAddClient')).hide();
            this.reset();
        }
    });
});

// Load reservations
function loadReservations() {
    const clientId = document.getElementById('clientSelect').value;
    const categoryId = document.getElementById('categorySelect').value;
    
    if (!categoryId) {
        document.getElementById('reservationSection').innerHTML = '<p class="text-muted small">Избери материал</p>';
        return;
    }
    
    fetch(`../../api/get_available_rolls.php?category_id=${categoryId}`)
        .then(r => r.json())
        .then(rolls => {
            let html = '';
            if (rolls.length === 0) {
                html = '<p class="text-muted small">Няма налични рулони</p>';
            } else {
                // Филтър по ширина
                html += `
                    <div class="mb-3">
                        <label class="form-label small">Филтър по ширина (мм)</label>
                        <input type="number" id="widthFilter" class="form-control form-control-sm" 
                               placeholder="Например: 110" min="0" step="1"
                               onkeyup="filterRollsByWidth()">
                        <small class="text-muted">Остави празно за всички</small>
                    </div>
                `;
                
                html += '<div id="rollsList">';
                html += '<p class="small mb-2"><strong>Налични рулони:</strong></p>';
                rolls.forEach(roll => {
                    const rollWidth = parseInt(roll.width); // Convert to INT
                    const existingValue = existingReservations[roll.id] || '';
                    
                    html += `
                        <div class="mb-2 roll-item" data-width="${rollWidth}">
                            <label class="form-label small mb-0">${roll.code} - ${rollWidth}мм (${roll.free_meters}м)</label>
                            <input type="number" name="reserved_rolls[${roll.id}]" 
                                   class="form-control form-control-sm" 
                                   placeholder="Метри" min="0" max="${roll.free_meters}" step="0.01"
                                   value="${existingValue}">
                        </div>
                    `;
                });
                html += '</div>';
            }
            document.getElementById('reservationSection').innerHTML = html;
        });
}

// Филтриране на рулони по ширина - с INT сравнение
function filterRollsByWidth() {
    const filterValue = document.getElementById('widthFilter').value.trim();
    const rollItems = document.querySelectorAll('.roll-item');
    
    rollItems.forEach(item => {
        if (!filterValue) {
            // Покажи всички ако няма филтър
            item.style.display = 'block';
        } else {
            const rollWidth = parseInt(item.dataset.width);
            const filterWidth = parseInt(filterValue);
            
            if (rollWidth === filterWidth) {
                item.style.display = 'block';
            } else {
                item.style.display = 'none';
            }
        }
    });
}

document.getElementById('categorySelect').addEventListener('change', loadReservations);

// Auto-load reservations in edit mode
<?php if ($isEdit && $order['material_category_id']): ?>
setTimeout(() => {
    loadReservations();
}, 100);
<?php endif; ?>

// ========== AUTOCOMPLETE INITIALIZATION FIX ==========
// Wait for ALL scripts to load
window.addEventListener('load', function() {
    console.log('Window loaded, checking autocomplete...');
    
    // Wait a bit more for autocomplete.js
    setTimeout(function() {
        console.log('Attempting autocomplete init...');
        console.log('initAutocomplete exists?', typeof window.initAutocomplete);
        
        if (typeof window.initAutocomplete === 'function') {
            // Initialize client select
            const clientSelect = document.getElementById('clientSelect');
            if (clientSelect && clientSelect.classList.contains('autocomplete')) {
                console.log('Initializing client autocomplete...');
                window.initAutocomplete(clientSelect);
            }
            
            // Initialize die select
            const dieSelect = document.getElementById('dieSelect');
            if (dieSelect && dieSelect.classList.contains('autocomplete')) {
                console.log('Initializing die autocomplete...');
                window.initAutocomplete(dieSelect);
            }
        } else {
            console.error('ERROR: initAutocomplete function not found!');
            console.log('Available functions:', Object.keys(window).filter(k => k.includes('autocomplete')));
        }
    }, 500); // Wait 500ms for autocomplete.js to load
});

// ========== DELETE ORDER ==========
function deleteOrder() {
    if (!confirm('❌ ВНИМАНИЕ!\n\nСигурен ли си че искаш да ИЗТРИЕШ тази поръчка?\n\nТова действие е НЕОБРАТИМО!\n\nВсички резервации ще бъдат освободени.')) {
        return;
    }
    
    // Second confirmation
    if (!confirm('Последна проверка!\n\nНаистина ли искаш да изтриеш поръчката?\n\nКликни OK за да потвърдиш изтриването.')) {
        return;
    }
    
    const orderId = <?= $orderId ?>;
    
    fetch('../../api/delete_order.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({order_id: orderId})
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('✅ Поръчката е изтрита успешно!');
            window.location.href = 'orders.php';
        } else {
            alert('❌ Грешка при изтриване: ' + (data.error || 'Неизвестна грешка'));
        }
    })
    .catch(err => {
        alert('❌ Грешка при изтриване!');
        console.error(err);
    });
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
