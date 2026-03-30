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

$name = trim($_POST['client_name'] ?? '');
$vat = trim($_POST['client_vat'] ?? '');

if (empty($name)) {
    echo json_encode(['success' => false]);
    exit;
}

$db = getDB();

try {
    $stmt = $db->prepare("INSERT INTO clients (name, vat) VALUES (?, ?)");
    $stmt->execute([$name, $vat]);
    
    echo json_encode([
        'success' => true,
        'client_id' => $db->lastInsertId()
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
