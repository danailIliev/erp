<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json');

$categoryId = (int)$_GET['category_id'];

if (!$categoryId) {
    echo json_encode([]);
    exit;
}

$db = getDB();

$stmt = $db->prepare(
    "SELECT r.id, r.code, r.width,
            (r.remaining_length - r.reserved_length) AS free_meters,
            m.name AS material_name
     FROM rolls r
     JOIN raw_materials m ON m.id = r.material_id
     WHERE m.category_id = ?
       AND r.status = 'available'
       AND (r.remaining_length - r.reserved_length) > 0
     ORDER BY r.width, free_meters DESC"
);
$stmt->execute([$categoryId]);
$rolls = $stmt->fetchAll();

echo json_encode($rolls);
