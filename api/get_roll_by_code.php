<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json');

$code = $_GET['code'] ?? '';

if (!$code) {
    echo json_encode(['error' => 'Няма КОД']);
    exit;
}

$db = getDB();

$stmt = $db->prepare(
    "SELECT r.id, r.code, r.width, r.price_per_sqm,
            (r.remaining_length - r.reserved_length) AS free_meters,
            m.id AS material_id, m.name AS material_name,
            mc.id AS category_id, mc.name AS category_name
     FROM rolls r
     JOIN raw_materials m ON m.id = r.material_id
     JOIN material_categories mc ON mc.id = m.category_id
     WHERE r.code = ? AND r.status = 'available'"
);
$stmt->execute([$code]);
$roll = $stmt->fetch();

if (!$roll) {
    echo json_encode(['error' => 'Рулон не е намерен']);
    exit;
}

echo json_encode($roll);
