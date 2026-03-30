<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$db = getDB();

$input = json_decode(file_get_contents('php://input'), true);
$orderId = (int)($input['order_id'] ?? 0);

if (!$orderId) {
    echo json_encode(['success' => false, 'error' => 'Невалидна поръчка']);
    exit;
}

// Get order
$stmt = $db->prepare("SELECT * FROM orders WHERE id = ?");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    echo json_encode(['success' => false, 'error' => 'Поръчката не е намерена']);
    exit;
}

// Check if order can be deleted
if ($order['status'] !== 'new' && $order['status'] !== 'pending') {
    echo json_encode(['success' => false, 'error' => 'Не може да изтриеш поръчка с статус "' . $order['status'] . '"']);
    exit;
}

// Check if there are work orders
$stmt = $db->prepare("SELECT COUNT(*) FROM work_orders WHERE order_id = ? AND status != 'cancelled'");
$stmt->execute([$orderId]);
$workOrderCount = $stmt->fetchColumn();

if ($workOrderCount > 0) {
    echo json_encode(['success' => false, 'error' => 'Не може да изтриеш поръчка с активни работни карти']);
    exit;
}

$db->beginTransaction();

try {
    // 1. Delete reservations (releases reserved rolls)
    $db->prepare("DELETE FROM reservations WHERE order_id = ?")->execute([$orderId]);
    
    // 2. Delete order
    $db->prepare("DELETE FROM orders WHERE id = ?")->execute([$orderId]);
    
    $db->commit();
    
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'error' => 'Грешка при изтриване: ' . $e->getMessage()]);
}
