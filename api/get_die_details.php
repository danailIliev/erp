<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

requireLogin();

$dieId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$dieId) {
    echo json_encode(['error' => 'Невалиден ID']);
    exit;
}

$db = getDB();

// Get die details
$die = $db->prepare("SELECT * FROM dies WHERE id = ?");
$die->execute([$dieId]);
$die = $die->fetch();

if (!$die) {
    echo json_encode(['error' => 'Щанцата не е намерена']);
    exit;
}

// Get orders with this die and REAL meters from work_order_materials
$orders = $db->prepare("
    SELECT 
        o.*,
        c.name as client_name,
        COALESCE(SUM(wom.meters_used), 0) as meters_used
    FROM orders o
    JOIN clients c ON o.client_id = c.id
    LEFT JOIN work_orders wo ON wo.order_id = o.id
    LEFT JOIN work_order_materials wom ON wom.work_order_id = wo.id
    WHERE o.die_id = ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
");
$orders->execute([$dieId]);
$orders = $orders->fetchAll();

// Calculate total stats from REAL meters
$totalMeters = 0;
foreach ($orders as $order) {
    $totalMeters += (float)$order['meters_used'];
}

$die['total_meters_used'] = $totalMeters;
$die['orders_count'] = count($orders);

// Get first usage date
if (!empty($orders)) {
    $die['first_used_date'] = date('d.m.Y', strtotime($orders[count($orders) - 1]['created_at']));
}

echo json_encode([
    'die' => $die,
    'orders' => $orders
]);
