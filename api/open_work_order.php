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

if (!$workOrderId) {
    echo json_encode(['error' => 'Липсва ID на работна карта']);
    exit;
}

$db = getDB();

try {
    // Get current status
    $stmt = $db->prepare("SELECT status, first_opened_at FROM work_orders WHERE id = ?");
    $stmt->execute([$workOrderId]);
    $workOrder = $stmt->fetch();
    
    if (!$workOrder) {
        throw new Exception('Работната карта не е намерена');
    }
    
    // Update status from 'new' to 'working' only if it's new
    if ($workOrder['status'] === 'new' && !$workOrder['first_opened_at']) {
        $stmt = $db->prepare(
            "UPDATE work_orders 
             SET status = 'working',
                 first_opened_at = NOW(),
                 first_opened_by = ?
             WHERE id = ?"
        );
        $stmt->execute([currentUser()['id'], $workOrderId]);
        
        echo json_encode(['success' => true, 'status_changed' => true, 'new_status' => 'working']);
    } else {
        echo json_encode(['success' => true, 'status_changed' => false, 'current_status' => $workOrder['status']]);
    }
    
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
