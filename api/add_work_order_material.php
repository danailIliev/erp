<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request']);
    exit;
}

$workOrderId = (int)$_POST['work_order_id'];
$rollId = (int)$_POST['roll_id'];
$metersUsed = (float)$_POST['meters_used'];
$operatorId = (int)$_POST['operator_id'];

if (!$workOrderId || !$rollId || !$metersUsed) {
    echo json_encode(['success' => false, 'error' => 'Липсват данни']);
    exit;
}

$db = getDB();
$db->beginTransaction();

try {
    // Get work order and order info
    $workOrderStmt = $db->prepare(
        "SELECT wo.*, o.material_category_id, mc.name AS expected_category
         FROM work_orders wo
         JOIN orders o ON o.id = wo.order_id
         JOIN material_categories mc ON mc.id = o.material_category_id
         WHERE wo.id = ?"
    );
    $workOrderStmt->execute([$workOrderId]);
    $workOrderInfo = $workOrderStmt->fetch();
    
    if (!$workOrderInfo) {
        throw new Exception('Работната карта не е намерена');
    }
    
    // Вземи информация за рулона
    $stmt = $db->prepare(
        "SELECT r.code, r.width, r.price_per_sqm, r.remaining_length, r.material_id,
                m.name AS material_name, m.category_id,
                mc.name AS category_name
         FROM rolls r
         JOIN raw_materials m ON m.id = r.material_id
         JOIN material_categories mc ON mc.id = m.category_id
         WHERE r.id = ?"
    );
    $stmt->execute([$rollId]);
    $roll = $stmt->fetch();
    
    if (!$roll) {
        throw new Exception('Рулон не е намерен');
    }
    
    // ВАЖНО: Валидация по категория материал
    if ($roll['category_id'] != $workOrderInfo['material_category_id']) {
        throw new Exception(
            'Невалиден материал! ' .
            'Поръчката изисква "' . $workOrderInfo['expected_category'] . '", ' .
            'но рулонът е от категория "' . $roll['category_name'] . '".'
        );
    }
    
    // Check if there's enough material
    if ($roll['remaining_length'] < $metersUsed) {
        throw new Exception('Недостатъчна дължина в рулона! Налични: ' . $roll['remaining_length'] . 'м');
    }
    
    // Добави материал към работната карта
    $db->prepare(
        "INSERT INTO work_order_materials (work_order_id, roll_id, meters_used, added_by)
         VALUES (?, ?, ?, ?)"
    )->execute([$workOrderId, $rollId, $metersUsed, $operatorId]);
    
    // ВАЖНО: Намали remaining_length от рулона
    $db->prepare(
        "UPDATE rolls 
         SET remaining_length = remaining_length - ?
         WHERE id = ?"
    )->execute([$metersUsed, $rollId]);
    
    // ВАЖНО: Изчисти резервации за този рулон за тази поръчка
    $orderId = $workOrderInfo['order_id'];
    
    // Get reservation for this roll
    $reservationStmt = $db->prepare(
        "SELECT id, reserved_length FROM reservations 
         WHERE order_id = ? AND roll_id = ?"
    );
    $reservationStmt->execute([$orderId, $rollId]);
    $reservation = $reservationStmt->fetch();
    
    if ($reservation) {
        $reservedLength = $reservation['reserved_length'];
        
        if ($metersUsed >= $reservedLength) {
            // Използвани повече или равни на резервираните - изтрий резервацията
            $db->prepare("DELETE FROM reservations WHERE id = ?")->execute([$reservation['id']]);
            
            // Върни резервираните метри в рулона (защото ги премахнахме вече)
            $db->prepare(
                "UPDATE rolls SET reserved_length = reserved_length - ? WHERE id = ?"
            )->execute([$reservedLength, $rollId]);
            
        } else {
            // Използвани по-малко - намали резервацията
            $newReservedLength = $reservedLength - $metersUsed;
            $db->prepare(
                "UPDATE reservations SET reserved_length = ? WHERE id = ?"
            )->execute([$newReservedLength, $reservation['id']]);
            
            // Намали reserved_length в рулона
            $db->prepare(
                "UPDATE rolls SET reserved_length = reserved_length - ? WHERE id = ?"
            )->execute([$metersUsed, $rollId]);
        }
    }
    
    // Добави оператор ако не съществува
    $db->prepare(
        "INSERT IGNORE INTO work_order_operators (work_order_id, employee_id)
         VALUES (?, ?)"
    )->execute([$workOrderId, $operatorId]);
    
    // Запиши в история
    $historyDetails = json_encode([
        'roll_code' => $roll['code'],
        'material' => $roll['material_name'],
        'category' => $roll['category_name'],
        'meters' => $metersUsed,
        'width' => $roll['width']
    ], JSON_UNESCAPED_UNICODE);
    
    $stmt = $db->prepare("SELECT first_name, last_name FROM employees WHERE id = ?");
    $stmt->execute([$operatorId]);
    $operator = $stmt->fetch();
    
    $db->prepare(
        "INSERT INTO work_order_history (work_order_id, employee_id, action, details)
         VALUES (?, ?, 'material_added', ?)"
    )->execute([$workOrderId, $operatorId, $historyDetails]);
    
    $db->commit();
    
    echo json_encode(['success' => true]);
    
} catch (Exception $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
