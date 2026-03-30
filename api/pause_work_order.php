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
    // Update work order to paused status
    $stmt = $db->prepare(
        "UPDATE work_orders 
         SET status = 'paused',
             produced_rolls = ?
         WHERE id = ?"
    );
    $stmt->execute([$producedRolls, $workOrderId]);
    
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
