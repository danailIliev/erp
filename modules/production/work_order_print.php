<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE, ROLE_OPERATOR);

$db = getDB();
$workOrderId = (int)get('id', 0);

if (!$workOrderId) {
    die('Не е избрана работна карта!');
}

// GET работна карта с пълна информация
$stmt = $db->prepare(
    "SELECT wo.*, 
            o.id AS order_id,
            o.label_name, 
            o.material_category_id, 
            o.labels_per_row,
            o.labels_per_roll, 
            o.total_rolls,
            o.core_diameter, 
            o.has_print,
            c.name AS client_name,
            mc.name AS material_name,
            d.width AS die_width, 
            d.height AS die_height
     FROM work_orders wo
     JOIN orders o ON o.id = wo.order_id
     JOIN clients c ON c.id = o.client_id
     JOIN material_categories mc ON mc.id = o.material_category_id
     LEFT JOIN dies d ON d.id = o.die_id
     WHERE wo.id = ?"
);
$stmt->execute([$workOrderId]);
$wo = $stmt->fetch();

if (!$wo) {
    die('Работната карта не е намерена!');
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Поръчка №<?= $wo['order_id'] ?></title>
    <style>
        @page {
            size: A6 landscape;
            margin: 5mm;
        }
        
        @media print {
            body {
                width: 148mm;
                height: 105mm;
            }
            .no-print {
                display: none;
            }
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            font-size: 26pt;
            padding: 5mm;
        }
        
        h2 {
            font-size: 32pt;
            margin-bottom: 8px;
            border-bottom: 2px solid #000;
            padding-bottom: 4px;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }
        
        td, th {
            border: 1px solid #333;
            padding: 4px 6px;
            text-align: left;
        }
        
        th {
            background: #eee;
            font-weight: bold;
            width: 35%;
        }
        
        td {
            width: 65%;
        }
        
        .total-rolls {
            color: #d63031;
            font-weight: bold;
            font-size: 32pt;
        }
        
        .print-button {
            position: fixed;
            top: 10px;
            right: 10px;
            padding: 10px 20px;
            background: #0984e3;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }
        
        .print-button:hover {
            background: #0770c9;
        }
    </style>
</head>
<body>
    <button class="print-button no-print" onclick="window.print()">
        🖨️ Печат
    </button>
    
    <h2>Поръчка №<?= $wo['order_id'] ?></h2>
    
    <table>
        <tr>
            <th>Клиент</th>
            <td><?= e($wo['client_name']) ?></td>
        </tr>
        <tr>
            <th>Етикет</th>
            <td><?= e($wo['label_name']) ?></td>
        </tr>
        <tr>
            <th>Материал</th>
            <td><?= e($wo['material_name']) ?></td>
        </tr>
        <tr>
            <th>Щанца (ШхВ)</th>
            <td><?= $wo['die_width'] ?> × <?= $wo['die_height'] ?> мм</td>
        </tr>
        <tr>
            <th>ВАЛ</th>
            <td><?= $wo['core_diameter'] ?></td>
        </tr>
        <tr>
            <th>Шпула</th>
            <td><?= $wo['core_diameter'] ?> мм</td>
        </tr>
        <tr>
            <th>Бр. ет. в ролка</th>
            <td><?= number_format($wo['labels_per_roll']) ?></td>
        </tr>
        <tr>
            <th>Ет. на ред</th>
            <td><?= $wo['labels_per_row'] ?></td>
        </tr>
        <tr>
            <th>Общо ролки</th>
            <td class="total-rolls"><?= $wo['total_rolls'] ?> бр.</td>
        </tr>
        <tr>
            <th>Печат</th>
            <td><?= $wo['has_print'] ? 'ДА' : 'НЕ - Чист етикет' ?></td>
        </tr>
    </table>
</body>
</html>
