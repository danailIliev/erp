<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false]);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$id = (int)($input['id'] ?? 0);

if (!$id) {
    echo json_encode(['success' => false, 'error' => 'Липсва ID']);
    exit;
}

$db = getDB();

try {
    // Вземи информация преди изтриване
    $stmt = $db->prepare(
        "SELECT wm.work_order_id, wm.roll_id, r.code, wm.meters_used
         FROM work_order_materials wm
         JOIN rolls r ON r.id = wm.roll_id
         WHERE wm.id = ?"
    );
    $stmt->execute([$id]);
    $material = $stmt->fetch();
    
    if (!$material) {
        throw new Exception('Материал не е намерен');
    }
    
    // ВАЖНО: Върни remaining_length обратно в рулона
    $db->prepare(
        "UPDATE rolls 
         SET remaining_length = remaining_length + ?
         WHERE id = ?"
    )->execute([$material['meters_used'], $material['roll_id']]);
    
    // Изтрий материала
    $db->prepare("DELETE FROM work_order_materials WHERE id = ?")->execute([$id]);
    
    // Запиши в история
    $historyDetails = json_encode([
        'roll_code' => $material['code'],
        'meters' => $material['meters_used'],
        'reason' => 'Премахнат от оператор'
    ], JSON_UNESCAPED_UNICODE);
    
    $db->prepare(
        "INSERT INTO work_order_history (work_order_id, employee_id, action, details)
         VALUES (?, ?, 'material_removed', ?)"
    )->execute([$material['work_order_id'], currentUser()['id'], $historyDetails]);
    
    echo json_encode(['success' => true]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
