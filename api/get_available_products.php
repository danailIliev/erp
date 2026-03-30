<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json');

$db = getDB();

// Get available products
$stmt = $db->query(
    "SELECT p.*, 
            pc.name AS category_name
     FROM products p
     LEFT JOIN material_categories pc ON pc.id = p.category_id
     WHERE p.stock_quantity > 0
     ORDER BY pc.name, p.name"
);

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($products);
