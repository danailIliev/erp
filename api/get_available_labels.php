<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json');

$templateId = (int)($_GET['template_id'] ?? 0);

if (!$templateId) {
    echo json_encode([]);
    exit;
}

$db = getDB();

// Get available label batches for this template
$stmt = $db->prepare(
    "SELECT l.*,
            m.name AS material_name,
            mc.name AS category_name,
            CASE 
                WHEN l.work_order_id IS NOT NULL THEN CONCAT('WO-', LPAD(l.work_order_id, 4, '0'))
                ELSE COALESCE(l.supplier, 'Доставка')
            END AS origin
     FROM labels l
     LEFT JOIN raw_materials m ON m.id = l.material_id
     LEFT JOIN material_categories mc ON mc.id = m.category_id
     WHERE l.template_id = ?
       AND l.status = 'available'
       AND l.quantity > 0
     ORDER BY l.production_date ASC, l.created_at ASC"
);

$stmt->execute([$templateId]);
$batches = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($batches);
