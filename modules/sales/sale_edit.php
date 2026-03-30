<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$db = getDB();
$saleId = (int)get('id', 0);

if (!$saleId) {
    setFlash('danger', 'Продажбата не е намерена!');
    redirect('sales.php');
}

// GET sale data
$stmt = $db->prepare("
    SELECT s.*, c.name AS client_name
    FROM sales s
    JOIN clients c ON c.id = s.client_id
    WHERE s.id = ?
");
$stmt->execute([$saleId]);
$sale = $stmt->fetch();

if (!$sale) {
    setFlash('danger', 'Продажбата не е намерена!');
    redirect('sales.php');
}

$pageTitle = 'Редакция на продажба ' . $sale['sale_number'];

// ========== AJAX ENDPOINTS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json');
    
    $action = post('action');
    
    // UPDATE QUANTITY
    if ($action === 'update_quantity') {
        $itemId = (int)post('item_id');
        $newQuantity = (float)post('quantity');
        
        try {
            $db->beginTransaction();
            
            // Get current item data
            $item = $db->prepare("SELECT * FROM sale_items WHERE id = ? AND sale_id = ?");
            $item->execute([$itemId, $saleId]);
            $itemData = $item->fetch();
            
            if (!$itemData) {
                throw new Exception('Позицията не е намерена');
            }
            
            $oldQuantity = (float)$itemData['quantity'];
            $difference = $newQuantity - $oldQuantity;
            
            if ($difference == 0) {
                echo json_encode(['success' => true, 'message' => 'Няма промяна']);
                exit;
            }
            
            // Calculate new prices
            $newSubtotalCost = $newQuantity * $itemData['cost_price'];
            $newSubtotalPrice = $newQuantity * $itemData['sale_price'];
            $newSubtotalProfit = $newSubtotalPrice - $newSubtotalCost;
            
            // Update stock based on item type
            $itemType = $itemData['item_type'];
            
            if ($itemType === 'labels') {
                // For labels, we need to adjust batches proportionally
                // Get all batches for this item
                $batches = $db->prepare("SELECT * FROM sale_item_batches WHERE sale_item_id = ?");
                $batches->execute([$itemId]);
                $batchesData = $batches->fetchAll();
                
                if ($difference < 0) {
                    // DECREASING - restore to stock
                    $toRestore = abs($difference);
                    foreach ($batchesData as $batch) {
                        $batchProportion = $batch['quantity'] / $oldQuantity;
                        $restoreQty = round($toRestore * $batchProportion);
                        
                        $db->prepare("UPDATE labels SET quantity = quantity + ? WHERE id = ?")
                          ->execute([$restoreQty, $batch['label_id']]);
                        
                        $db->prepare("UPDATE labels SET status = 'available' WHERE id = ? AND quantity > 0")
                          ->execute([$batch['label_id']]);
                    }
                    
                    // Restore ribbon if has print
                    if ($itemData['has_print'] && $itemData['ribbon_id'] && $itemData['ribbon_meters']) {
                        $ribbonProportion = abs($difference) / $oldQuantity;
                        $ribbonToRestore = $itemData['ribbon_meters'] * $ribbonProportion;
                        
                        $db->prepare("UPDATE ribbons SET remaining_length = remaining_length + ? WHERE id = ?")
                          ->execute([$ribbonToRestore, $itemData['ribbon_id']]);
                        
                        // Recalculate ribbon quantity
                        $ribbon = $db->prepare("SELECT length_per_piece, remaining_length FROM ribbons WHERE id = ?");
                        $ribbon->execute([$itemData['ribbon_id']]);
                        $ribbonData = $ribbon->fetch();
                        
                        if ($ribbonData && $ribbonData['length_per_piece'] > 0) {
                            $wholeRibbons = floor($ribbonData['remaining_length'] / $ribbonData['length_per_piece']);
                            $db->prepare("UPDATE ribbons SET quantity = ? WHERE id = ?")
                              ->execute([$wholeRibbons, $itemData['ribbon_id']]);
                        }
                        
                        // Update ribbon_meters in sale_items
                        $newRibbonMeters = $itemData['ribbon_meters'] - $ribbonToRestore;
                        $db->prepare("UPDATE sale_items SET ribbon_meters = ? WHERE id = ?")
                          ->execute([$newRibbonMeters, $itemId]);
                    }
                    
                } else {
                    // INCREASING - take from stock
                    // This is complex - we need to find available labels
                    // For simplicity, show error - user should delete and re-add
                    throw new Exception('Увеличаването на количество не е поддържано. Моля изтрийте позицията и добавете нова с правилното количество.');
                }
                
            } elseif ($itemType === 'product') {
                // Simple stock update for products
                $details = $db->prepare("SELECT product_id FROM sale_item_details WHERE sale_item_id = ?");
                $details->execute([$itemId]);
                $detail = $details->fetch();
                
                if ($detail) {
                    if ($difference < 0) {
                        // Restore
                        $db->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?")
                          ->execute([abs($difference), $detail['product_id']]);
                    } else {
                        // Take from stock - check if enough
                        $product = $db->prepare("SELECT stock_quantity FROM products WHERE id = ?");
                        $product->execute([$detail['product_id']]);
                        $productData = $product->fetch();
                        
                        if ($productData['stock_quantity'] < $difference) {
                            throw new Exception('Недостатъчно количество в склада!');
                        }
                        
                        $db->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?")
                          ->execute([$difference, $detail['product_id']]);
                    }
                }
            }
            
            // Update sale_item
            $db->prepare("
                UPDATE sale_items 
                SET quantity = ?, subtotal_cost = ?, subtotal_price = ?, subtotal_profit = ?
                WHERE id = ?
            ")->execute([$newQuantity, $newSubtotalCost, $newSubtotalPrice, $newSubtotalProfit, $itemId]);
            
            // Recalculate sale totals
            $totals = $db->prepare("
                SELECT 
                    SUM(subtotal_cost) AS total_cost,
                    SUM(subtotal_price) AS total_price,
                    SUM(subtotal_profit) AS total_profit
                FROM sale_items
                WHERE sale_id = ?
            ");
            $totals->execute([$saleId]);
            $totalsData = $totals->fetch();
            
            $totalCost = (float)$totalsData['total_cost'];
            $totalPrice = (float)$totalsData['total_price'];
            $totalProfit = (float)$totalsData['total_profit'];
            $profitPercent = $totalCost > 0 ? ($totalProfit / $totalCost) * 100 : 0;
            
            $db->prepare("
                UPDATE sales 
                SET total_cost = ?, total_price = ?, total_profit = ?, profit_percent = ?
                WHERE id = ?
            ")->execute([$totalCost, $totalPrice, $totalProfit, $profitPercent, $saleId]);
            
            $db->commit();
            
            echo json_encode([
                'success' => true,
                'message' => 'Количеството е обновено!',
                'new_subtotal_price' => $newSubtotalPrice,
                'new_subtotal_cost' => $newSubtotalCost,
                'new_subtotal_profit' => $newSubtotalProfit,
                'total_price' => $totalPrice,
                'total_profit' => $totalProfit,
                'profit_percent' => $profitPercent
            ]);
            
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        
        exit;
    }
    
    // UPDATE PRICE
    if ($action === 'update_price') {
        $itemId = (int)post('item_id');
        $newSalePrice = (float)post('sale_price');
        
        try {
            // Get current item
            $item = $db->prepare("SELECT * FROM sale_items WHERE id = ? AND sale_id = ?");
            $item->execute([$itemId, $saleId]);
            $itemData = $item->fetch();
            
            if (!$itemData) {
                throw new Exception('Позицията не е намерена');
            }
            
            $quantity = (float)$itemData['quantity'];
            $costPrice = (float)$itemData['cost_price'];
            
            $newSubtotalPrice = $quantity * $newSalePrice;
            $newSubtotalCost = $quantity * $costPrice;
            $newSubtotalProfit = $newSubtotalPrice - $newSubtotalCost;
            
            // Update item
            $db->prepare("
                UPDATE sale_items 
                SET sale_price = ?, subtotal_price = ?, subtotal_profit = ?
                WHERE id = ?
            ")->execute([$newSalePrice, $newSubtotalPrice, $newSubtotalProfit, $itemId]);
            
            // Recalculate totals
            $totals = $db->prepare("
                SELECT 
                    SUM(subtotal_cost) AS total_cost,
                    SUM(subtotal_price) AS total_price,
                    SUM(subtotal_profit) AS total_profit
                FROM sale_items
                WHERE sale_id = ?
            ");
            $totals->execute([$saleId]);
            $totalsData = $totals->fetch();
            
            $totalCost = (float)$totalsData['total_cost'];
            $totalPrice = (float)$totalsData['total_price'];
            $totalProfit = (float)$totalsData['total_profit'];
            $profitPercent = $totalCost > 0 ? ($totalProfit / $totalCost) * 100 : 0;
            
            $db->prepare("
                UPDATE sales 
                SET total_cost = ?, total_price = ?, total_profit = ?, profit_percent = ?
                WHERE id = ?
            ")->execute([$totalCost, $totalPrice, $totalProfit, $profitPercent, $saleId]);
            
            echo json_encode([
                'success' => true,
                'message' => 'Цената е обновена!',
                'new_subtotal_price' => $newSubtotalPrice,
                'new_subtotal_profit' => $newSubtotalProfit,
                'profit_percent_item' => $costPrice > 0 ? (($newSalePrice - $costPrice) / $costPrice) * 100 : 0,
                'total_price' => $totalPrice,
                'total_profit' => $totalProfit,
                'profit_percent' => $profitPercent
            ]);
            
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        
        exit;
    }
    
    // ADD ITEM (labels only for v3.0 simplified)
    if ($action === 'add_item') {
        $labelId = (int)post('label_id');
        $quantity = (int)post('quantity');
        
        try {
            $db->beginTransaction();
            
            // Get label data
            $label = $db->prepare("
                SELECT l.*, lt.name AS template_name, lt.has_print,
                       m.name AS material_name
                FROM labels l
                JOIN label_templates lt ON lt.id = l.template_id
                JOIN material_categories m ON m.id = lt.material_category_id
                WHERE l.id = ? AND l.status = 'available'
            ");
            $label->execute([$labelId]);
            $labelData = $label->fetch();
            
            if (!$labelData) {
                throw new Exception('Етикетът не е намерен или не е наличен!');
            }
            
            if ($labelData['quantity'] < $quantity) {
                throw new Exception('Недостатъчно количество! Налично: ' . $labelData['quantity'] . ' бр.');
            }
            
            // Get next position
            $maxPos = $db->prepare("SELECT MAX(position) AS max_pos FROM sale_items WHERE sale_id = ?");
            $maxPos->execute([$saleId]);
            $maxPosData = $maxPos->fetch();
            $nextPosition = ($maxPosData['max_pos'] ?? 0) + 1;
            
            // Calculate prices
            $costPrice = ($labelData['price_per_1000'] ?? 0) / 1000;
            $salePrice = $labelData['last_price'] ?? ($costPrice > 0 ? $costPrice * 1.5 : 0.01); // Default margin 50%
            
            $subtotalCost = $quantity * $costPrice;
            $subtotalPrice = $quantity * $salePrice;
            $subtotalProfit = $subtotalPrice - $subtotalCost;
            
            // Create description
            $description = $labelData['template_name'];
            
            // Insert sale_item
            $stmt = $db->prepare("
                INSERT INTO sale_items 
                (sale_id, position, item_type, description, quantity, unit,
                 cost_price, sale_price, subtotal_cost, subtotal_price, subtotal_profit,
                 has_print, ribbon_id, ribbon_meters, ribbon_cost, roll_meters)
                VALUES (?, ?, 'labels', ?, ?, 'бр', ?, ?, ?, ?, ?, 0, NULL, NULL, NULL, NULL)
            ");
            $stmt->execute([
                $saleId, $nextPosition, $description, $quantity,
                $costPrice, $salePrice, $subtotalCost, $subtotalPrice, $subtotalProfit
            ]);
            $saleItemId = $db->lastInsertId();
            
            // Insert sale_item_batches (single batch for simplicity)
            $db->prepare("
                INSERT INTO sale_item_batches 
                (sale_item_id, label_id, quantity, cost_per_1000, subtotal_cost)
                VALUES (?, ?, ?, ?, ?)
            ")->execute([$saleItemId, $labelId, $quantity, ($labelData['price_per_1000'] ?? 0), $subtotalCost]);
            
            // Update labels stock
            $db->prepare("UPDATE labels SET quantity = quantity - ? WHERE id = ?")
              ->execute([$quantity, $labelId]);
            
            $db->prepare("UPDATE labels SET status = 'sold' WHERE id = ? AND quantity = 0")
              ->execute([$labelId]);
            
            // Recalculate sale totals
            $totals = $db->prepare("
                SELECT 
                    SUM(subtotal_cost) AS total_cost,
                    SUM(subtotal_price) AS total_price,
                    SUM(subtotal_profit) AS total_profit
                FROM sale_items
                WHERE sale_id = ?
            ");
            $totals->execute([$saleId]);
            $totalsData = $totals->fetch();
            
            $totalCost = (float)$totalsData['total_cost'];
            $totalPrice = (float)$totalsData['total_price'];
            $totalProfit = (float)$totalsData['total_profit'];
            $profitPercent = $totalCost > 0 ? ($totalProfit / $totalCost) * 100 : 0;
            
            $db->prepare("
                UPDATE sales 
                SET total_cost = ?, total_price = ?, total_profit = ?, profit_percent = ?
                WHERE id = ?
            ")->execute([$totalCost, $totalPrice, $totalProfit, $profitPercent, $saleId]);
            
            $db->commit();
            
            echo json_encode([
                'success' => true,
                'message' => 'Етикетът е добавен успешно!',
                'total_price' => $totalPrice,
                'total_profit' => $totalProfit,
                'profit_percent' => $profitPercent,
                'items_count' => $db->query("SELECT COUNT(*) FROM sale_items WHERE sale_id = $saleId")->fetchColumn()
            ]);
            
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        
        exit;
    }
    
    // ADD RIBBON (whole ribbons for sale)
    if ($action === 'add_ribbon') {
        $ribbonId = (int)post('ribbon_id');
        $quantity = (int)post('quantity'); // Number of whole ribbons
        
        try {
            $db->beginTransaction();
            
            // Get ribbon data
            $ribbon = $db->prepare("
                SELECT r.*, rt.name AS ribbon_name
                FROM ribbons r
                LEFT JOIN ribbon_types rt ON rt.id = r.ribbon_type_id
                WHERE r.id = ?
            ");
            $ribbon->execute([$ribbonId]);
            $ribbonData = $ribbon->fetch();
            
            if (!$ribbonData) {
                throw new Exception('Лентата не е намерена!');
            }
            
            if ($ribbonData['quantity'] < $quantity) {
                throw new Exception('Недостатъчно количество! Налично: ' . $ribbonData['quantity'] . ' бр.');
            }
            
            // Get next position
            $maxPos = $db->prepare("SELECT MAX(position) AS max_pos FROM sale_items WHERE sale_id = ?");
            $maxPos->execute([$saleId]);
            $nextPosition = ($maxPos->fetch()['max_pos'] ?? 0) + 1;
            
            // Calculate prices
            $lengthPerPiece = (float)$ribbonData['length_per_piece'];
            $width = (float)$ribbonData['width'] / 1000; // mm to meters
            $pricePerSqm = (float)$ribbonData['price_per_sqm'];
            $totalMeters = $quantity * $lengthPerPiece;
            
            // Calculate cost per piece: width(m) * length(m) * price_per_sqm
            $costPrice = $width * $lengthPerPiece * $pricePerSqm;
            $salePrice = $costPrice * 1.3; // 30% margin default
            
            $subtotalCost = $quantity * $costPrice;
            $subtotalPrice = $quantity * $salePrice;
            $subtotalProfit = $subtotalPrice - $subtotalCost;
            
            // Create description
            $description = $ribbonData['code'] . ' (' . $lengthPerPiece . ' м/ролка)';
            
            // Insert sale_item
            $stmt = $db->prepare("
                INSERT INTO sale_items 
                (sale_id, position, item_type, description, quantity, unit,
                 cost_price, sale_price, subtotal_cost, subtotal_price, subtotal_profit,
                 has_print, ribbon_id, ribbon_meters, ribbon_cost, roll_meters)
                VALUES (?, ?, 'ribbon', ?, ?, 'бр', ?, ?, ?, ?, ?, 0, NULL, NULL, NULL, NULL)
            ");
            $stmt->execute([
                $saleId, $nextPosition, $description, $quantity,
                $costPrice, $salePrice, $subtotalCost, $subtotalPrice, $subtotalProfit
            ]);
            $saleItemId = $db->lastInsertId();
            
            // Save ribbon reference
            $db->prepare("INSERT INTO sale_item_details (sale_item_id, ribbon_id) VALUES (?, ?)")
              ->execute([$saleItemId, $ribbonId]);
            
            // Update ribbon stock
            $db->prepare("UPDATE ribbons SET quantity = quantity - ?, remaining_length = remaining_length - ? WHERE id = ?")
              ->execute([$quantity, $totalMeters, $ribbonId]);
            
            // Recalculate totals
            $totals = $db->prepare("
                SELECT SUM(subtotal_cost) AS total_cost, SUM(subtotal_price) AS total_price, SUM(subtotal_profit) AS total_profit
                FROM sale_items WHERE sale_id = ?
            ");
            $totals->execute([$saleId]);
            $totalsData = $totals->fetch();
            
            $totalCost = (float)$totalsData['total_cost'];
            $totalPrice = (float)$totalsData['total_price'];
            $totalProfit = (float)$totalsData['total_profit'];
            $profitPercent = $totalCost > 0 ? ($totalProfit / $totalCost) * 100 : 0;
            
            $db->prepare("UPDATE sales SET total_cost = ?, total_price = ?, total_profit = ?, profit_percent = ? WHERE id = ?")
              ->execute([$totalCost, $totalPrice, $totalProfit, $profitPercent, $saleId]);
            
            $db->commit();
            
            echo json_encode([
                'success' => true,
                'message' => 'Лентата е добавена успешно!',
                'total_price' => $totalPrice,
                'total_profit' => $totalProfit,
                'profit_percent' => $profitPercent
            ]);
            
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        
        exit;
    }
    
    // ADD PRODUCT
    if ($action === 'add_product') {
        $productId = (int)post('product_id');
        $quantity = (float)post('quantity');
        
        try {
            $db->beginTransaction();
            
            // Get product data
            $product = $db->prepare("SELECT * FROM products WHERE id = ?");
            $product->execute([$productId]);
            $productData = $product->fetch();
            
            if (!$productData) {
                throw new Exception('Продуктът не е намерен!');
            }
            
            if ($productData['stock_quantity'] < $quantity) {
                throw new Exception('Недостатъчно количество! Налично: ' . $productData['stock_quantity']);
            }
            
            // Get next position
            $maxPos = $db->prepare("SELECT MAX(position) AS max_pos FROM sale_items WHERE sale_id = ?");
            $maxPos->execute([$saleId]);
            $nextPosition = ($maxPos->fetch()['max_pos'] ?? 0) + 1;
            
            // Calculate prices
            $costPrice = (float)($productData['cost_price'] ?? 0);
            $salePrice = (float)($productData['price_per_unit'] ?? 0);
            
            // If no sale price, add 50% margin to cost
            if ($salePrice == 0 && $costPrice > 0) {
                $salePrice = $costPrice * 1.5;
            }
            
            $subtotalCost = $quantity * $costPrice;
            $subtotalPrice = $quantity * $salePrice;
            $subtotalProfit = $subtotalPrice - $subtotalCost;
            
            // Insert sale_item
            $stmt = $db->prepare("
                INSERT INTO sale_items 
                (sale_id, position, item_type, description, quantity, unit,
                 cost_price, sale_price, subtotal_cost, subtotal_price, subtotal_profit,
                 has_print, ribbon_id, ribbon_meters, ribbon_cost, roll_meters)
                VALUES (?, ?, 'product', ?, ?, 'бр', ?, ?, ?, ?, ?, 0, NULL, NULL, NULL, NULL)
            ");
            $stmt->execute([
                $saleId, $nextPosition, $productData['name'], $quantity,
                $costPrice, $salePrice, $subtotalCost, $subtotalPrice, $subtotalProfit
            ]);
            $saleItemId = $db->lastInsertId();
            
            // Save product reference
            $db->prepare("INSERT INTO sale_item_details (sale_item_id, product_id) VALUES (?, ?)")
              ->execute([$saleItemId, $productId]);
            
            // Update product stock
            $db->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?")
              ->execute([$quantity, $productId]);
            
            // Recalculate totals
            $totals = $db->prepare("
                SELECT SUM(subtotal_cost) AS total_cost, SUM(subtotal_price) AS total_price, SUM(subtotal_profit) AS total_profit
                FROM sale_items WHERE sale_id = ?
            ");
            $totals->execute([$saleId]);
            $totalsData = $totals->fetch();
            
            $totalCost = (float)$totalsData['total_cost'];
            $totalPrice = (float)$totalsData['total_price'];
            $totalProfit = (float)$totalsData['total_profit'];
            $profitPercent = $totalCost > 0 ? ($totalProfit / $totalCost) * 100 : 0;
            
            $db->prepare("UPDATE sales SET total_cost = ?, total_price = ?, total_profit = ?, profit_percent = ? WHERE id = ?")
              ->execute([$totalCost, $totalPrice, $totalProfit, $profitPercent, $saleId]);
            
            $db->commit();
            
            echo json_encode([
                'success' => true,
                'message' => 'Продуктът е добавен успешно!',
                'total_price' => $totalPrice,
                'total_profit' => $totalProfit,
                'profit_percent' => $profitPercent
            ]);
            
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        
        exit;
    }
    
    // ADD ROLL (material by meters)
    if ($action === 'add_roll') {
        $rollId = (int)post('roll_id');
        $meters = (float)post('meters');
        
        try {
            $db->beginTransaction();
            
            // Get roll data
            $roll = $db->prepare("
                SELECT r.*, m.name AS material_name
                FROM rolls r
                JOIN raw_materials m ON m.id = r.material_id
                WHERE r.id = ?
            ");
            $roll->execute([$rollId]);
            $rollData = $roll->fetch();
            
            if (!$rollData) {
                throw new Exception('Рулонът не е намерен!');
            }
            
            if ($rollData['remaining_length'] < $meters) {
                throw new Exception('Недостатъчно количество! Налично: ' . $rollData['remaining_length'] . ' м');
            }
            
            // Get next position
            $maxPos = $db->prepare("SELECT MAX(position) AS max_pos FROM sale_items WHERE sale_id = ?");
            $maxPos->execute([$saleId]);
            $nextPosition = ($maxPos->fetch()['max_pos'] ?? 0) + 1;
            
            // Calculate prices
            $costPrice = (float)$rollData['price_per_meter'];
            $salePrice = $costPrice * 1.3; // 30% margin default
            
            $subtotalCost = $meters * $costPrice;
            $subtotalPrice = $meters * $salePrice;
            $subtotalProfit = $subtotalPrice - $subtotalCost;
            
            // Create description
            $description = $rollData['material_name'] . ' (рулон)';
            
            // Insert sale_item
            $stmt = $db->prepare("
                INSERT INTO sale_items 
                (sale_id, position, item_type, description, quantity, unit,
                 cost_price, sale_price, subtotal_cost, subtotal_price, subtotal_profit,
                 has_print, ribbon_id, ribbon_meters, ribbon_cost, roll_meters)
                VALUES (?, ?, 'roll', ?, ?, 'м', ?, ?, ?, ?, ?, 0, NULL, NULL, NULL, ?)
            ");
            $stmt->execute([
                $saleId, $nextPosition, $description, $meters,
                $costPrice, $salePrice, $subtotalCost, $subtotalPrice, $subtotalProfit, $meters
            ]);
            $saleItemId = $db->lastInsertId();
            
            // Save roll reference
            $db->prepare("INSERT INTO sale_item_details (sale_item_id, roll_id) VALUES (?, ?)")
              ->execute([$saleItemId, $rollId]);
            
            // Update roll stock
            $db->prepare("UPDATE rolls SET remaining_length = remaining_length - ? WHERE id = ?")
              ->execute([$meters, $rollId]);
            
            // Recalculate totals
            $totals = $db->prepare("
                SELECT SUM(subtotal_cost) AS total_cost, SUM(subtotal_price) AS total_price, SUM(subtotal_profit) AS total_profit
                FROM sale_items WHERE sale_id = ?
            ");
            $totals->execute([$saleId]);
            $totalsData = $totals->fetch();
            
            $totalCost = (float)$totalsData['total_cost'];
            $totalPrice = (float)$totalsData['total_price'];
            $totalProfit = (float)$totalsData['total_profit'];
            $profitPercent = $totalCost > 0 ? ($totalProfit / $totalCost) * 100 : 0;
            
            $db->prepare("UPDATE sales SET total_cost = ?, total_price = ?, total_profit = ?, profit_percent = ? WHERE id = ?")
              ->execute([$totalCost, $totalPrice, $totalProfit, $profitPercent, $saleId]);
            
            $db->commit();
            
            echo json_encode([
                'success' => true,
                'message' => 'Рулонът е добавен успешно!',
                'total_price' => $totalPrice,
                'total_profit' => $totalProfit,
                'profit_percent' => $profitPercent
            ]);
            
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        
        exit;
    }
}

// ========== REGULAR POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    // UPDATE основни данни
    if ($action === 'update') {
        $clientId = (int)post('client_id');
        $status = post('status');
        $notes = post('notes', '');
        
        $errors = validateRequired(['client_id' => 'Клиент', 'status' => 'Статус'], $_POST);
        
        if (empty($errors)) {
            $stmt = $db->prepare("
                UPDATE sales 
                SET client_id = ?, status = ?, notes = ?
                WHERE id = ?
            ");
            $stmt->execute([$clientId, $status, $notes, $saleId]);
            
            setFlash('success', 'Продажбата е актуализирана!');
            redirect('sales_edit.php?id=' . $saleId);
        }
    }
    
    // DELETE позиция
    if ($action === 'delete_item') {
        $itemId = (int)post('item_id');
        
        try {
            $db->beginTransaction();
            
            // Get item data
            $item = $db->prepare("SELECT * FROM sale_items WHERE id = ? AND sale_id = ?");
            $item->execute([$itemId, $saleId]);
            $itemData = $item->fetch();
            
            if ($itemData) {
                $itemType = $itemData['item_type'];
                $quantity = (float)$itemData['quantity'];
                
                // Възстановяване на склада
                if ($itemType === 'labels') {
                    $batches = $db->prepare("SELECT * FROM sale_item_batches WHERE sale_item_id = ?");
                    $batches->execute([$itemId]);
                    
                    foreach ($batches->fetchAll() as $batch) {
                        $db->prepare("UPDATE labels SET quantity = quantity + ? WHERE id = ?")
                          ->execute([$batch['quantity'], $batch['label_id']]);
                        
                        $db->prepare("UPDATE labels SET status = 'available' WHERE id = ? AND quantity > 0")
                          ->execute([$batch['label_id']]);
                    }
                    
                    if ($itemData['has_print'] && $itemData['ribbon_id'] && $itemData['ribbon_meters']) {
                        $ribbonMeters = (float)$itemData['ribbon_meters'];
                        
                        $db->prepare("UPDATE ribbons SET remaining_length = remaining_length + ? WHERE id = ?")
                          ->execute([$ribbonMeters, $itemData['ribbon_id']]);
                        
                        $ribbon = $db->prepare("SELECT length_per_piece, remaining_length FROM ribbons WHERE id = ?");
                        $ribbon->execute([$itemData['ribbon_id']]);
                        $ribbonData = $ribbon->fetch();
                        
                        if ($ribbonData && $ribbonData['length_per_piece'] > 0) {
                            $wholeRibbons = floor($ribbonData['remaining_length'] / $ribbonData['length_per_piece']);
                            $db->prepare("UPDATE ribbons SET quantity = ? WHERE id = ?")
                              ->execute([$wholeRibbons, $itemData['ribbon_id']]);
                        }
                    }
                    
                    $db->prepare("DELETE FROM sale_item_batches WHERE sale_item_id = ?")->execute([$itemId]);
                    
                } elseif ($itemType === 'ribbon') {
                    $details = $db->prepare("SELECT ribbon_id FROM sale_item_details WHERE sale_item_id = ?");
                    $details->execute([$itemId]);
                    $detail = $details->fetch();
                    
                    if ($detail) {
                        $qtyPieces = (int)$quantity;
                        
                        $ribbon = $db->prepare("SELECT length_per_piece FROM ribbons WHERE id = ?");
                        $ribbon->execute([$detail['ribbon_id']]);
                        $ribbonData = $ribbon->fetch();
                        
                        if ($ribbonData) {
                            $totalMeters = $qtyPieces * $ribbonData['length_per_piece'];
                            
                            $db->prepare("UPDATE ribbons SET quantity = quantity + ?, remaining_length = remaining_length + ? WHERE id = ?")
                              ->execute([$qtyPieces, $totalMeters, $detail['ribbon_id']]);
                        }
                    }
                    
                } elseif ($itemType === 'product') {
                    $details = $db->prepare("SELECT product_id FROM sale_item_details WHERE sale_item_id = ?");
                    $details->execute([$itemId]);
                    $detail = $details->fetch();
                    
                    if ($detail) {
                        $db->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?")
                          ->execute([$quantity, $detail['product_id']]);
                    }
                    
                } elseif ($itemType === 'roll') {
                    $details = $db->prepare("SELECT roll_id FROM sale_item_details WHERE sale_item_id = ?");
                    $details->execute([$itemId]);
                    $detail = $details->fetch();
                    
                    if ($detail) {
                        $rollMeters = (float)$itemData['roll_meters'];
                        
                        $db->prepare("UPDATE rolls SET remaining_length = remaining_length + ? WHERE id = ?")
                          ->execute([$rollMeters, $detail['roll_id']]);
                    }
                }
                
                $db->prepare("DELETE FROM sale_item_details WHERE sale_item_id = ?")->execute([$itemId]);
                $db->prepare("DELETE FROM sale_items WHERE id = ?")->execute([$itemId]);
                
                // Recalculate totals
                $totals = $db->prepare("
                    SELECT 
                        SUM(subtotal_cost) AS total_cost,
                        SUM(subtotal_price) AS total_price,
                        SUM(subtotal_profit) AS total_profit
                    FROM sale_items
                    WHERE sale_id = ?
                ");
                $totals->execute([$saleId]);
                $totalsData = $totals->fetch();
                
                $totalCost = (float)$totalsData['total_cost'];
                $totalPrice = (float)$totalsData['total_price'];
                $totalProfit = (float)$totalsData['total_profit'];
                $profitPercent = $totalCost > 0 ? ($totalProfit / $totalCost) * 100 : 0;
                
                $db->prepare("
                    UPDATE sales 
                    SET total_cost = ?, total_price = ?, total_profit = ?, profit_percent = ?
                    WHERE id = ?
                ")->execute([$totalCost, $totalPrice, $totalProfit, $profitPercent, $saleId]);
                
                $db->commit();
                
                setFlash('success', 'Позицията е изтрита и артикулът е възстановен в склада!');
            } else {
                $db->rollBack();
                setFlash('danger', 'Позицията не е намерена!');
            }
            
        } catch (Exception $e) {
            $db->rollBack();
            setFlash('danger', 'Грешка при изтриване: ' . $e->getMessage());
        }
        
        redirect('sales_edit.php?id=' . $saleId);
    }
}

// GET sale items
$items = $db->prepare("
    SELECT si.*, 
           r.code AS ribbon_code
    FROM sale_items si
    LEFT JOIN ribbons r ON r.id = si.ribbon_id
    WHERE si.sale_id = ?
    ORDER BY si.position
");
$items->execute([$saleId]);
$saleItems = $items->fetchAll();

// GET clients for dropdown
$clients = $db->query("SELECT * FROM clients ORDER BY name")->fetchAll();

// GET available labels for adding new items
$availableLabels = $db->query("
    SELECT l.*, 
           lt.name AS template_name,
           m.name AS material_name
    FROM labels l
    JOIN label_templates lt ON lt.id = l.template_id
    JOIN material_categories m ON m.id = lt.material_category_id
    WHERE l.status = 'available' AND l.quantity > 0
    ORDER BY l.created_at DESC
")->fetchAll();

// GET available ribbons (full rolls for sale)
$availableRibbons = $db->query("
    SELECT r.*, 
           rt.name AS ribbon_name
    FROM ribbons r
    LEFT JOIN ribbon_types rt ON rt.id = r.ribbon_type_id
    WHERE r.quantity > 0 AND r.status = 'available'
    ORDER BY r.code
")->fetchAll();

// GET available products
$availableProducts = $db->query("
    SELECT p.*
    FROM products p
    WHERE p.stock_quantity > 0
    ORDER BY p.name
")->fetchAll();

// GET available rolls
$availableRolls = $db->query("
    SELECT r.*,
           m.name AS material_name
    FROM rolls r
    JOIN raw_materials m ON m.id = r.material_id
    WHERE r.remaining_length > 0
    ORDER BY m.name, r.created_at DESC
")->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-pencil"></i> <?= $pageTitle ?></h1>
        <p class="text-muted">Пълна редакция - промяна на всичко</p>
    </div>
    <a href="sales.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Назад
    </a>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger">
    <ul class="mb-0">
        <?php foreach ($errors as $error): ?>
            <li><?= e($error) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<!-- ОСНОВНИ ДАННИ -->
<div class="card mb-4">
    <div class="card-header bg-primary text-white">
        <i class="bi bi-info-circle me-2"></i>Основни данни
    </div>
    <div class="card-body">
        <form method="POST">
            <input type="hidden" name="action" value="update">
            
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Номер продажба</label>
                    <input type="text" class="form-control" value="<?= e($sale['sale_number']) ?>" disabled>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Клиент <span class="text-danger">*</span></label>
                    <select name="client_id" class="form-select" required>
                        <option value="">-- Избери --</option>
                        <?php foreach ($clients as $client): ?>
                            <option value="<?= $client['id'] ?>" <?= $sale['client_id'] == $client['id'] ? 'selected' : '' ?>>
                                <?= e($client['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Статус <span class="text-danger">*</span></label>
                    <select name="status" class="form-select" required>
                        <option value="draft" <?= $sale['status'] === 'draft' ? 'selected' : '' ?>>Чернова</option>
                        <option value="confirmed" <?= $sale['status'] === 'confirmed' ? 'selected' : '' ?>>Потвърдена</option>
                        <option value="invoiced" <?= $sale['status'] === 'invoiced' ? 'selected' : '' ?>>Фактурирана</option>
                        <option value="cancelled" <?= $sale['status'] === 'cancelled' ? 'selected' : '' ?>>Отказана</option>
                    </select>
                </div>
                
                <div class="col-12">
                    <label class="form-label">Забележки</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($sale['notes']) ?></textarea>
                </div>
                
                <div class="col-12">
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-lg me-1"></i>Запази промените
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ПОЗИЦИИ -->
<div class="card mb-4">
    <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
        <span><i class="bi bi-list-ul me-2"></i>Позиции (<span id="itemsCount"><?= count($saleItems) ?></span>)</span>
        <span id="totals">
            Общо: <strong id="totalPrice"><?= number_format($sale['total_price'], 2) ?> €</strong> |
            Печалба: <strong id="totalProfit"><?= number_format($sale['total_profit'], 2) ?> €</strong> 
            (<span id="profitPercent"><?= number_format($sale['profit_percent'], 1) ?></span>%)
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0" id="itemsTable">
            <thead class="table-light">
                <tr>
                    <th width="60">#</th>
                    <th>Тип</th>
                    <th>Описание</th>
                    <th class="text-end" width="120">Кол-во</th>
                    <th class="text-end" width="120">Цена €</th>
                    <th class="text-end" width="120">Общо €</th>
                    <th class="text-end" width="100">Печалба</th>
                    <th width="150"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($saleItems)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        Няма добавени позиции
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($saleItems as $item): ?>
                <tr data-item-id="<?= $item['id'] ?>">
                    <td><?= $item['position'] ?></td>
                    <td>
                        <?php
                        $typeLabels = [
                            'labels' => '<span class="badge bg-primary">Етикети</span>',
                            'ribbon' => '<span class="badge bg-warning">Лента</span>',
                            'product' => '<span class="badge bg-success">Продукт</span>',
                            'roll' => '<span class="badge bg-info">Рулон</span>'
                        ];
                        echo $typeLabels[$item['item_type']] ?? $item['item_type'];
                        ?>
                    </td>
                    <td>
                        <?= e($item['description']) ?>
                        <?php if ($item['has_print'] && $item['ribbon_code']): ?>
                        <br><small class="text-primary">
                            <i class="bi bi-printer me-1"></i>
                            Лента: <?= e($item['ribbon_code']) ?> (<?= number_format($item['ribbon_meters'], 2) ?> м)
                        </small>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <span class="item-quantity"><?= number_format($item['quantity'], 0) ?></span> 
                        <?= e($item['unit']) ?>
                        <button class="btn btn-sm btn-outline-primary edit-quantity-btn ms-1" 
                                data-item-id="<?= $item['id'] ?>"
                                data-current-qty="<?= $item['quantity'] ?>"
                                data-unit="<?= e($item['unit']) ?>"
                                title="Промени количество">
                            <i class="bi bi-pencil"></i>
                        </button>
                    </td>
                    <td class="text-end">
                        <div class="input-group input-group-sm">
                            <input type="number" 
                                   class="form-control text-end sale-price-input" 
                                   data-item-id="<?= $item['id'] ?>"
                                   value="<?= number_format($item['sale_price'], 4, '.', '') ?>" 
                                   step="0.0001"
                                   style="max-width: 100px;">
                            <span class="input-group-text">€</span>
                        </div>
                        <small class="text-muted">Себ: <?= number_format($item['cost_price'], 4) ?> €</small>
                    </td>
                    <td class="text-end">
                        <strong class="item-subtotal-price"><?= number_format($item['subtotal_price'], 2) ?> €</strong>
                        <br><small class="text-muted">Себ: <span class="item-subtotal-cost"><?= number_format($item['subtotal_cost'], 2) ?></span> €</small>
                    </td>
                    <td class="text-end">
                        <strong class="text-success item-subtotal-profit"><?= number_format($item['subtotal_profit'], 2) ?> €</strong>
                        <br><small class="text-muted item-profit-percent">
                            <?php
                            $profitPercent = $item['subtotal_cost'] > 0 ? ($item['subtotal_profit'] / $item['subtotal_cost']) * 100 : 0;
                            echo number_format($profitPercent, 1);
                            ?>%
                        </small>
                    </td>
                    <td class="text-end">
                        <form method="POST" class="d-inline" 
                              onsubmit="return confirm('Сигурни ли сте?\n\nАртикулът ще бъде възстановен в склада!\n<?php if ($item['has_print'] && $item['ribbon_code']): ?>Лентата също ще бъде възстановена!<?php endif; ?>')">
                            <input type="hidden" name="action" value="delete_item">
                            <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Изтрий">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ДОБАВЯНЕ НА НОВИ ПОЗИЦИИ -->
<div class="card mb-4">
    <div class="card-header bg-success text-white">
        <i class="bi bi-plus-circle me-2"></i>Добавяне на нови позиции
    </div>
    <div class="card-body">
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addLabelModal">
                <i class="bi bi-tag me-1"></i>Добави етикет
            </button>
            <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#addRibbonModal">
                <i class="bi bi-circle me-1"></i>Добави лента
            </button>
            <button type="button" class="btn btn-info" data-bs-toggle="modal" data-bs-target="#addProductModal">
                <i class="bi bi-box me-1"></i>Добави продукт
            </button>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addRollModal">
                <i class="bi bi-arrow-repeat me-1"></i>Добави рулон
            </button>
        </div>
        
        <p class="text-muted mt-3 mb-0">
            <small>
                <strong>v3.1 Пълна версия включва:</strong><br>
                • ✅ Добавяне на етикети от склада<br>
                • ✅ Добавяне на ленти (цели ролки)<br>
                • ✅ Добавяне на продукти (картони, хартии и т.н.)<br>
                • ✅ Добавяне на рулони (материали на метри)<br>
                • ✅ Автоматично изчисляване на цени
            </small>
        </p>
    </div>
</div>

<!-- MODAL ЗА ДОБАВЯНЕ НА ЕТИКЕТ -->
<div class="modal fade" id="addLabelModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i>Добавяне на етикет</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Търсене:</label>
                    <input type="text" class="form-control" id="labelSearch" placeholder="Търси по име, размер, материал...">
                </div>
                
                <div class="mb-3" style="max-height: 400px; overflow-y: auto;">
                    <div class="list-group" id="labelsList">
                        <?php if (empty($availableLabels)): ?>
                        <div class="alert alert-warning">
                            Няма налични етикети в склада!
                        </div>
                        <?php else: ?>
                        <?php foreach ($availableLabels as $label): ?>
                        <label class="list-group-item list-group-item-action label-item" data-label-id="<?= $label['id'] ?>">
                            <div class="d-flex w-100 justify-content-between align-items-start">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="selected_label" value="<?= $label['id'] ?>"
                                           data-cost="<?= isset($label['price_per_1000']) ? ($label['price_per_1000'] / 1000) : 0 ?>"
                                           data-price="<?= $label['last_price'] ?? 0.01 ?>"
                                           data-quantity="<?= $label['quantity'] ?>"
                                           data-name="<?= e($label['template_name']) ?>">
                                    <label class="form-check-label">
                                        <strong><?= e($label['template_name']) ?></strong><br>
                                        <small class="text-muted">
                                            Материал: <?= e($label['material_name']) ?> | 
                                            Налично: <?= number_format($label['quantity'], 0) ?> бр. | 
                                            Цена: <?= number_format($label['last_price'] ?? 0.01, 4) ?> €/бр
                                        </small>
                                    </label>
                                </div>
                            </div>
                        </label>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Количество: <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" id="newLabelQuantity" placeholder="Въведи количество" min="1" step="1">
                    <small class="text-muted" id="availableQty"></small>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Продажна цена (€/бр):</label>
                    <input type="number" class="form-control" id="newLabelPrice" placeholder="Автоматично" step="0.0001">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отказ</button>
                <button type="button" class="btn btn-success" id="addLabelBtn">
                    <i class="bi bi-plus-circle me-1"></i>Добави
                </button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL ЗА ДОБАВЯНЕ НА ЛЕНТА -->
<div class="modal fade" id="addRibbonModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="bi bi-circle me-2"></i>Добавяне на лента (цяла ролка)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Търсене:</label>
                    <input type="text" class="form-control" id="ribbonSearch" placeholder="Търси по код...">
                </div>
                
                <div class="mb-3" style="max-height: 300px; overflow-y: auto;">
                    <div class="list-group" id="ribbonsList">
                        <?php if (empty($availableRibbons)): ?>
                        <div class="alert alert-warning">Няма налични ленти в склада!</div>
                        <?php else: ?>
                        <?php foreach ($availableRibbons as $ribbon): ?>
                        <label class="list-group-item list-group-item-action ribbon-item">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="selected_ribbon" value="<?= $ribbon['id'] ?>"
                                       data-quantity="<?= $ribbon['quantity'] ?>"
                                       data-length="<?= $ribbon['length_per_piece'] ?>"
                                       data-code="<?= e($ribbon['code']) ?>">
                                <label class="form-check-label">
                                    <strong><?= e($ribbon['code']) ?></strong><br>
                                    <small class="text-muted">
                                        Налично: <?= $ribbon['quantity'] ?> бр. | 
                                        Дължина: <?= number_format($ribbon['length_per_piece'], 0) ?> м/ролка
                                    </small>
                                </label>
                            </div>
                        </label>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Количество (бр. ролки): <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" id="ribbonQuantity" min="1" step="1">
                    <small class="text-muted" id="ribbonAvailableQty"></small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отказ</button>
                <button type="button" class="btn btn-warning" id="addRibbonBtn">
                    <i class="bi bi-plus-circle me-1"></i>Добави
                </button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL ЗА ДОБАВЯНЕ НА ПРОДУКТ -->
<div class="modal fade" id="addProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="bi bi-box me-2"></i>Добавяне на продукт</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Търсене:</label>
                    <input type="text" class="form-control" id="productSearch" placeholder="Търси по име...">
                </div>
                
                <div class="mb-3" style="max-height: 300px; overflow-y: auto;">
                    <div class="list-group" id="productsList">
                        <?php if (empty($availableProducts)): ?>
                        <div class="alert alert-warning">Няма налични продукти в склада!</div>
                        <?php else: ?>
                        <?php foreach ($availableProducts as $product): ?>
                        <label class="list-group-item list-group-item-action product-item">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="selected_product" value="<?= $product['id'] ?>"
                                       data-quantity="<?= $product['stock_quantity'] ?>"
                                       data-price="<?= $product['price_per_unit'] ?? 0 ?>"
                                       data-name="<?= e($product['name']) ?>">
                                <label class="form-check-label">
                                    <strong><?= e($product['name']) ?></strong><br>
                                    <small class="text-muted">
                                        Налично: <?= number_format($product['stock_quantity'], 0) ?> бр. | 
                                        Цена: <?= number_format($product['price_per_unit'] ?? 0, 2) ?> €
                                    </small>
                                </label>
                            </div>
                        </label>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Количество: <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" id="productQuantity" min="0.01" step="0.01">
                    <small class="text-muted" id="productAvailableQty"></small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отказ</button>
                <button type="button" class="btn btn-info" id="addProductBtn">
                    <i class="bi bi-plus-circle me-1"></i>Добави
                </button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL ЗА ДОБАВЯНЕ НА РУЛОН -->
<div class="modal fade" id="addRollModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-arrow-repeat me-2"></i>Добавяне на рулон (метри)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Търсене:</label>
                    <input type="text" class="form-control" id="rollSearch" placeholder="Търси по материал...">
                </div>
                
                <div class="mb-3" style="max-height: 300px; overflow-y: auto;">
                    <div class="list-group" id="rollsList">
                        <?php if (empty($availableRolls)): ?>
                        <div class="alert alert-warning">Няма налични рулони в склада!</div>
                        <?php else: ?>
                        <?php foreach ($availableRolls as $roll): ?>
                        <label class="list-group-item list-group-item-action roll-item">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="selected_roll" value="<?= $roll['id'] ?>"
                                       data-length="<?= $roll['remaining_length'] ?>"
                                       data-material="<?= e($roll['material_name']) ?>">
                                <label class="form-check-label">
                                    <strong><?= e($roll['material_name']) ?></strong><br>
                                    <small class="text-muted">
                                        Налично: <?= number_format($roll['remaining_length'], 2) ?> м | 
                                        Код: <?= e($roll['code'] ?? 'N/A') ?>
                                    </small>
                                </label>
                            </div>
                        </label>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Метри: <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" id="rollMeters" min="0.01" step="0.01">
                    <small class="text-muted" id="rollAvailableLength"></small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отказ</button>
                <button type="button" class="btn btn-primary" id="addRollBtn">
                    <i class="bi bi-plus-circle me-1"></i>Добави
                </button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL ЗА ПРОМЯНА НА КОЛИЧЕСТВО -->
<div class="modal fade" id="quantityModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-123 me-2"></i>Промяна на количество</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Текущо количество:</label>
                    <input type="text" class="form-control" id="currentQty" disabled>
                </div>
                <div class="mb-3">
                    <label class="form-label">Ново количество: <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" id="newQty" step="1" required>
                </div>
                <div class="alert alert-warning" id="quantityWarning" style="display:none;">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    <span id="warningText"></span>
                </div>
                <div class="alert alert-info" id="quantityInfo" style="display:none;">
                    <i class="bi bi-info-circle me-2"></i>
                    <span id="infoText"></span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отказ</button>
                <button type="button" class="btn btn-primary" id="saveQuantityBtn">
                    <i class="bi bi-check-lg me-1"></i>Запази
                </button>
            </div>
        </div>
    </div>
</div>

<script>
let editingItemId = null;

// ПРОМЯНА НА КОЛИЧЕСТВО
document.querySelectorAll('.edit-quantity-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        editingItemId = this.dataset.itemId;
        const currentQty = this.dataset.currentQty;
        const unit = this.dataset.unit;
        
        document.getElementById('currentQty').value = currentQty + ' ' + unit;
        document.getElementById('newQty').value = currentQty;
        document.getElementById('quantityWarning').style.display = 'none';
        document.getElementById('quantityInfo').style.display = 'none';
        
        new bootstrap.Modal(document.getElementById('quantityModal')).show();
    });
});

// Проверка на ново количество
document.getElementById('newQty').addEventListener('input', function() {
    const currentQty = parseFloat(document.getElementById('currentQty').value);
    const newQty = parseFloat(this.value);
    const difference = newQty - currentQty;
    
    const warningDiv = document.getElementById('quantityWarning');
    const infoDiv = document.getElementById('quantityInfo');
    const warningText = document.getElementById('warningText');
    const infoText = document.getElementById('infoText');
    
    if (difference === 0) {
        warningDiv.style.display = 'none';
        infoDiv.style.display = 'none';
    } else if (difference < 0) {
        // Намаляване
        warningDiv.style.display = 'none';
        infoDiv.style.display = 'block';
        infoText.textContent = 'Ще се върнат ' + Math.abs(difference) + ' бр. в склада';
    } else {
        // Увеличаване
        warningDiv.style.display = 'block';
        infoDiv.style.display = 'none';
        warningText.textContent = 'ВНИМАНИЕ: Увеличаването на количество не е напълно поддържано за етикети. Препоръчваме да изтриете позицията и да добавите нова с правилното количество.';
    }
});

// Запазване на ново количество
document.getElementById('saveQuantityBtn').addEventListener('click', function() {
    const newQty = parseFloat(document.getElementById('newQty').value);
    
    if (!newQty || newQty <= 0) {
        alert('Моля въведете валидно количество!');
        return;
    }
    
    const currentQty = parseFloat(document.getElementById('currentQty').value);
    const difference = newQty - currentQty;
    
    if (difference > 0) {
        if (!confirm('Наистина ли искате да увеличите количеството?\n\nТова може да създаде проблеми със склада за етикети.\n\nПрепоръчваме да изтриете позицията и да добавите нова.')) {
            return;
        }
    }
    
    this.disabled = true;
    this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Запазване...';
    
    fetch('', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: new URLSearchParams({
            action: 'update_quantity',
            item_id: editingItemId,
            quantity: newQty
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            // Update table
            const row = document.querySelector(`tr[data-item-id="${editingItemId}"]`);
            row.querySelector('.item-quantity').textContent = Math.floor(newQty).toLocaleString();
            row.querySelector('.item-subtotal-price').textContent = data.new_subtotal_price.toFixed(2) + ' €';
            row.querySelector('.item-subtotal-cost').textContent = data.new_subtotal_cost.toFixed(2);
            row.querySelector('.item-subtotal-profit').textContent = data.new_subtotal_profit.toFixed(2) + ' €';
            
            const profitPercent = data.new_subtotal_cost > 0 ? (data.new_subtotal_profit / data.new_subtotal_cost) * 100 : 0;
            row.querySelector('.item-profit-percent').textContent = profitPercent.toFixed(1) + '%';
            
            // Update totals
            document.getElementById('totalPrice').textContent = data.total_price.toFixed(2) + ' €';
            document.getElementById('totalProfit').textContent = data.total_profit.toFixed(2) + ' €';
            document.getElementById('profitPercent').textContent = data.profit_percent.toFixed(1);
            
            bootstrap.Modal.getInstance(document.getElementById('quantityModal')).hide();
            
            alert(data.message);
        } else {
            alert('Грешка: ' + data.error);
        }
        
        this.disabled = false;
        this.innerHTML = '<i class="bi bi-check-lg me-1"></i>Запази';
    })
    .catch(err => {
        alert('Грешка при свързване със сървъра!');
        this.disabled = false;
        this.innerHTML = '<i class="bi bi-check-lg me-1"></i>Запази';
    });
});

// ПРОМЯНА НА ЦЕНА (inline)
let priceTimeout = null;
document.querySelectorAll('.sale-price-input').forEach(input => {
    input.addEventListener('input', function() {
        clearTimeout(priceTimeout);
        const itemId = this.dataset.itemId;
        const newPrice = parseFloat(this.value);
        
        if (!newPrice || newPrice <= 0) {
            return;
        }
        
        this.style.borderColor = '#ffc107';
        
        priceTimeout = setTimeout(() => {
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({
                    action: 'update_price',
                    item_id: itemId,
                    sale_price: newPrice
                })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const row = document.querySelector(`tr[data-item-id="${itemId}"]`);
                    row.querySelector('.item-subtotal-price').textContent = data.new_subtotal_price.toFixed(2) + ' €';
                    row.querySelector('.item-subtotal-profit').textContent = data.new_subtotal_profit.toFixed(2) + ' €';
                    row.querySelector('.item-profit-percent').textContent = data.profit_percent_item.toFixed(1) + '%';
                    
                    document.getElementById('totalPrice').textContent = data.total_price.toFixed(2) + ' €';
                    document.getElementById('totalProfit').textContent = data.total_profit.toFixed(2) + ' €';
                    document.getElementById('profitPercent').textContent = data.profit_percent.toFixed(1);
                    
                    this.style.borderColor = '#198754';
                    setTimeout(() => {
                        this.style.borderColor = '';
                    }, 1000);
                } else {
                    alert('Грешка: ' + data.error);
                    this.style.borderColor = '#dc3545';
                }
            });
        }, 1000);
    });
});

// ========== ДОБАВЯНЕ НА ЕТИКЕТИ ==========

// Търсене в modal-а
document.getElementById('labelSearch')?.addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    document.querySelectorAll('.label-item').forEach(item => {
        const text = item.textContent.toLowerCase();
        item.style.display = text.includes(searchTerm) ? '' : 'none';
    });
});

// При избор на етикет
document.querySelectorAll('input[name="selected_label"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const available = this.dataset.quantity;
        const price = this.dataset.price;
        
        document.getElementById('availableQty').textContent = 'Налично: ' + parseInt(available).toLocaleString() + ' бр.';
        document.getElementById('newLabelQuantity').max = available;
        document.getElementById('newLabelPrice').value = parseFloat(price).toFixed(4);
    });
});

// Добавяне на етикет
document.getElementById('addLabelBtn')?.addEventListener('click', function() {
    const selectedLabel = document.querySelector('input[name="selected_label"]:checked');
    
    if (!selectedLabel) {
        alert('Моля изберете етикет!');
        return;
    }
    
    const labelId = selectedLabel.value;
    const quantity = parseInt(document.getElementById('newLabelQuantity').value);
    const price = parseFloat(document.getElementById('newLabelPrice').value);
    const available = parseInt(selectedLabel.dataset.quantity);
    
    if (!quantity || quantity <= 0) {
        alert('Моля въведете валидно количество!');
        return;
    }
    
    if (quantity > available) {
        alert('Недостатъчно количество в склада!\nИскате: ' + quantity + ' бр.\nНалично: ' + available + ' бр.');
        return;
    }
    
    this.disabled = true;
    this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Добавяне...';
    
    fetch('', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: new URLSearchParams({
            action: 'add_item',
            label_id: labelId,
            quantity: quantity
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert(data.message + '\n\nСтраницата ще се презареди за да покаже новия етикет.');
            window.location.reload();
        } else {
            alert('Грешка: ' + data.error);
            this.disabled = false;
            this.innerHTML = '<i class="bi bi-plus-circle me-1"></i>Добави';
        }
    })
    .catch(err => {
        alert('Грешка при свързване със сървъра!');
        this.disabled = false;
        this.innerHTML = '<i class="bi bi-plus-circle me-1"></i>Добави';
    });\n});

// ========== ДОБАВЯНЕ НА ЛЕНТА ==========

// Търсене в ribbon modal
document.getElementById('ribbonSearch')?.addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    document.querySelectorAll('.ribbon-item').forEach(item => {
        const text = item.textContent.toLowerCase();
        item.style.display = text.includes(searchTerm) ? '' : 'none';
    });
});

// При избор на лента
document.querySelectorAll('input[name="selected_ribbon"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const available = this.dataset.quantity;
        const length = this.dataset.length;
        document.getElementById('ribbonAvailableQty').textContent = 'Налично: ' + available + ' бр. (' + parseFloat(length).toFixed(0) + ' м/ролка)';
        document.getElementById('ribbonQuantity').max = available;
    });
});

// Добавяне на лента
document.getElementById('addRibbonBtn')?.addEventListener('click', function() {
    const selected = document.querySelector('input[name="selected_ribbon"]:checked');
    if (!selected) {
        alert('Моля изберете лента!');
        return;
    }
    
    const ribbonId = selected.value;
    const quantity = parseInt(document.getElementById('ribbonQuantity').value);
    const available = parseInt(selected.dataset.quantity);
    
    if (!quantity || quantity <= 0) {
        alert('Моля въведете валидно количество!');
        return;
    }
    
    if (quantity > available) {
        alert('Недостатъчно количество в склада!\\nИскате: ' + quantity + ' бр.\\nНалично: ' + available + ' бр.');
        return;
    }
    
    this.disabled = true;
    this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Добавяне...';
    
    fetch('', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: new URLSearchParams({
            action: 'add_ribbon',
            ribbon_id: ribbonId,
            quantity: quantity
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert(data.message + '\\n\\nСтраницата ще се презареди.');
            window.location.reload();
        } else {
            alert('Грешка: ' + data.error);
            this.disabled = false;
            this.innerHTML = '<i class="bi bi-plus-circle me-1"></i>Добави';
        }
    })
    .catch(err => {
        alert('Грешка при свързване със сървъра!');
        this.disabled = false;
        this.innerHTML = '<i class="bi bi-plus-circle me-1"></i>Добави';
    });
});

// ========== ДОБАВЯНЕ НА ПРОДУКТ ==========

// Търсене в product modal
document.getElementById('productSearch')?.addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    document.querySelectorAll('.product-item').forEach(item => {
        const text = item.textContent.toLowerCase();
        item.style.display = text.includes(searchTerm) ? '' : 'none';
    });
});

// При избор на продукт
document.querySelectorAll('input[name="selected_product"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const available = this.dataset.quantity;
        document.getElementById('productAvailableQty').textContent = 'Налично: ' + parseFloat(available).toFixed(0) + ' бр.';
        document.getElementById('productQuantity').max = available;
    });
});

// Добавяне на продукт
document.getElementById('addProductBtn')?.addEventListener('click', function() {
    const selected = document.querySelector('input[name="selected_product"]:checked');
    if (!selected) {
        alert('Моля изберете продукт!');
        return;
    }
    
    const productId = selected.value;
    const quantity = parseFloat(document.getElementById('productQuantity').value);
    const available = parseFloat(selected.dataset.quantity);
    
    if (!quantity || quantity <= 0) {
        alert('Моля въведете валидно количество!');
        return;
    }
    
    if (quantity > available) {
        alert('Недостатъчно количество в склада!\\nИскате: ' + quantity + '\\nНалично: ' + available);
        return;
    }
    
    this.disabled = true;
    this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Добавяне...';
    
    fetch('', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: new URLSearchParams({
            action: 'add_product',
            product_id: productId,
            quantity: quantity
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert(data.message + '\\n\\nСтраницата ще се презареди.');
            window.location.reload();
        } else {
            alert('Грешка: ' + data.error);
            this.disabled = false;
            this.innerHTML = '<i class="bi bi-plus-circle me-1"></i>Добави';
        }
    })
    .catch(err => {
        alert('Грешка при свързване със сървъра!');
        this.disabled = false;
        this.innerHTML = '<i class="bi bi-plus-circle me-1"></i>Добави';
    });
});

// ========== ДОБАВЯНЕ НА РУЛОН ==========

// Търсене в roll modal
document.getElementById('rollSearch')?.addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    document.querySelectorAll('.roll-item').forEach(item => {
        const text = item.textContent.toLowerCase();
        item.style.display = text.includes(searchTerm) ? '' : 'none';
    });
});

// При избор на рулон
document.querySelectorAll('input[name="selected_roll"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const available = this.dataset.length;
        document.getElementById('rollAvailableLength').textContent = 'Налично: ' + parseFloat(available).toFixed(2) + ' м';
        document.getElementById('rollMeters').max = available;
    });
});

// Добавяне на рулон
document.getElementById('addRollBtn')?.addEventListener('click', function() {
    const selected = document.querySelector('input[name="selected_roll"]:checked');
    if (!selected) {
        alert('Моля изберете рулон!');
        return;
    }
    
    const rollId = selected.value;
    const meters = parseFloat(document.getElementById('rollMeters').value);
    const available = parseFloat(selected.dataset.length);
    
    if (!meters || meters <= 0) {
        alert('Моля въведете валидно количество метри!');
        return;
    }
    
    if (meters > available) {
        alert('Недостатъчно метри в склада!\\nИскате: ' + meters + ' м\\nНалично: ' + available + ' м');
        return;
    }
    
    this.disabled = true;
    this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Добавяне...';
    
    fetch('', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: new URLSearchParams({
            action: 'add_roll',
            roll_id: rollId,
            meters: meters
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert(data.message + '\\n\\nСтраницата ще се презареди.');
            window.location.reload();
        } else {
            alert('Грешка: ' + data.error);
            this.disabled = false;
            this.innerHTML = '<i class="bi bi-plus-circle me-1"></i>Добави';
        }
    })
    .catch(err => {
        alert('Грешка при свързване със сървъра!');
        this.disabled = false;
        this.innerHTML = '<i class="bi bi-plus-circle me-1"></i>Добави';
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
