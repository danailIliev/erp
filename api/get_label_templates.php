<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json');

$clientId = (int)$_GET['client_id'];
$categoryId = (int)$_GET['category_id'];

if (!$clientId || !$categoryId) {
    echo json_encode([]);
    exit;
}

$db = getDB();

$stmt = $db->prepare(
    "SELECT * FROM label_templates 
     WHERE client_id = ? AND material_category_id = ?
     ORDER BY created_at DESC"
);
$stmt->execute([$clientId, $categoryId]);
$templates = $stmt->fetchAll();

echo json_encode($templates);
