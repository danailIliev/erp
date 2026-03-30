<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

requireLogin();

$clientId = isset($_GET['client_id']) ? (int)$_GET['client_id'] : 0;
$materialCategoryId = isset($_GET['material_category_id']) ? (int)$_GET['material_category_id'] : 0;

if (!$clientId || !$materialCategoryId) {
    echo json_encode(['success' => false, 'message' => 'Missing parameters']);
    exit;
}

$db = getDB();

// Get previous orders for this client + material combination
$query = "
    SELECT 
        o.id,
        o.label_name,
        o.price,
        o.price_unit,
        o.die_id,
        o.core_diameter,
        o.labels_per_row,
        o.labels_per_roll,
        o.total_rolls,
        o.has_print,
        o.created_at,
        o.deadline,
        d.width as die_width,
        d.height as die_height,
        d.shaft_number as val_number,
        mc.name as material_name
    FROM orders o
    LEFT JOIN dies d ON o.die_id = d.id
    LEFT JOIN material_categories mc ON o.material_category_id = mc.id
    WHERE o.client_id = ? 
      AND o.material_category_id = ?
    ORDER BY o.created_at DESC
    LIMIT 20
";

$stmt = $db->prepare($query);
$stmt->execute([$clientId, $materialCategoryId]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Format data
$history = [];
foreach ($orders as $order) {
    $history[] = [
        'id' => $order['id'],
        'label_name' => $order['label_name'],
        'price' => $order['price'],
        'price_unit' => $order['price_unit'],
        'die_id' => $order['die_id'],
        'die_size' => $order['die_width'] && $order['die_height'] 
            ? round($order['die_width']) . ' × ' . round($order['die_height']) . ' мм'
            : null,
        'val_number' => $order['val_number'],
        'core_diameter' => $order['core_diameter'],
        'labels_per_row' => $order['labels_per_row'],
        'labels_per_roll' => $order['labels_per_roll'],
        'total_rolls' => $order['total_rolls'],
        'has_print' => $order['has_print'],
        'created_at' => $order['created_at'],
        'created_at_formatted' => date('d.m.Y', strtotime($order['created_at'])),
        'material_name' => $order['material_name'],
        'deadline' => $order['deadline']
    ];
}

echo json_encode([
    'success' => true,
    'history' => $history,
    'count' => count($history)
]);
