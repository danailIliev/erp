<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$pageTitle = 'Продажби';
$db = getDB();

// ========== POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    if ($action === 'delete') {
        $saleId = (int)post('sale_id');
        
        try {
            $db->beginTransaction();
            
            // Get sale items for stock restoration
            $items = $db->prepare("SELECT * FROM sale_items WHERE sale_id = ?");
            $items->execute([$saleId]);
            $saleItems = $items->fetchAll();
            
            foreach ($saleItems as $item) {
                $itemType = $item['item_type'];
                $quantity = (float)$item['quantity'];
                
                if ($itemType === 'labels') {
                    // Restore label batches
                    $batches = $db->prepare("SELECT * FROM sale_item_batches WHERE sale_item_id = ?");
                    $batches->execute([$item['id']]);
                    
                    foreach ($batches->fetchAll() as $batch) {
                        $db->prepare("UPDATE labels SET quantity = quantity + ? WHERE id = ?")
                          ->execute([$batch['quantity'], $batch['label_id']]);
                        
                        $db->prepare("UPDATE labels SET status = 'available' WHERE id = ? AND quantity > 0")
                          ->execute([$batch['label_id']]);
                    }
                    
                    // Restore ribbon if used
                    if ($item['has_print'] && $item['ribbon_id'] && $item['ribbon_meters']) {
                        $ribbonMeters = (float)$item['ribbon_meters'];
                        
                        // Restore remaining_length
                        $db->prepare("UPDATE ribbons SET remaining_length = remaining_length + ? WHERE id = ?")
                          ->execute([$ribbonMeters, $item['ribbon_id']]);
                        
                        // Recalculate quantity (whole ribbons)
                        $ribbon = $db->prepare("SELECT length_per_piece, remaining_length FROM ribbons WHERE id = ?");
                        $ribbon->execute([$item['ribbon_id']]);
                        $ribbonData = $ribbon->fetch();
                        
                        if ($ribbonData && $ribbonData['length_per_piece'] > 0) {
                            $wholeRibbons = floor($ribbonData['remaining_length'] / $ribbonData['length_per_piece']);
                            $db->prepare("UPDATE ribbons SET quantity = ? WHERE id = ?")
                              ->execute([$wholeRibbons, $item['ribbon_id']]);
                        }
                    }
                    
                } elseif ($itemType === 'ribbon') {
                    // Restore ribbon stock
                    $details = $db->prepare("SELECT ribbon_id FROM sale_item_details WHERE sale_item_id = ?");
                    $details->execute([$item['id']]);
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
                    // Restore product stock
                    $details = $db->prepare("SELECT product_id FROM sale_item_details WHERE sale_item_id = ?");
                    $details->execute([$item['id']]);
                    $detail = $details->fetch();
                    
                    if ($detail) {
                        $db->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?")
                          ->execute([$quantity, $detail['product_id']]);
                    }
                    
                } elseif ($itemType === 'roll') {
                    // Restore roll stock
                    $details = $db->prepare("SELECT roll_id FROM sale_item_details WHERE sale_item_id = ?");
                    $details->execute([$item['id']]);
                    $detail = $details->fetch();
                    
                    if ($detail && !empty($item['roll_meters'])) {
                        $meters = (float)$item['roll_meters'];
                        
                        $db->prepare("UPDATE rolls SET remaining_length = remaining_length + ? WHERE id = ?")
                          ->execute([$meters, $detail['roll_id']]);
                    }
                }
            }
            
            // Delete related records
            $db->prepare("DELETE FROM sale_item_batches WHERE sale_item_id IN (SELECT id FROM sale_items WHERE sale_id = ?)")->execute([$saleId]);
            $db->prepare("DELETE FROM sale_item_details WHERE sale_item_id IN (SELECT id FROM sale_items WHERE sale_id = ?)")->execute([$saleId]);
            $db->prepare("DELETE FROM sale_items WHERE sale_id = ?")->execute([$saleId]);
            $db->prepare("DELETE FROM sales WHERE id = ?")->execute([$saleId]);
            
            $db->commit();
            
            setFlash('success', 'Продажбата е изтрита и артикулите са възстановени!');
            
        } catch (Exception $e) {
            $db->rollBack();
            setFlash('danger', 'Грешка при изтриване: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
}

// ========== GET DATA ==========

// Filters
$view = get('view', 'all');
$filterClient = (int)get('client', 0);
$search = get('search', '');

$sql = "SELECT s.*, 
               c.name AS client_name,
               e.first_name, e.last_name,
               (SELECT COUNT(*) FROM sale_items WHERE sale_id = s.id) AS items_count
        FROM sales s
        JOIN clients c ON c.id = s.client_id
        JOIN employees e ON e.id = s.created_by
        WHERE 1=1";

$params = [];

// View filter
if ($view === 'confirmed') {
    $sql .= " AND s.status = 'confirmed'";
} elseif ($view === 'invoiced') {
    $sql .= " AND s.status = 'invoiced'";
}

// Client filter
if ($filterClient) {
    $sql .= " AND c.id = ?";
    $params[] = $filterClient;
}

// Search
if ($search) {
    $sql .= " AND (s.sale_number LIKE ? OR c.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY s.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

// Clients for filter
$clients = $db->query("SELECT * FROM clients ORDER BY name")->fetchAll();

// Employees for detailed view filter
$employees = $db->query("SELECT id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE is_active = 1 ORDER BY first_name")->fetchAll();

// Statistics
$stats = $db->query(
    "SELECT 
        COUNT(*) AS total_sales,
        SUM(total_price) AS total_revenue,
        SUM(total_cost) AS total_cost,
        SUM(total_profit) AS total_profit,
        AVG(profit_percent) AS avg_profit_percent,
        SUM(CASE WHEN status = 'confirmed' THEN total_price ELSE 0 END) AS confirmed_revenue,
        SUM(CASE WHEN status = 'invoiced' THEN total_price ELSE 0 END) AS invoiced_revenue
     FROM sales"
)->fetch();

// Допълнителни филтри за детайлния изглед
$filterDateFrom = get('date_from', '');
$filterDateTo = get('date_to', '');
$filterEmployee = get('employee_id', '');

// Определяне на активния таб
$activeTab = get('tab', '');
// Ако има специфични филтри за detailed view, автоматично отваряме detailed таб
if ($filterDateFrom || $filterDateTo || $filterEmployee) {
    $activeTab = 'detailed';
}
// Ако няма изричен tab параметър и няма специфични филтри, по подразбиране е summary
if (empty($activeTab) && !$filterDateFrom && !$filterDateTo && !$filterEmployee) {
    $activeTab = 'summary';
}

// SQL за детайлния изглед по позиции
$detailedWhere = ["1=1"];
$detailedParams = [];

if ($view !== 'all') {
    $detailedWhere[] = "s.status = ?";
    $detailedParams[] = $view;
}
if ($filterClient) {
    $detailedWhere[] = "s.client_id = ?";
    $detailedParams[] = $filterClient;
}
if ($filterEmployee) {
    $detailedWhere[] = "s.created_by = ?";
    $detailedParams[] = $filterEmployee;
}
if ($filterDateFrom) {
    $detailedWhere[] = "s.created_at >= ?";
    $detailedParams[] = $filterDateFrom . ' 00:00:00';
}
if ($filterDateTo) {
    $detailedWhere[] = "s.created_at <= ?";
    $detailedParams[] = $filterDateTo . ' 23:59:59';
}
if ($search) {
    $detailedWhere[] = "(si.description LIKE ? OR c.name LIKE ? OR s.sale_number LIKE ?)";
    $searchTerm = '%' . $search . '%';
    $detailedParams[] = $searchTerm;
    $detailedParams[] = $searchTerm;
    $detailedParams[] = $searchTerm;
}

$detailedWhereSQL = implode(' AND ', $detailedWhere);

$detailedStmt = $db->prepare("
    SELECT 
        si.id,
        si.sale_id,
        si.position,
        si.description,
        si.quantity,
        si.unit,
        si.cost_price,
        si.sale_price,
        si.subtotal_cost,
        si.subtotal_price,
        si.subtotal_profit,
        si.has_print,
        si.ribbon_id,
        si.ribbon_meters,
        s.sale_number,
        s.created_at,
        c.name AS client_name,
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        r.code AS ribbon_code
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    JOIN clients c ON c.id = s.client_id
    JOIN employees e ON e.id = s.created_by
    LEFT JOIN ribbons r ON r.id = si.ribbon_id
    WHERE $detailedWhereSQL
    ORDER BY s.created_at DESC, si.position ASC
");

$detailedStmt->execute($detailedParams);
$detailedItems = $detailedStmt->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-cash-coin"></i> <?= $pageTitle ?></h1>
        <p class="text-muted">Управление на продажби</p>
    </div>
    <a href="sale_create.php" class="btn btn-navy">
        <i class="bi bi-plus-lg"></i> Нова продажба
    </a>
</div>

<!-- Stats -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Общо продажби</p>
                        <h3 class="mb-0"><?= number_format($stats['total_sales'] ?: 0) ?></h3>
                    </div>
                    <i class="bi bi-receipt fs-1 text-primary"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Общ оборот</p>
                        <h3 class="mb-0 text-success">€<?= number_format($stats['total_revenue'] ?: 0, 2) ?></h3>
                    </div>
                    <i class="bi bi-currency-euro fs-1 text-success"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Обща печалба</p>
                        <h3 class="mb-0 text-warning">€<?= number_format($stats['total_profit'] ?: 0, 2) ?></h3>
                        <small class="text-muted">
                            <?= number_format($stats['avg_profit_percent'] ?: 0, 1) ?>% средно
                        </small>
                    </div>
                    <i class="bi bi-graph-up fs-1 text-warning"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Фактурирано</p>
                        <h3 class="mb-0 text-info">€<?= number_format($stats['invoiced_revenue'] ?: 0, 2) ?></h3>
                    </div>
                    <i class="bi bi-file-earmark-text fs-1 text-info"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ТАБОВЕ -->
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="summary-tab" data-bs-toggle="tab" 
                data-bs-target="#summary" type="button" role="tab">
            <i class="bi bi-list-ul me-2"></i>Обобщен преглед
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="detailed-tab" data-bs-toggle="tab" 
                data-bs-target="#detailed" type="button" role="tab">
            <i class="bi bi-table me-2"></i>Детайлен преглед по позиции
        </button>
    </li>
</ul>

<div class="tab-content">
    <!-- ТАБ 1: ОБОБЩЕН ПРЕГЛЕД -->
    <div class="tab-pane fade show active" id="summary" role="tabpanel">

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3" id="summaryFilterForm">
            <input type="hidden" name="tab" value="summary">
            <div class="col-auto">
                <div class="btn-group" role="group">
                    <a href="?view=all&tab=summary" class="btn btn-sm btn-outline-primary <?= $view === 'all' ? 'active' : '' ?>">
                        <i class="bi bi-list-ul"></i> Всички
                    </a>
                    <a href="?view=confirmed&tab=summary" class="btn btn-sm btn-outline-success <?= $view === 'confirmed' ? 'active' : '' ?>">
                        <i class="bi bi-check-circle"></i> Потвърдени
                    </a>
                    <a href="?view=invoiced&tab=summary" class="btn btn-sm btn-outline-warning <?= $view === 'invoiced' ? 'active' : '' ?>">
                        <i class="bi bi-file-earmark-check"></i> Фактурирани
                    </a>
                </div>
            </div>
            
            <div class="col-md-2">
                <select name="client" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Всички клиенти</option>
                    <?php foreach ($clients as $client): ?>
                    <option value="<?= $client['id'] ?>" <?= $filterClient == $client['id'] ? 'selected' : '' ?>>
                        <?= e($client['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-3">
                <div class="input-group input-group-sm">
                    <input type="text" name="search" class="form-control" 
                           placeholder="Номер, клиент..." value="<?= e($search) ?>">
                    <button type="submit" class="btn btn-outline-secondary">
                        <i class="bi bi-search"></i>
                    </button>
                </div>
            </div>
            
            <?php if ($filterClient || $search): ?>
            <div class="col-auto">
                <a href="?tab=summary" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-circle"></i> Изчисти
                </a>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Номер</th>
                    <th>Клиент</th>
                    <th>Позиции</th>
                    <th>Продажна цена</th>
                    <th>Печалба</th>
                    <th>Дата</th>
                    <th>Статус</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($sales)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                        Няма продажби
                        <br>
                        <a href="sale_create.php" class="btn btn-sm btn-navy mt-2">
                            <i class="bi bi-plus-lg"></i> Създай първата продажба
                        </a>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($sales as $sale): 
                    $statusColors = [
                        'draft' => 'secondary',
                        'confirmed' => 'success',
                        'invoiced' => 'warning',
                        'cancelled' => 'danger'
                    ];
                    $statusLabels = [
                        'draft' => 'Чернова',
                        'confirmed' => 'Потвърдена',
                        'invoiced' => 'Фактурирана',
                        'cancelled' => 'Отказана'
                    ];
                    $statusColor = $statusColors[$sale['status']] ?? 'secondary';
                    $statusLabel = $statusLabels[$sale['status']] ?? $sale['status'];
                ?>
                <tr>
                    <td>
                        <strong><?= e($sale['sale_number']) ?></strong>
                        <br><small class="text-muted">
                            от <?= e($sale['first_name']) ?> <?= e($sale['last_name']) ?>
                        </small>
                    </td>
                    <td>
                        <strong><?= e($sale['client_name']) ?></strong>
                    </td>
                    <td>
                        <span class="badge bg-primary"><?= $sale['items_count'] ?> поз.</span>
                    </td>
                    <td>
                        <strong class="text-success">€<?= fNum($sale['total_price'], 2) ?></strong>
                        <br><small class="text-muted">
                            Себ.: €<?= fNum($sale['total_cost'], 2) ?>
                        </small>
                    </td>
                    <td>
                        <strong class="text-warning">€<?= fNum($sale['total_profit'], 2) ?></strong>
                        <br><small class="text-muted">
                            <?= fNum($sale['profit_percent'], 1) ?>%
                        </small>
                    </td>
                    <td><?= date('d.m.Y H:i', strtotime($sale['created_at'])) ?></td>
                    <td>
                        <span class="badge bg-<?= $statusColor ?>">
                            <?= $statusLabel ?>
                        </span>
                    </td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <a href="sale_detail.php?id=<?= $sale['id'] ?>" 
                               class="btn btn-outline-primary" title="Детайли">
                                <i class="bi bi-eye"></i>
                            </a>
                            <a href="sale_edit.php?id=<?= $sale['id'] ?>" 
                               class="btn btn-outline-secondary" title="Редакция">
                                <i class="bi bi-pencil"></i>
                            </a>
                            <form method="POST" class="d-inline" 
                                  onsubmit="return confirm('Сигурни ли сте? Артикулите ще бъдат възстановени в склада!')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="sale_id" value="<?= $sale['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger" title="Изтрий">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

    </div>
    <!-- Край на ТАБ 1: ОБОБЩЕН ПРЕГЛЕД -->
    
    <!-- ТАБ 2: ДЕТАЙЛЕН ПРЕГЛЕД ПО ПОЗИЦИИ -->
    <div class="tab-pane fade" id="detailed" role="tabpanel">
        
        <!-- ФИЛТРИ -->
        <div class="card mb-3">
            <div class="card-header bg-light">
                <i class="bi bi-funnel me-2"></i>Филтри
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3" id="detailedFilterForm">
                    <input type="hidden" name="tab" value="detailed">
                    <input type="hidden" name="view" value="<?= e($view) ?>">
                    <div class="col-md-3">
                        <label class="form-label">Дата от</label>
                        <input type="date" name="date_from" class="form-control" value="<?= e($filterDateFrom) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Дата до</label>
                        <input type="date" name="date_to" class="form-control" value="<?= e($filterDateTo) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Клиент</label>
                        <select name="client" class="form-select">
                            <option value="">-- Всички --</option>
                            <?php foreach ($clients as $client): ?>
                                <option value="<?= $client['id'] ?>" <?= $filterClient == $client['id'] ? 'selected' : '' ?>>
                                    <?= e($client['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Служител</label>
                        <select name="employee_id" class="form-select">
                            <option value="">-- Всички --</option>
                            <?php foreach ($employees as $emp): ?>
                                <option value="<?= $emp['id'] ?>" <?= $filterEmployee == $emp['id'] ? 'selected' : '' ?>>
                                    <?= e($emp['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label">Търсене (артикул, клиент, номер продажба)</label>
                        <input type="text" name="search" class="form-control" 
                               placeholder="Търси..." value="<?= e($search) ?>">
                    </div>
                    <div class="col-md-3 d-flex align-items-end gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-search me-1"></i>Филтрирай
                        </button>
                        <a href="?tab=detailed" class="btn btn-outline-secondary">
                            <i class="bi bi-x-circle me-1"></i>Изчисти
                        </a>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header bg-primary text-white">
                <i class="bi bi-table me-2"></i>
                Намерени резултати: <strong><?= count($detailedItems) ?></strong> позиции
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Дата</th>
                            <th>Продажба № Автор</th>
                            <th>Клиент</th>
                            <th>Артикул</th>
                            <th class="text-end">Брой</th>
                            <th class="text-end">Продажна цена<br><small class="text-muted">Себестойност</small></th>
                            <th class="text-end">Печалба<br><small class="text-muted">%</small></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($detailedItems)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                Няма намерени резултати
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php 
                        $totalCost = 0;
                        $totalPrice = 0;
                        $totalProfit = 0;
                        ?>
                        <?php foreach ($detailedItems as $item): ?>
                        <?php
                        // Изчисляване на печалба %
                        $profitPercent = 0;
                        if ($item['subtotal_cost'] > 0) {
                            $profitPercent = ($item['subtotal_profit'] / $item['subtotal_cost']) * 100;
                        }
                        
                        // Натрупване на общи суми
                        $totalCost += $item['subtotal_cost'];
                        $totalPrice += $item['subtotal_price'];
                        $totalProfit += $item['subtotal_profit'];
                        
                        // Формат на артикула
                        $articleText = e($item['description']);
                        ?>
                        <tr>
                            <td class="text-nowrap">
                                <?= date('d.m.Y', strtotime($item['created_at'])) ?><br>
                                <small class="text-muted"><?= date('H:i', strtotime($item['created_at'])) ?></small>
                            </td>
                            <td>
                                <strong><?= e($item['sale_number']) ?></strong> позиция <?= $item['position'] ?><br>
                                <small class="text-muted">от <?= e($item['employee_name']) ?></small>
                            </td>
                            <td><?= e($item['client_name']) ?></td>
                            <td>
                                <?= $articleText ?>
                                <?php if ($item['has_print'] && $item['ribbon_code'] && $item['ribbon_meters']): ?>
                                <br><small class="text-primary">
                                    <i class="bi bi-printer me-1"></i>
                                    Лента: <?= e($item['ribbon_code']) ?> (<?= number_format($item['ribbon_meters'], 2, '.', '') ?> м)
                                </small>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= number_format($item['quantity'], 0, ',', ' ') ?></td>
                            <td class="text-end">
                                <strong><?= number_format($item['subtotal_price'], 2, ',', ' ') ?> €</strong><br>
                                <small class="text-muted">Себ.: <?= number_format($item['subtotal_cost'], 2, ',', ' ') ?> €</small>
                            </td>
                            <td class="text-end">
                                <strong class="text-success"><?= number_format($item['subtotal_profit'], 2, ',', ' ') ?> €</strong><br>
                                <small class="text-muted"><?= number_format($profitPercent, 1, ',', '') ?>%</small>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <!-- СУМАРЕН РЕД -->
                        <?php
                        $totalProfitPercent = 0;
                        if ($totalCost > 0) {
                            $totalProfitPercent = ($totalProfit / $totalCost) * 100;
                        }
                        ?>
                        <tr class="table-warning fw-bold">
                            <td colspan="5" class="text-end">ОБЩО:</td>
                            <td class="text-end">
                                <?= number_format($totalPrice, 2, ',', ' ') ?> €<br>
                                <small class="text-muted fw-normal">Себ.: <?= number_format($totalCost, 2, ',', ' ') ?> €</small>
                            </td>
                            <td class="text-end">
                                <span class="text-success"><?= number_format($totalProfit, 2, ',', ' ') ?> €</span><br>
                                <small class="text-muted fw-normal"><?= number_format($totalProfitPercent, 1, ',', '') ?>%</small>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
    </div>
    <!-- Край на ТАБ 2 -->
</div>
<!-- Край на tab-content -->

<script>
document.addEventListener('DOMContentLoaded', function() {
    console.log('Sales.php tabs - simple version loaded');
    
    // Проверка на URL параметри
    const urlParams = new URLSearchParams(window.location.search);
    const activeTab = urlParams.get('tab');
    
    console.log('Active tab from URL:', activeTab);
    
    // Отваряне на правилния таб БЕЗ Bootstrap API
    if (activeTab === 'detailed') {
        console.log('Opening detailed tab (simple method)');
        
        // Премахваме active от таб 1
        document.getElementById('summary-tab').classList.remove('active');
        document.getElementById('summary').classList.remove('show', 'active');
        
        // Добавяме active на таб 2
        document.getElementById('detailed-tab').classList.add('active');
        document.getElementById('detailed').classList.add('show', 'active');
        
        console.log('Detailed tab opened successfully');
    } else {
        console.log('Default tab (summary) is active');
    }
    
    // Event listeners за табовете - също БЕЗ Bootstrap API
    document.getElementById('summary-tab').addEventListener('click', function(e) {
        console.log('Summary tab clicked');
        e.preventDefault();
        
        // Update URL
        const url = new URL(window.location);
        url.searchParams.set('tab', 'summary');
        url.searchParams.delete('date_from');
        url.searchParams.delete('date_to');
        url.searchParams.delete('employee_id');
        window.history.pushState({}, '', url);
        
        // Switch tabs manually
        document.getElementById('detailed-tab').classList.remove('active');
        document.getElementById('detailed').classList.remove('show', 'active');
        
        this.classList.add('active');
        document.getElementById('summary').classList.add('show', 'active');
        
        console.log('Switched to summary tab');
    });
    
    document.getElementById('detailed-tab').addEventListener('click', function(e) {
        console.log('Detailed tab clicked');
        e.preventDefault();
        
        // Update URL
        const url = new URL(window.location);
        url.searchParams.set('tab', 'detailed');
        window.history.pushState({}, '', url);
        
        // Switch tabs manually
        document.getElementById('summary-tab').classList.remove('active');
        document.getElementById('summary').classList.remove('show', 'active');
        
        this.classList.add('active');
        document.getElementById('detailed').classList.add('show', 'active');
        
        console.log('Switched to detailed tab');
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
