<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json');

$db = getDB();

// Get available ribbons
$stmt = $db->query(
    "SELECT r.*, 
            rt.name AS type_name,
            rc.name AS category_name
     FROM ribbons r
     LEFT JOIN ribbon_types rt ON rt.id = r.ribbon_type_id
     LEFT JOIN ribbon_categories rc ON rc.id = rt.category_id
     WHERE r.remaining_length > 0
     ORDER BY rc.name, r.width"
);

$ribbons = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($ribbons);
