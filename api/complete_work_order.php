<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE, ROLE_OPERATOR);

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$workOrderId = (int)($input['work_order_id'] ?? 0);
$producedRolls = (int)($input['produced_rolls'] ?? 0);

if (!$workOrderId) {
    echo json_encode(['error' => 'Липсва ID на работна карта']);
    exit;
}

$db = getDB();

try {
    $db->beginTransaction();
    
    // Get work order details with ALL needed fields from orders
    $stmt = $db->prepare(
        "SELECT wo.*, 
                o.id AS order_id, 
                o.label_template_id,
                o.label_name, 
                o.labels_per_roll,
                o.material_category_id,
                o.die_id,
                o.core_diameter,
                o.has_print,
                d.width AS die_width
         FROM work_orders wo
         JOIN orders o ON o.id = wo.order_id
         LEFT JOIN dies d ON d.id = o.die_id
         WHERE wo.id = ?"
    );
    $stmt->execute([$workOrderId]);
    $workOrder = $stmt->fetch();
    
    if (!$workOrder) {
        throw new Exception('Работната карта не е намерена');
    }
    
    // 1. Update work order status
    $stmt = $db->prepare(
        "UPDATE work_orders 
         SET status = 'completed', 
             produced_rolls = ?,
             completed_at = NOW(),
             completed_by = ?
         WHERE id = ?"
    );
    $stmt->execute([$producedRolls, currentUser()['id'], $workOrderId]);
    
    // 2. Update order status and completed_rolls
    $stmt = $db->prepare(
        "UPDATE orders 
         SET status = 'completed',
             completed_rolls = ?,
             completed_at = NOW()
         WHERE id = ?"
    );
    $stmt->execute([$producedRolls, $workOrder['order_id']]);
    
    // 3. Calculate PRODUCTION COST (себестойност)
    if ($producedRolls > 0) {
        // 3.1. Material cost - сумата на всички използвани материали
        $materialsStmt = $db->prepare(
            "SELECT wm.meters_used, r.width AS roll_width, r.price_per_sqm
             FROM work_order_materials wm
             JOIN rolls r ON r.id = wm.roll_id
             WHERE wm.work_order_id = ?"
        );
        $materialsStmt->execute([$workOrderId]);
        $usedMaterials = $materialsStmt->fetchAll();
        
        $totalMaterialCost = 0;
        foreach ($usedMaterials as $mat) {
            // Формула: (широчина_рулон / 1000) × метри × цена_кв.м
            $cost = ($mat['roll_width'] / 1000) * $mat['meters_used'] * $mat['price_per_sqm'];
            $totalMaterialCost += $cost;
        }
        
        // 3.2. Core cost - цена на шпулите
        $coreStmt = $db->prepare("SELECT price_per_meter FROM cores WHERE diameter = ?");
        $coreStmt->execute([$workOrder['core_diameter']]);
        $corePrice = $coreStmt->fetchColumn() ?: 0;
        
        // Формула: брой_ролки × широчина_етикет(м) × цена_шпула_на_метър
        $totalCoreCost = $producedRolls * ($workOrder['die_width'] / 1000) * $corePrice;
        
        // 3.3. UV print surcharge (ако има печат)
        $uvCost = 0;
        if ($workOrder['has_print']) {
            $uvCost = $totalMaterialCost * UV_PRINT_SURCHARGE;
        }
        
        // 3.4. Total production cost
        $totalProductionCost = $totalMaterialCost + $totalCoreCost + $uvCost;
        
        // 3.5. Cost per label and per 1000
        $totalLabels = $producedRolls * $workOrder['labels_per_roll'];
        $costPerLabel = $totalLabels > 0 ? $totalProductionCost / $totalLabels : 0;
        $pricePer1000 = $costPerLabel * 1000;
        
        // Calculate total quantity of labels
        $totalQuantity = $producedRolls * $workOrder['labels_per_roll'];
        
        // Generate label code: L-YYYYMMDD-XXXX
        $lastLabel = $db->query(
            "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(code, '-', -1) AS UNSIGNED)), 0) AS last_num 
             FROM labels 
             WHERE code LIKE 'L-" . date('Ymd') . "-%'"
        )->fetch();
        
        $nextNum = $lastLabel['last_num'] + 1;
        $labelCode = 'L-' . date('Ymd') . '-' . str_pad($nextNum, 4, '0', STR_PAD_LEFT);
        
        // Get material_id from the first used material in work order
        $materialStmt = $db->prepare(
            "SELECT r.material_id 
             FROM work_order_materials wom
             JOIN rolls r ON r.id = wom.roll_id
             WHERE wom.work_order_id = ?
             LIMIT 1"
        );
        $materialStmt->execute([$workOrderId]);
        $materialId = $materialStmt->fetchColumn();
        
        // Insert into labels with ALL fields including PRODUCTION COST
        $stmt = $db->prepare(
            "INSERT INTO labels 
             (template_id, material_id, work_order_id, code, name, 
              material_category_id, die_id, core_diameter, labels_per_roll, 
              quantity, price_per_1000, production_date, status, stock_rolls, 
              cost_per_label, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), 'available', ?, ?, NOW())"
        );
        $stmt->execute([
            $workOrder['label_template_id'], // template_id
            $materialId,                       // material_id
            $workOrderId,                      // work_order_id
            $labelCode,                        // L-20260316-0001
            $workOrder['label_name'],         // Име на етикета
            $workOrder['material_category_id'], // Категория материал
            $workOrder['die_id'],             // Щанца
            $workOrder['core_diameter'],      // Диаметър шпула
            $workOrder['labels_per_roll'],    // Етикети на ролка
            $totalQuantity,                    // quantity
            $pricePer1000,                     // price_per_1000 = ПРОИЗВОДСТВЕНА СЕБЕСТОЙНОСТ
            $producedRolls,                    // stock_rolls
            $costPerLabel                      // cost_per_label = себестойност на етикет
        ]);
    }
    
    $db->commit();
    echo json_encode([
        'success' => true,
        'label_code' => $labelCode ?? null,
        'produced_rolls' => $producedRolls,
        'production_cost' => [
            'material' => $totalMaterialCost ?? 0,
            'cores' => $totalCoreCost ?? 0,
            'uv' => $uvCost ?? 0,
            'total' => $totalProductionCost ?? 0,
            'per_label' => $costPerLabel ?? 0,
            'per_1000' => $pricePer1000 ?? 0
        ]
    ]);
    
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    echo json_encode(['error' => $e->getMessage()]);
}
