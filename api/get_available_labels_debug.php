<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

header('Content-Type: application/json');

$templateId = (int)($_GET['template_id'] ?? 0);

if (!$templateId) {
    echo json_encode(['error' => 'Missing template_id']);
    exit;
}

$db = getDB();

// DEBUG: Провери какви партиди има за този template
$debugStmt = $db->prepare(
    "SELECT 
        COUNT(*) as total_count,
        COUNT(CASE WHEN status = 'available' THEN 1 END) as available_count,
        COUNT(CASE WHEN quantity > 0 THEN 1 END) as has_quantity_count,
        COUNT(CASE WHEN status = 'available' AND quantity > 0 THEN 1 END) as valid_count
     FROM labels 
     WHERE template_id = ?"
);
$debugStmt->execute([$templateId]);
$debug = $debugStmt->fetch(PDO::FETCH_ASSOC);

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

// Добави debug info ако няма резултати
if (empty($batches)) {
    // Виж всички партиди за този template (без филтри)
    $allStmt = $db->prepare(
        "SELECT l.id, l.code, l.template_id, l.status, l.quantity
         FROM labels l
         WHERE l.template_id = ?
         LIMIT 10"
    );
    $allStmt->execute([$templateId]);
    $allBatches = $allStmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'debug' => true,
        'template_id' => $templateId,
        'stats' => $debug,
        'all_batches' => $allBatches,
        'message' => 'Няма налични партиди за този етикет',
        'batches' => []
    ]);
    exit;
}

echo json_encode($batches);
