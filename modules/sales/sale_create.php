<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$pageTitle = 'Нова продажба';
$db = getDB();

// ========== POST ACTION ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientId = (int)post('client_id');
    $itemsJson = post('items');
    $notes = post('notes');
    
    $errors = validateRequired(['client_id' => 'Клиент', 'items' => 'Позиции'], $_POST);
    
    if (empty($errors)) {
        $items = json_decode($itemsJson, true);
        
        if (empty($items)) {
            $errors[] = 'Моля добавете поне една позиция!';
        }
    }
    
    if (empty($errors)) {
        $db->beginTransaction();
        
        try {
            // Get next sale number (simple incrementing)
            $lastSale = $db->query("SELECT MAX(CAST(SUBSTRING(sale_number, 2) AS UNSIGNED)) AS last_num FROM sales WHERE sale_number LIKE '#%'")->fetch();
            $nextNum = ($lastSale && $lastSale['last_num']) ? $lastSale['last_num'] + 1 : 1;
            $saleNumber = '#' . $nextNum;
            
            $totalCost = 0;
            $totalPrice = 0;
            
            // Create sale
            $stmt = $db->prepare(
                "INSERT INTO sales 
                 (sale_number, client_id, total_cost, total_price, total_profit, profit_percent, 
                  status, notes, created_by, created_at)
                 VALUES (?, ?, 0, 0, 0, 0, 'confirmed', ?, ?, NOW())"
            );
            $stmt->execute([$saleNumber, $clientId, $notes, currentUser()['id']]);
            $saleId = $db->lastInsertId();
            
            // Process each item
            $position = 1;
            foreach ($items as $item) {
                $itemType = $item['type'];
                $description = $item['description'];
                $quantity = (float)$item['quantity'];
                $unit = $item['unit'];
                $costPrice = (float)$item['cost_price'];
                $salePrice = (float)$item['sale_price'];
                
                $subtotalCost = $quantity * $costPrice;
                $subtotalPrice = $quantity * $salePrice;
                $subtotalProfit = $subtotalPrice - $subtotalCost;
                
                $totalCost += $subtotalCost;
                $totalPrice += $subtotalPrice;
                
                // Create sale_item
                $stmt = $db->prepare(
                    "INSERT INTO sale_items 
                     (sale_id, position, item_type, description, quantity, unit,
                      cost_price, sale_price, subtotal_cost, subtotal_price, subtotal_profit,
                      has_print, ribbon_id, ribbon_meters, ribbon_cost, roll_meters)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $saleId, $position, $itemType, $description, $quantity, $unit,
                    $costPrice, $salePrice, $subtotalCost, $subtotalPrice, $subtotalProfit,
                    $item['has_print'] ? 1 : 0,
                    $item['ribbon_id'] ?: null,
                    $item['ribbon_meters'] ?: null,
                    $item['ribbon_cost'] ?: null,
                    $item['roll_meters'] ?: null
                ]);
                $saleItemId = $db->lastInsertId();
                
                // Type-specific processing
                if ($itemType === 'labels') {
                    // Save batches
                    if (!empty($item['batches'])) {
                        foreach ($item['batches'] as $batch) {
                            $labelId = (int)$batch['id'];
                            $batchQty = (int)$batch['quantity'];
                            $batchCost = (float)$batch['cost_per_1000'];
                            $batchSubtotal = ($batchQty / 1000) * $batchCost;
                            
                            $db->prepare(
                                "INSERT INTO sale_item_batches 
                                 (sale_item_id, label_id, quantity, cost_per_1000, subtotal_cost)
                                 VALUES (?, ?, ?, ?, ?)"
                            )->execute([$saleItemId, $labelId, $batchQty, $batchCost, $batchSubtotal]);
                            
                            $db->prepare("UPDATE labels SET quantity = quantity - ? WHERE id = ?")
                              ->execute([$batchQty, $labelId]);
                            
                            $db->prepare("UPDATE labels SET status = 'sold' WHERE id = ? AND quantity = 0")
                              ->execute([$labelId]);
                        }
                    }
                    
                    // Save template reference
                    if (!empty($item['template_id'])) {
                        $db->prepare(
                            "INSERT INTO sale_item_details (sale_item_id, template_id) VALUES (?, ?)"
                        )->execute([$saleItemId, $item['template_id']]);
                    }
                    
                    // Update ribbon stock if used for printing
                    if ($item['has_print'] && $item['ribbon_id'] && $item['ribbon_meters']) {
                        $ribbonMeters = (float)$item['ribbon_meters'];
                        
                        // Update remaining_length
                        $db->prepare("UPDATE ribbons SET remaining_length = remaining_length - ? WHERE id = ?")
                          ->execute([$ribbonMeters, $item['ribbon_id']]);
                        
                        // Провери дали остава цяла лента
                        // Ако не, quantity = 0 (не е подходяща за продажба)
                        $ribbon = $db->prepare("SELECT length_per_piece, remaining_length FROM ribbons WHERE id = ?");
                        $ribbon->execute([$item['ribbon_id']]);
                        $ribbonData = $ribbon->fetch();
                        
                        if ($ribbonData && $ribbonData['length_per_piece'] > 0) {
                            $lengthPerPiece = (float)$ribbonData['length_per_piece'];
                            $newRemaining = (float)$ribbonData['remaining_length'] - $ribbonMeters;
                            
                            // Изчисли колко ЦЕЛИ ленти остават
                            $wholeRibbons = floor($newRemaining / $lengthPerPiece);
                            
                            $db->prepare("UPDATE ribbons SET quantity = ? WHERE id = ?")
                              ->execute([$wholeRibbons, $item['ribbon_id']]);
                        }
                    }
                    
                } elseif ($itemType === 'ribbon') {
                    // Update ribbon stock - продажба на ЦЕЛИ ленти!
                    if (!empty($item['ribbon_id']) && !empty($item['quantity'])) {
                        $qtyPieces = (int)$item['quantity']; // Брой ленти
                        
                        // Вземи length_per_piece
                        $ribbon = $db->prepare("SELECT length_per_piece FROM ribbons WHERE id = ?");
                        $ribbon->execute([$item['ribbon_id']]);
                        $ribbonData = $ribbon->fetch();
                        
                        if ($ribbonData) {
                            $lengthPerPiece = (float)$ribbonData['length_per_piece'];
                            $totalMeters = $qtyPieces * $lengthPerPiece;
                            
                            // Update quantity И remaining_length
                            $db->prepare("UPDATE ribbons SET quantity = quantity - ?, remaining_length = remaining_length - ? WHERE id = ?")
                              ->execute([$qtyPieces, $totalMeters, $item['ribbon_id']]);
                        }
                        
                        $db->prepare(
                            "INSERT INTO sale_item_details (sale_item_id, ribbon_id) VALUES (?, ?)"
                        )->execute([$saleItemId, $item['ribbon_id']]);
                    }
                    
                } elseif ($itemType === 'product') {
                    // Update product stock
                    if (!empty($item['product_id'])) {
                        $db->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?")
                          ->execute([$quantity, $item['product_id']]);
                        
                        $db->prepare(
                            "INSERT INTO sale_item_details (sale_item_id, product_id) VALUES (?, ?)"
                        )->execute([$saleItemId, $item['product_id']]);
                    }
                    
                } elseif ($itemType === 'roll') {
                    // Update roll stock - използваме директно метрите от JavaScript
                    if (!empty($item['roll_id']) && !empty($item['roll_meters'])) {
                        $meters = (float)$item['roll_meters'];
                        $db->prepare("UPDATE rolls SET remaining_length = remaining_length - ? WHERE id = ?")
                          ->execute([$meters, $item['roll_id']]);
                        
                        $db->prepare(
                            "INSERT INTO sale_item_details (sale_item_id, roll_id) VALUES (?, ?)"
                        )->execute([$saleItemId, $item['roll_id']]);
                    }
                }
                
                $position++;
            }
            
            // Update sale totals
            $totalProfit = $totalPrice - $totalCost;
            $profitPercent = $totalCost > 0 ? ($totalProfit / $totalCost) * 100 : 0;
            
            $stmt = $db->prepare(
                "UPDATE sales 
                 SET total_cost = ?, total_price = ?, total_profit = ?, profit_percent = ?
                 WHERE id = ?"
            );
            $stmt->execute([$totalCost, $totalPrice, $totalProfit, $profitPercent, $saleId]);
            
            $db->commit();
            
            setFlash('success', "Продажбата $saleNumber е създадена! Печалба: €" . number_format($totalProfit, 2) . " (" . number_format($profitPercent, 1) . "%)");
            redirect('sale_detail.php?id=' . $saleId);
            
        } catch (Exception $e) {
            $db->rollBack();
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
    } else {
        foreach ($errors as $error) {
            setFlash('danger', $error);
        }
    }
}

// ========== GET DATA ==========

$clients = $db->query("SELECT * FROM clients ORDER BY name")->fetchAll();
$templates = $db->query("SELECT * FROM label_templates ORDER BY name")->fetchAll();

$ribbons = $db->query(
    "SELECT r.*, rt.name AS type_name, rc.name AS category_name
     FROM ribbons r
     LEFT JOIN ribbon_types rt ON rt.id = r.ribbon_type_id
     LEFT JOIN ribbon_categories rc ON rc.id = rt.category_id
     WHERE r.remaining_length > 0
     ORDER BY rc.name, r.width"
)->fetchAll();

$products = $db->query(
    "SELECT p.*, 
            COALESCE(p.stock_quantity, 0) AS stock_quantity,
            COALESCE(p.cost_price, 0) AS cost_price,
            pc.name AS category_name
     FROM products p
     LEFT JOIN material_categories pc ON pc.id = p.category_id
     ORDER BY pc.name, p.name"
)->fetchAll();

$rolls = $db->query(
    "SELECT ro.*, rm.name AS material_name, mc.name AS category_name
     FROM rolls ro
     JOIN raw_materials rm ON rm.id = ro.material_id
     JOIN material_categories mc ON mc.id = rm.category_id
     WHERE ro.remaining_length > 0
     ORDER BY mc.name, rm.name"
)->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-plus-circle"></i> <?= $pageTitle ?></h1>
        <p class="text-muted">Създаване на продажба с множество позиции</p>
    </div>
    <a href="sales.php" class="btn btn-secondary">
        <i class="bi bi-arrow-left"></i> Назад
    </a>
</div>

<form method="POST" id="saleForm">
    <div class="row">
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-person"></i> Клиент</h5>
                </div>
                <div class="card-body">
                    <select name="client_id" id="clientSelect" class="form-select" required>
                        <option value="">-- Избери клиент --</option>
                        <?php foreach ($clients as $client): ?>
                        <option value="<?= $client['id'] ?>">
                            <?= e($client['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <!-- Items Container -->
            <div id="itemsContainer"></div>
            
            <div class="card mb-3">
                <div class="card-body text-center">
                    <button type="button" class="btn btn-outline-primary" onclick="addItem()">
                        <i class="bi bi-plus-circle"></i> Добави позиция
                    </button>
                </div>
            </div>
            
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-chat-left-text"></i> Бележки</h5>
                </div>
                <div class="card-body">
                    <textarea name="notes" class="form-control" rows="2"></textarea>
                </div>
            </div>
        </div>
        
        <div class="col-lg-4">
            <div class="card position-sticky" style="top: 20px;">
                <div class="card-header bg-navy text-white">
                    <h5 class="mb-0"><i class="bi bi-calculator"></i> Обобщение</h5>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span>Позиции:</span>
                        <strong id="summaryItems">0</strong>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Себестойност:</span>
                        <strong id="summaryCost">€0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span>Продажна цена:</span>
                        <strong class="text-success" id="summaryPrice">€0.00</strong>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between">
                        <h5 class="mb-0">Печалба:</h5>
                        <div class="text-end">
                            <h4 class="mb-0 text-warning" id="summaryProfit">€0.00</h4>
                            <small class="text-muted" id="summaryPercent">0.0%</small>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-navy w-100" id="submitBtn" disabled>
                        <i class="bi bi-check-circle"></i> Създай продажба
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <input type="hidden" name="items" id="itemsInput">
</form>

<script>
let itemCounter = 0;
let items = [];

const templates = <?= json_encode($templates) ?>;
const ribbons = <?= json_encode($ribbons) ?>;
const products = <?= json_encode($products) ?>;
const rolls = <?= json_encode($rolls) ?>;

function addItem() {
    itemCounter++;
    const itemId = 'item-' + itemCounter;
    
    const html = `
        <div class="card mb-3" id="${itemId}" data-item-id="${itemCounter}">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">Позиция ${itemCounter}</h6>
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeItem('${itemId}')">
                    <i class="bi bi-trash"></i> Премахни
                </button>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Тип *</label>
                    <select class="form-select item-type" data-item="${itemCounter}" required>
                        <option value="">-- Избери тип --</option>
                        <option value="labels">🏷️ Етикети (с партиди)</option>
                        <option value="ribbon">📏 Лента (цяла лента)</option>
                        <option value="product">🖨️ Принтер/Част</option>
                        <option value="roll">📦 Рулон материал (кв.м)</option>
                        <option value="service">🛠️ Услуга</option>
                    </select>
                </div>
                <div class="item-details" data-item="${itemCounter}"></div>
            </div>
        </div>
    `;
    
    document.getElementById('itemsContainer').insertAdjacentHTML('beforeend', html);
    
    document.querySelector(`[data-item="${itemCounter}"].item-type`).addEventListener('change', function() {
        showItemDetails(itemCounter, this.value);
    });
}

function removeItem(itemId) {
    document.getElementById(itemId).remove();
    updateItems();
}

// Initialize autocomplete for dynamically created selects
function initAutocompleteForItem(itemNum) {
    if (typeof AutocompleteSelect === 'undefined') return;
    
    // Find all autocomplete selects in this item
    const selects = document.querySelectorAll(`.autocomplete[data-item="${itemNum}"]`);
    
    selects.forEach(select => {
        // Destroy old autocomplete if exists
        if (select._autocomplete) {
            select._autocomplete.destroy();
        }
        
        // Create new autocomplete
        select._autocomplete = new AutocompleteSelect(select);
    });
}

function showItemDetails(itemNum, type) {
    const container = document.querySelector(`.item-details[data-item="${itemNum}"]`);
    
    if (type === 'labels') {
        showLabelsForm(itemNum, container);
    } else if (type === 'ribbon') {
        showRibbonForm(itemNum, container);
    } else if (type === 'product') {
        showProductForm(itemNum, container);
    } else if (type === 'roll') {
        showRollForm(itemNum, container);
    } else if (type === 'service') {
        showServiceForm(itemNum, container);
    }
}

// ========== LABELS FORM ==========
function showLabelsForm(itemNum, container) {
    container.innerHTML = `
        <div class="mb-3">
            <label class="form-label">Етикет *</label>
            <select class="form-select autocomplete item-template" data-item="${itemNum}" required>
                <option value="">-- Избери етикет --</option>
                ${templates.map(t => `<option value="${t.id}" 
                    data-width="${t.width||0}" 
                    data-height="${t.height||0}" 
                    data-gap="${t.gap||0}" 
                    data-labels-per-row="${t.labels_per_row||1}">${t.name}</option>`).join('')}
            </select>
        </div>
        <div class="mb-3">
            <label class="form-label">Количество (бр.) *</label>
            <input type="number" class="form-control item-quantity" data-item="${itemNum}" 
                   required min="1" placeholder="100000">
        </div>
        <div class="mb-3">
            <div class="form-check form-switch">
                <input class="form-check-input item-hasprint" type="checkbox" 
                       data-item="${itemNum}" id="print${itemNum}">
                <label class="form-check-label" for="print${itemNum}">
                    Transfer печат
                </label>
            </div>
        </div>
        <div class="ribbon-section" data-item="${itemNum}" style="display:none;">
            <div class="mb-3">
                <label class="form-label">Лента *</label>
                <select class="form-select autocomplete item-ribbon" data-item="${itemNum}">
                    <option value="">-- Избери лента --</option>
                    ${ribbons.map(r => `<option value="${r.id}" 
                        data-width="${r.width}" 
                        data-price="${r.price_per_sqm}">${r.code} - ${r.category_name} ${r.type_name} ${r.width}mm</option>`).join('')}
                </select>
            </div>
        </div>
        <div class="batches-section" data-item="${itemNum}" style="display:none;">
            <h6>Избери партиди:</h6>
            <div class="batches-table" data-item="${itemNum}"></div>
            <div class="mt-2">
                <small class="text-muted">Избрано: <span class="selected-qty" data-item="${itemNum}">0</span> / <span class="needed-qty" data-item="${itemNum}">0</span></small>
            </div>
        </div>
        <hr>
        <div class="cost-display" data-item="${itemNum}"></div>
        <div class="mb-3">
            <label class="form-label">Продажна цена (€/1000) *</label>
            <input type="number" class="form-control item-saleprice" data-item="${itemNum}" 
                   required step="0.01" min="0" placeholder="2.80">
        </div>
        <div class="profit-display" data-item="${itemNum}"></div>
    `;
    
    document.querySelector(`.item-template[data-item="${itemNum}"]`).addEventListener('change', () => loadBatches(itemNum));
    document.querySelector(`.item-quantity[data-item="${itemNum}"]`).addEventListener('input', () => loadBatches(itemNum));
    document.querySelector(`.item-hasprint[data-item="${itemNum}"]`).addEventListener('change', function() {
        document.querySelector(`.ribbon-section[data-item="${itemNum}"]`).style.display = this.checked ? 'block' : 'none';
        calculateItemCost(itemNum);
    });
    document.querySelector(`.item-ribbon[data-item="${itemNum}"]`).addEventListener('change', () => calculateItemCost(itemNum));
    document.querySelector(`.item-saleprice[data-item="${itemNum}"]`).addEventListener('input', () => calculateItemProfit(itemNum));
    
    // Initialize autocomplete
    initAutocompleteForItem(itemNum);
}

// ========== RIBBON FORM - ПОПРАВЕНА! ==========
function showRibbonForm(itemNum, container) {
    container.innerHTML = `
        <div class="mb-3">
            <label class="form-label">Лента *</label>
            <select class="form-select item-ribbon-select" data-item="${itemNum}" required>
                <option value="">-- Избери лента --</option>
                ${ribbons.map(r => {
                    const lengthPerPiece = parseFloat(r.length_per_piece) || 0;
                    const costPerPiece = (parseFloat(r.width) * lengthPerPiece * parseFloat(r.price_per_sqm)) / 1000;
                    return `<option value="${r.id}" 
                        data-code="${r.code}"
                        data-width="${r.width}" 
                        data-length="${lengthPerPiece}"
                        data-price="${r.price_per_sqm}"
                        data-cost-per-piece="${costPerPiece.toFixed(2)}">
                        ${r.code} - ${r.category_name} ${r.type_name}, ${r.width}mm × ${lengthPerPiece}м (€${costPerPiece.toFixed(2)}/бр.)
                    </option>`;
                }).join('')}
            </select>
            <small class="text-muted ribbon-details" data-item="${itemNum}"></small>
        </div>
        <div class="mb-3">
            <label class="form-label">Количество (БР.) *</label>
            <input type="number" class="form-control item-quantity" data-item="${itemNum}" 
                   required min="1" placeholder="10">
            <small class="text-muted">Продаваме цели ленти</small>
        </div>
        <hr>
        <div class="cost-display" data-item="${itemNum}"></div>
        <div class="mb-3">
            <label class="form-label">Продажна цена (€/БР.) *</label>
            <input type="number" class="form-control item-saleprice" data-item="${itemNum}" 
                   required step="0.01" min="0" placeholder="1.50">
        </div>
        <div class="profit-display" data-item="${itemNum}"></div>
    `;
    
    const ribbonSelect = document.querySelector(`.item-ribbon-select[data-item="${itemNum}"]`);
    const qtyInput = document.querySelector(`.item-quantity[data-item="${itemNum}"]`);
    const priceInput = document.querySelector(`.item-saleprice[data-item="${itemNum}"]`);
    
    ribbonSelect.addEventListener('change', function() {
        const opt = this.options[this.selectedIndex];
        if (opt.value) {
            const details = `Ширина: ${opt.dataset.width}мм, Дължина: ${parseFloat(opt.dataset.length).toFixed(0)}м, Цена кв.м: €${parseFloat(opt.dataset.price).toFixed(3)}`;
            document.querySelector(`.ribbon-details[data-item="${itemNum}"]`).textContent = details;
        }
        calculateRibbonCost(itemNum);
    });
    
    qtyInput.addEventListener('input', () => calculateRibbonCost(itemNum));
    priceInput.addEventListener('input', () => calculateRibbonCost(itemNum));
}

// ========== PRODUCT FORM ==========
function showProductForm(itemNum, container) {
    container.innerHTML = `
        <div class="mb-3">
            <label class="form-label">Продукт *</label>
            <select class="form-select item-product-select" data-item="${itemNum}" required>
                <option value="">-- Избери продукт --</option>
                ${products.map(p => {
                    const code = p.code || '';
                    const name = p.name || 'Без име';
                    const cost = parseFloat(p.cost_price) || 0;
                    const stock = parseInt(p.stock_quantity) || 0;
                    return `<option value="${p.id}" 
                        data-name="${name}"
                        data-code="${code}"
                        data-cost="${cost}"
                        data-available="${stock}">
                        ${code ? code + ' - ' : ''}${name} (${stock} налични)
                    </option>`;
                }).join('')}
            </select>
        </div>
        <div class="mb-3">
            <label class="form-label">Количество (бр.) *</label>
            <input type="number" class="form-control item-quantity" data-item="${itemNum}" 
                   required min="1" placeholder="1">
            <small class="text-muted">Налични: <span class="available-qty" data-item="${itemNum}">-</span> бр.</small>
        </div>
        <hr>
        <div class="cost-display" data-item="${itemNum}"></div>
        <div class="mb-3">
            <label class="form-label">Продажна цена (€/бр.) *</label>
            <input type="number" class="form-control item-saleprice" data-item="${itemNum}" 
                   required step="0.01" min="0" placeholder="450.00">
        </div>
        <div class="profit-display" data-item="${itemNum}"></div>
    `;
    
    const productSelect = document.querySelector(`.item-product-select[data-item="${itemNum}"]`);
    const qtyInput = document.querySelector(`.item-quantity[data-item="${itemNum}"]`);
    const priceInput = document.querySelector(`.item-saleprice[data-item="${itemNum}"]`);
    
    productSelect.addEventListener('change', function() {
        const opt = this.options[this.selectedIndex];
        if (opt.value) {
            document.querySelector(`.available-qty[data-item="${itemNum}"]`).textContent = opt.dataset.available || '0';
        }
        calculateProductCost(itemNum);
    });
    
    qtyInput.addEventListener('input', () => calculateProductCost(itemNum));
    priceInput.addEventListener('input', () => calculateProductCost(itemNum));
}

// ========== ROLL FORM - ПОПРАВЕНА! ==========
function showRollForm(itemNum, container) {
    container.innerHTML = `
        <div class="mb-3">
            <label class="form-label">Рулон *</label>
            <select class="form-select autocomplete item-roll-select" data-item="${itemNum}" required>
                <option value="">-- Избери рулон --</option>
                ${rolls.map(ro => {
                    const totalSqm = (parseFloat(ro.width) * parseFloat(ro.remaining_length)) / 1000;
                    return `<option value="${ro.id}" 
                        data-code="${ro.code}"
                        data-material="${ro.material_name}"
                        data-width="${ro.width}"
                        data-length="${ro.remaining_length}"
                        data-price="${ro.price_per_sqm}"
                        data-total-sqm="${totalSqm.toFixed(2)}">
                        ${ro.code} - ${ro.material_name}, ${ro.width}mm × ${parseFloat(ro.remaining_length).toFixed(0)}м (${totalSqm.toFixed(1)} кв.м налични)
                    </option>`;
                }).join('')}
            </select>
            <small class="text-muted roll-details" data-item="${itemNum}"></small>
        </div>
        <div class="mb-3">
            <label class="form-label">Метри *</label>
            <input type="number" class="form-control item-quantity" data-item="${itemNum}" 
                   required step="0.01" min="0" placeholder="1500">
            <small class="text-muted">Налични: <span class="available-meters" data-item="${itemNum}">-</span>м → <span class="calculated-sqm" data-item="${itemNum}">-</span> кв.м</small>
        </div>
        <hr>
        <div class="cost-display" data-item="${itemNum}"></div>
        <div class="mb-3">
            <label class="form-label">Продажна цена (€/КВ.М) *</label>
            <input type="number" class="form-control item-saleprice" data-item="${itemNum}" 
                   required step="0.001" min="0" placeholder="0.42">
        </div>
        <div class="profit-display" data-item="${itemNum}"></div>
    `;
    
    const rollSelect = document.querySelector(`.item-roll-select[data-item="${itemNum}"]`);
    const qtyInput = document.querySelector(`.item-quantity[data-item="${itemNum}"]`);
    const priceInput = document.querySelector(`.item-saleprice[data-item="${itemNum}"]`);
    
    rollSelect.addEventListener('change', function() {
        const opt = this.options[this.selectedIndex];
        if (opt.value) {
            document.querySelector(`.available-meters[data-item="${itemNum}"]`).textContent = parseFloat(opt.dataset.length).toFixed(0);
            const details = `Ширина: ${opt.dataset.width}мм, Дължина: ${parseFloat(opt.dataset.length).toFixed(0)}м, Цена кв.м: €${parseFloat(opt.dataset.price).toFixed(3)}`;
            document.querySelector(`.roll-details[data-item="${itemNum}"]`).textContent = details;
        }
        calculateRollCost(itemNum);
    });
    
    qtyInput.addEventListener('input', () => calculateRollCost(itemNum));
    priceInput.addEventListener('input', () => calculateRollCost(itemNum));
    
    // Initialize autocomplete
    initAutocompleteForItem(itemNum);
}

// ========== CALCULATION FUNCTIONS ==========

// Ribbon cost - ПОПРАВЕНА ФОРМУЛА!
function calculateRibbonCost(itemNum) {
    const select = document.querySelector(`.item-ribbon-select[data-item="${itemNum}"]`);
    const opt = select?.options[select.selectedIndex];
    const qty = parseFloat(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
    const salePrice = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
    
    if (!opt || !opt.value || qty === 0) return;
    
    const costPerPiece = parseFloat(opt.dataset.costPerPiece);
    const totalCost = qty * costPerPiece;
    const totalPrice = qty * salePrice;
    const profit = totalPrice - totalCost;
    const profitPercent = totalCost > 0 ? (profit / totalCost) * 100 : 0;
    
    let html = '<div class="alert alert-info">';
    html += `<strong>Себестойност:</strong> €${costPerPiece.toFixed(2)}/бр.<br>`;
    html += `Общо: €${totalCost.toFixed(2)}`;
    html += '</div>';
    document.querySelector(`.cost-display[data-item="${itemNum}"]`).innerHTML = html;
    
    if (salePrice > 0) {
        html = '<div class="alert alert-warning">';
        html += `<strong>Печалба: €${profit.toFixed(2)} (${profitPercent.toFixed(1)}%)</strong>`;
        html += '</div>';
        document.querySelector(`.profit-display[data-item="${itemNum}"]`).innerHTML = html;
    }
    
    window[`item${itemNum}_cost`] = costPerPiece;
    updateItems();
}

// Product cost
function calculateProductCost(itemNum) {
    const select = document.querySelector(`.item-product-select[data-item="${itemNum}"]`);
    const opt = select?.options[select.selectedIndex];
    const qty = parseFloat(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
    const salePrice = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
    
    if (!opt || !opt.value || qty === 0) return;
    
    const costPrice = parseFloat(opt.dataset.cost);
    const totalCost = qty * costPrice;
    const totalPrice = qty * salePrice;
    const profit = totalPrice - totalCost;
    const profitPercent = totalCost > 0 ? (profit / totalCost) * 100 : 0;
    
    let html = '<div class="alert alert-info">';
    html += `<strong>Себестойност:</strong> €${costPrice.toFixed(2)}/бр.<br>`;
    html += `Общо: €${totalCost.toFixed(2)}`;
    html += '</div>';
    document.querySelector(`.cost-display[data-item="${itemNum}"]`).innerHTML = html;
    
    if (salePrice > 0) {
        html = '<div class="alert alert-warning">';
        html += `<strong>Печалба: €${profit.toFixed(2)} (${profitPercent.toFixed(1)}%)</strong>`;
        html += '</div>';
        document.querySelector(`.profit-display[data-item="${itemNum}"]`).innerHTML = html;
    }
    
    window[`item${itemNum}_cost`] = costPrice;
    updateItems();
}

// Roll cost - ПОПРАВЕНА ФОРМУЛА!
function calculateRollCost(itemNum) {
    const select = document.querySelector(`.item-roll-select[data-item="${itemNum}"]`);
    const opt = select?.options[select.selectedIndex];
    const qtyMeters = parseFloat(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
    const salePriceSqm = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
    
    if (!opt || !opt.value || qtyMeters === 0) return;
    
    const width = parseFloat(opt.dataset.width);
    const pricePerSqm = parseFloat(opt.dataset.price);
    
    // Изчисли кв.м от метри
    const qtySqm = (qtyMeters * width) / 1000;
    
    const totalCost = qtySqm * pricePerSqm;
    const totalPrice = qtySqm * salePriceSqm;
    const profit = totalPrice - totalCost;
    const profitPercent = totalCost > 0 ? (profit / totalCost) * 100 : 0;
    
    // Покажи изчислените кв.м
    const calculatedSqmEl = document.querySelector(`.calculated-sqm[data-item="${itemNum}"]`);
    if (calculatedSqmEl) {
        calculatedSqmEl.textContent = qtySqm.toFixed(2);
    }
    
    let html = '<div class="alert alert-info">';
    html += `<strong>Изчислени кв.м:</strong> ${qtySqm.toFixed(2)} кв.м<br>`;
    html += `<strong>Себестойност:</strong> €${pricePerSqm.toFixed(3)}/кв.м<br>`;
    html += `Общо: €${totalCost.toFixed(2)}`;
    html += '</div>';
    document.querySelector(`.cost-display[data-item="${itemNum}"]`).innerHTML = html;
    
    if (salePriceSqm > 0) {
        html = '<div class="alert alert-warning">';
        html += `<strong>Печалба: €${profit.toFixed(2)} (${profitPercent.toFixed(1)}%)</strong>`;
        html += '</div>';
        document.querySelector(`.profit-display[data-item="${itemNum}"]`).innerHTML = html;
    }
    
    window[`item${itemNum}_cost`] = pricePerSqm;
    window[`item${itemNum}_sqm`] = qtySqm; // Запази кв.м за по-късно
    updateItems();
}

// ========== SERVICE FORM ==========
function showServiceForm(itemNum, container) {
    container.innerHTML = `
        <div class="mb-3">
            <label class="form-label">Услуга *</label>
            <select class="form-select item-service-select" data-item="${itemNum}" required>
                <option value="">-- Избери услуга --</option>
                <option value="Профилактика">Профилактика</option>
                <option value="Преинсталация">Преинсталация</option>
                <option value="Консултация">Консултация</option>
                <option value="Изготвяне на шаблон">Изготвяне на шаблон</option>
                <option value="other">Друго (въведи ръчно)</option>
            </select>
        </div>
        <div class="mb-3 service-other-section" data-item="${itemNum}" style="display:none;">
            <label class="form-label">Опиши услугата *</label>
            <input type="text" class="form-control item-service-custom" data-item="${itemNum}" 
                   placeholder="Въведи име на услугата">
        </div>
        <div class="mb-3">
            <label class="form-label">Количество (бр.) *</label>
            <input type="number" class="form-control item-quantity" data-item="${itemNum}" 
                   required min="1" value="1" placeholder="1">
        </div>
        <hr>
        <div class="alert alert-info">
            <strong>Себестойност:</strong> €0.00 (услуга)
        </div>
        <div class="mb-3">
            <label class="form-label">Продажна цена (€/бр.) *</label>
            <input type="number" class="form-control item-saleprice" data-item="${itemNum}" 
                   required step="0.01" min="0" placeholder="25.00">
        </div>
        <div class="profit-display" data-item="${itemNum}"></div>
    `;
    
    const serviceSelect = document.querySelector(`.item-service-select[data-item="${itemNum}"]`);
    const customSection = document.querySelector(`.service-other-section[data-item="${itemNum}"]`);
    const customInput = document.querySelector(`.item-service-custom[data-item="${itemNum}"]`);
    const qtyInput = document.querySelector(`.item-quantity[data-item="${itemNum}"]`);
    const priceInput = document.querySelector(`.item-saleprice[data-item="${itemNum}"]`);
    
    // Show/hide custom input
    serviceSelect.addEventListener('change', function() {
        if (this.value === 'other') {
            customSection.style.display = 'block';
            customInput.required = true;
        } else {
            customSection.style.display = 'none';
            customInput.required = false;
            customInput.value = '';
        }
    });
    
    qtyInput.addEventListener('input', () => calculateServiceProfit(itemNum));
    priceInput.addEventListener('input', () => calculateServiceProfit(itemNum));
    
    // Set cost to 0
    window[`item${itemNum}_cost`] = 0;
}

function calculateServiceProfit(itemNum) {
    const qty = parseFloat(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
    const salePrice = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
    
    if (qty === 0 || salePrice === 0) return;
    
    const totalPrice = qty * salePrice;
    const profit = totalPrice; // Себестойност е 0
    
    let html = '<div class="alert alert-success">';
    html += `<strong>Печалба: €${profit.toFixed(2)} (100%)</strong>`;
    html += '</div>';
    document.querySelector(`.profit-display[data-item="${itemNum}"]`).innerHTML = html;
    
    window[`item${itemNum}_cost`] = 0;
    updateItems();
}

// Labels functions
function loadBatches(itemNum) {
    const templateId = document.querySelector(`.item-template[data-item="${itemNum}"]`)?.value;
    const quantity = parseInt(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
    
    if (!templateId || quantity <= 0) return;
    
    document.querySelector(`.needed-qty[data-item="${itemNum}"]`).textContent = quantity.toLocaleString();
    
    fetch(`../../api/get_available_labels.php?template_id=${templateId}`)
        .then(r => r.json())
        .then(batches => {
            renderBatches(itemNum, batches);
            document.querySelector(`.batches-section[data-item="${itemNum}"]`).style.display = 'block';
        });
}

function renderBatches(itemNum, batches) {
    const container = document.querySelector(`.batches-table[data-item="${itemNum}"]`);
    
    let html = '<table class="table table-sm table-bordered"><thead><tr>';
    html += '<th>КОД</th><th>Налични</th><th>Цена €/1000</th><th>Вземи</th>';
    html += '</tr></thead><tbody>';
    
    batches.forEach(b => {
        html += `<tr>
            <td><strong>${b.code}</strong></td>
            <td>${parseInt(b.quantity).toLocaleString()}</td>
            <td>€${parseFloat(b.price_per_1000).toFixed(2)}</td>
            <td><input type="number" class="form-control form-control-sm batch-input" 
                data-item="${itemNum}" data-batch-id="${b.id}" data-price="${b.price_per_1000}" 
                data-max="${b.quantity}" min="0" max="${b.quantity}" placeholder="0"></td>
        </tr>`;
    });
    
    html += '</tbody></table>';
    container.innerHTML = html;
    
    document.querySelectorAll(`.batch-input[data-item="${itemNum}"]`).forEach(input => {
        input.addEventListener('input', () => calculateItemCost(itemNum));
    });
}

function calculateItemCost(itemNum) {
    const batchInputs = document.querySelectorAll(`.batch-input[data-item="${itemNum}"]`);
    let totalQty = 0;
    let totalCost = 0;
    
    batchInputs.forEach(input => {
        const qty = parseInt(input.value) || 0;
        const price = parseFloat(input.dataset.price);
        totalQty += qty;
        totalCost += (qty / 1000) * price;
    });
    
    document.querySelector(`.selected-qty[data-item="${itemNum}"]`).textContent = totalQty.toLocaleString();
    
    const hasPrint = document.querySelector(`.item-hasprint[data-item="${itemNum}"]`)?.checked;
    let ribbonCost = 0;
    
    if (hasPrint) {
        const ribbonSelect = document.querySelector(`.item-ribbon[data-item="${itemNum}"]`);
        const ribbonOpt = ribbonSelect?.options[ribbonSelect.selectedIndex];
        
        if (ribbonOpt && ribbonOpt.value) {
            const template = document.querySelector(`.item-template[data-item="${itemNum}"]`);
            const tplOpt = template.options[template.selectedIndex];
            
            const height = parseFloat(tplOpt.dataset.height) || 0;
            const gap = parseFloat(tplOpt.dataset.gap) || 0;
            const labelsPerRow = parseInt(tplOpt.dataset.labelsPerRow) || 1;
            const ribbonWidth = parseFloat(ribbonOpt.dataset.width) || 0;
            const pricePerSqm = parseFloat(ribbonOpt.dataset.price) || 0;
            
            const effectiveHeight = height + gap;
            const usedMeters = (totalQty * effectiveHeight) / 1000 / labelsPerRow;
            const usedSqm = (usedMeters * ribbonWidth) / 1000;
            ribbonCost = usedSqm * pricePerSqm;
        }
    }
    
    const fullCost = totalCost + ribbonCost;
    
    let html = '<div class="alert alert-info">';
    html += '<strong>Себестойност:</strong><br>';
    html += `Етикети: €${totalCost.toFixed(2)}<br>`;
    if (ribbonCost > 0) html += `Ribbon: €${ribbonCost.toFixed(2)}<br>`;
    html += `<strong>ОБЩО: €${fullCost.toFixed(2)}</strong>`;
    html += '</div>';
    
    document.querySelector(`.cost-display[data-item="${itemNum}"]`).innerHTML = html;
    
    window[`item${itemNum}_cost`] = fullCost;
    window[`item${itemNum}_qty`] = totalQty;
    window[`item${itemNum}_ribboncost`] = ribbonCost;
    
    calculateItemProfit(itemNum);
}

function calculateItemProfit(itemNum) {
    const cost = window[`item${itemNum}_cost`] || 0;
    const qty = window[`item${itemNum}_qty`] || 0;
    const salePrice1000 = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
    
    if (qty === 0 || salePrice1000 === 0) return;
    
    const totalSalePrice = (qty / 1000) * salePrice1000;
    const profit = totalSalePrice - cost;
    const profitPercent = cost > 0 ? (profit / cost) * 100 : 0;
    
    let html = '<div class="alert alert-warning">';
    html += `<strong>Печалба: €${profit.toFixed(2)} (${profitPercent.toFixed(1)}%)</strong>`;
    html += '</div>';
    
    document.querySelector(`.profit-display[data-item="${itemNum}"]`).innerHTML = html;
    
    updateItems();
}

// ========== UPDATE ITEMS - С ПОПРАВКИ! ==========
function updateItems() {
    items = [];
    
    document.querySelectorAll('.item-type').forEach(typeSelect => {
        const itemNum = parseInt(typeSelect.dataset.item);
        const type = typeSelect.value;
        
        if (!type) return;
        
        let item = { type };
        
        if (type === 'labels') {
            const templateSelect = document.querySelector(`.item-template[data-item="${itemNum}"]`);
            const quantity = parseInt(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
            const hasPrint = document.querySelector(`.item-hasprint[data-item="${itemNum}"]`)?.checked || false;
            const ribbonSelect = document.querySelector(`.item-ribbon[data-item="${itemNum}"]`);
            const salePrice = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
            
            if (!templateSelect?.value || quantity === 0 || salePrice === 0) return;
            
            const template = templates.find(t => t.id == templateSelect.value);
            item.template_id = template.id;
            item.description = template.name;
            item.quantity = quantity;
            item.unit = 'бр.';
            item.sale_price = salePrice / 1000;
            item.has_print = hasPrint;
            
            const batchInputs = document.querySelectorAll(`.batch-input[data-item="${itemNum}"]`);
            item.batches = [];
            let totalBatchCost = 0;
            
            batchInputs.forEach(input => {
                const qty = parseInt(input.value) || 0;
                if (qty > 0) {
                    item.batches.push({
                        id: parseInt(input.dataset.batchId),
                        quantity: qty,
                        cost_per_1000: parseFloat(input.dataset.price)
                    });
                    totalBatchCost += (qty / 1000) * parseFloat(input.dataset.price);
                }
            });
            
            let ribbonCost = 0;
            let ribbonMeters = 0;
            
            if (hasPrint && ribbonSelect?.value) {
                const ribbonOpt = ribbonSelect.options[ribbonSelect.selectedIndex];
                const tplOpt = templateSelect.options[templateSelect.selectedIndex];
                
                const height = parseFloat(tplOpt.dataset.height) || 0;
                const gap = parseFloat(tplOpt.dataset.gap) || 0;
                const labelsPerRow = parseInt(tplOpt.dataset.labelsPerRow) || 1;
                const ribbonWidth = parseFloat(ribbonOpt.dataset.width) || 0;
                const pricePerSqm = parseFloat(ribbonOpt.dataset.price) || 0;
                
                const effectiveHeight = height + gap;
                ribbonMeters = (quantity * effectiveHeight) / 1000 / labelsPerRow;
                const usedSqm = (ribbonMeters * ribbonWidth) / 1000;
                ribbonCost = usedSqm * pricePerSqm;
                
                const selectedRibbon = ribbons.find(r => r.id == ribbonSelect.value);
                item.ribbon_id = parseInt(ribbonSelect.value);
                item.ribbon_code = selectedRibbon ? selectedRibbon.code : '';
                item.ribbon_meters = ribbonMeters;
                item.ribbon_cost = ribbonCost;
            }
            
            item.cost_price = (totalBatchCost + ribbonCost) / quantity;
            
        } else if (type === 'ribbon') {
            // ПОПРАВЕНО: Ribbon се продава в БР., не метри!
            const select = document.querySelector(`.item-ribbon-select[data-item="${itemNum}"]`);
            const opt = select?.options[select.selectedIndex];
            const qty = parseFloat(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
            const salePrice = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
            
            if (!opt?.value || qty === 0 || salePrice === 0) return;
            
            const ribbon = ribbons.find(r => r.id == opt.value);
            item.ribbon_id = ribbon.id;
            item.description = `${ribbon.code} - ${ribbon.category_name} ${ribbon.type_name}, ${ribbon.width}mm × ${parseFloat(ribbon.remaining_length).toFixed(0)}м`;
            item.quantity = qty;
            item.unit = 'бр.'; // ПРОМЕНЕНО!
            item.cost_price = parseFloat(opt.dataset.costPerPiece); // ПРОМЕНЕНО!
            item.sale_price = salePrice;
            item.has_print = false;
            
        } else if (type === 'product') {
            const select = document.querySelector(`.item-product-select[data-item="${itemNum}"]`);
            const opt = select?.options[select.selectedIndex];
            const qty = parseFloat(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
            const salePrice = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
            
            if (!opt?.value || qty === 0 || salePrice === 0) return;
            
            const product = products.find(p => p.id == opt.value);
            item.product_id = product.id;
            item.description = `${product.code ? product.code + ' - ' : ''}${product.name}`;
            item.quantity = qty;
            item.unit = 'бр.';
            item.cost_price = parseFloat(product.cost_price || 0);
            item.sale_price = salePrice;
            item.has_print = false;
            
        } else if (type === 'roll') {
            // ПОПРАВЕНО: Въвеждаме МЕТРИ, изчисляваме КВ.М!
            const select = document.querySelector(`.item-roll-select[data-item="${itemNum}"]`);
            const opt = select?.options[select.selectedIndex];
            const qtyMeters = parseFloat(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
            const salePriceSqm = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
            
            if (!opt?.value || qtyMeters === 0 || salePriceSqm === 0) return;
            
            const roll = rolls.find(r => r.id == opt.value);
            const width = parseFloat(roll.width);
            
            // Изчисли кв.м от метри
            const qtySqm = (qtyMeters * width) / 1000;
            
            item.roll_id = roll.id;
            item.roll_width = width; // За stock update
            item.roll_meters = qtyMeters; // Запази метрите
            item.description = `${roll.code} - ${roll.material_name}, ${roll.width}mm (${qtyMeters}м = ${qtySqm.toFixed(2)} кв.м)`;
            item.quantity = qtySqm; // Запазваме кв.м като количество
            item.unit = 'кв.м';
            item.cost_price = parseFloat(roll.price_per_sqm);
            item.sale_price = salePriceSqm;
            item.has_print = false;
            
        } else if (type === 'service') {
            const serviceSelect = document.querySelector(`.item-service-select[data-item="${itemNum}"]`);
            const customInput = document.querySelector(`.item-service-custom[data-item="${itemNum}"]`);
            const qty = parseFloat(document.querySelector(`.item-quantity[data-item="${itemNum}"]`)?.value) || 0;
            const salePrice = parseFloat(document.querySelector(`.item-saleprice[data-item="${itemNum}"]`)?.value) || 0;
            
            if (!serviceSelect?.value || qty === 0 || salePrice === 0) return;
            
            let serviceName;
            if (serviceSelect.value === 'other') {
                serviceName = customInput?.value.trim();
                if (!serviceName) return; // Ако е "Друго" но няма текст
            } else {
                serviceName = serviceSelect.value;
            }
            
            item.description = serviceName;
            item.quantity = qty;
            item.unit = 'бр.';
            item.cost_price = 0; // Услугите имат себестойност 0
            item.sale_price = salePrice;
            item.has_print = false;
        }
        
        items.push(item);
    });
    
    updateSummary();
}

function updateSummary() {
    let totalCost = 0;
    let totalPrice = 0;
    
    items.forEach(item => {
        totalCost += item.quantity * item.cost_price;
        totalPrice += item.quantity * item.sale_price;
    });
    
    const totalProfit = totalPrice - totalCost;
    const profitPercent = totalCost > 0 ? (totalProfit / totalCost) * 100 : 0;
    
    document.getElementById('summaryItems').textContent = items.length;
    document.getElementById('summaryCost').textContent = '€' + totalCost.toFixed(2);
    document.getElementById('summaryPrice').textContent = '€' + totalPrice.toFixed(2);
    document.getElementById('summaryProfit').textContent = '€' + totalProfit.toFixed(2);
    document.getElementById('summaryPercent').textContent = profitPercent.toFixed(1) + '%';
    
    document.getElementById('itemsInput').value = JSON.stringify(items);
    document.getElementById('submitBtn').disabled = items.length === 0;
}

// Auto-add first item
setTimeout(() => addItem(), 100);
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
