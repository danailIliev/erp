<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

requireLogin();

$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$orderId) {
    die('Невалиден ID на поръчка');
}

$db = getDB();

// Fetch order with all details
$order = $db->prepare("
    SELECT 
        o.*,
        c.name as client_name,
        d.width as die_width,
        d.height as die_height,
        d.shaft_number as val_number,
        mc.name as material_name
    FROM orders o
    JOIN clients c ON o.client_id = c.id
    LEFT JOIN dies d ON o.die_id = d.id
    LEFT JOIN material_categories mc ON o.material_category_id = mc.id
    WHERE o.id = ?
");
$order->execute([$orderId]);
$order = $order->fetch();

if (!$order) {
    die('Поръчката не е намерена');
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Работна Карта #<?= $order['id'] ?></title>
    <style>
        /* A6 size: 105mm x 148mm */
        @page {
            size: A6 portrait;
            margin: 0;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Arial Narrow', sans-serif;
            font-size: 16pt;
            line-height: 1.3;
            width: 105mm;
            height: 148mm;
            padding: 5mm;
            background: white;
        }
        
        .work-card {
            width: 100%;
            height: 100%;
            border: 2px solid #000;
        }
        
        .header {
            background: #000;
            color: #fff;
            padding: 3pt;
            text-align: center;
            font-weight: bold;
            font-size: 13pt;
            border-bottom: 2px solid #000;
        }
        
        .content {
            width: 100%;
			height:93.5%;
            border-collapse: collapse;
        }
        
        .content tr {
            border-bottom: 1px solid #000;
        }
        
        .content tr:last-child {
            border-bottom: none;
        }
        
        .content td {
            padding: 1pt 2pt;
            border-right: 1px solid #000;
            vertical-align: center;
        }
        
        .content td:first-child {
            width: 39%;
            font-weight: bold;
            background: #f5f5f5;
        }
        
        .content td:last-child {
            border-right: none;
			font-size: 20pt;
			line-height: 90%;
            text-align: center;
        }
        
        .notes-row td:last-child {
            text-align: left;
            min-height: 15mm;
            max-height: 25mm;
			font-size: 12pt;
			font-weight: normal;
            overflow: hidden;
            word-wrap: break-word;
        }
		small {
			font-size: 10pt;
		}
        
        /* Print styles */
        @media print {
            body {
                width: 105mm;
                height: 148mm;
                padding: 5mm;
            }
            
            .no-print {
                display: none !important;
            }
            
            .work-card {
                page-break-after: avoid;
                page-break-inside: avoid;
            }
        }
        
        /* Screen styles */
        @media screen {
            body {
                background: #ccc;
                padding: 20px;
            }
            
            .work-card {
                margin: 0 auto;
                box-shadow: 0 0 10px rgba(0,0,0,0.3);
            }
            
            .print-button {
                position: fixed;
                top: 20px;
                right: 20px;
                padding: 12px 24px;
                background: #003366;
                color: white;
                border: none;
                border-radius: 5px;
                font-size: 14px;
                cursor: pointer;
                box-shadow: 0 2px 5px rgba(0,0,0,0.3);
                z-index: 1000;
            }
            
            .print-button:hover {
                background: #002244;
            }
            
            .back-button {
                position: fixd;
                top: 20px;
                left: 20px;
                padding: 12px 24px;
                background: #6c757d;
                color: white;
                border: none;
                border-radius: 5px;
                font-size: 14px;
                cursor: pointer;
                text-decoration: none;
                display: inline-block;
                box-shadow: 0 2px 5px rgba(0,0,0,0.3);
                z-index: 2000;
            }
            
            .back-button:hover {
                background: #5a6268;
            }
        }
    </style>
</head>
<body>
    <!-- Print Button -->
    <button onclick="window.print()" class="print-button no-print">
        🖨️ Печат
    </button>
    
    <!-- Back Button -->
    <a href="orders.php" class="back-button no-print">
        ← Назад
    </a>

    <!-- Work Card -->
    <div class="work-card">
        <div class="header">
            Работна Карта: Поръчка #<?= $order['id'] ?>
        </div>
        
        <table class="content">
            <tr>
                <td>Щанца (ШxВ)</td>
                <td>
                    <?php 
                    if ($order['die_width'] && $order['die_height']) {
                        echo round($order['die_width']) . ' x ' . round($order['die_height']);
                    } else {
                        echo ' ';
                    }
                    ?>
                </td>
            </tr>
            
            <tr>
                <td>Шпула</td>
                <td><?= $order['core_diameter'] ?></td>
            </tr>
            
            <tr>
                <td>Материал</td>
                <td><?= htmlspecialchars($order['material_name'] ?: '—') ?></td>
            </tr>
            
            <tr>
                <td>Бр. ет. на ред</td>
                <td><?= $order['labels_per_row'] ?></td>
            </tr>
            
            <tr>
                <td>Бр. ет. в ролка</td>
                <td><?= number_format($order['labels_per_roll'], 0, '', ' ') ?></td>
            </tr>
            
			<tr>
                <td>Бр. ролки</td>
                <td><?= $order['total_rolls'] ?></td>
            </tr>
			
            <tr>
                <td>Вал</td>
                <td><?= htmlspecialchars($order['val_number'] ?: '—') ?></td>
            </tr>
            
            <tr>
                <td>Клиент</td>
                <td><?= htmlspecialchars($order['client_name']) ?></td>
            </tr>
            
            <tr>
                <td>Срок</td>
                <td>
                    <?php 
                    echo $order['deadline'] 
                        ? date('d.m.Y', strtotime($order['deadline'])) . 'г.' 
                        : ' ';
                    ?>		
                </td>
            </tr>
            
            <tr class="notes-row">
                <td colspan='2'>
					<center>
						<?php if ($order['has_print']): ?>
						<b> С ПЕЧАТ!!!</b> 
						<?php else: ?>
							<b>Без печат!!! </b>
						<?php endif; ?>
						<small><u>Дата на създаване:</u>
							<?php 
								echo $order['created_at'] 
								? date('d.m.Y', strtotime($order['created_at'])) . 'г.' 
								: ' ';
							?>
						</small><br>
					
						<?= htmlspecialchars($order['notes'] ?: ' ')?>
					</center>
				</td>
            </tr>
        </table>
    </div>

    <script>
        // Auto-print on load (optional - uncomment if needed)
        // window.onload = function() {
        //     setTimeout(function() {
        //         window.print();
        //     }, 500);
        // };
    </script>
</body>
</html>
