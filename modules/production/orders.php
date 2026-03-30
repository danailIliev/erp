<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$pageTitle = 'Поръчки за производство';
$db = getDB();

// Филтри
$filterStatus = get('status', '');
$filterClient = get('client', '');
$filterSearch = get('search', '');

// GET списък поръчки
$sql = "SELECT o.*, 
               c.name AS client_name,
               mc.name AS material_name,
               d.width AS die_width,
               d.height AS die_height,
               CONCAT(e.first_name, ' ', e.last_name) AS employee_name
        FROM orders o
        JOIN clients c ON c.id = o.client_id
        JOIN material_categories mc ON mc.id = o.material_category_id
        LEFT JOIN dies d ON d.id = o.die_id
        JOIN employees e ON e.id = o.employee_id
        WHERE 1=1";

$params = [];

if ($filterStatus) {
    $sql .= " AND o.status = ?";
    $params[] = $filterStatus;
}

if ($filterClient) {
    $sql .= " AND o.client_id = ?";
    $params[] = $filterClient;
}

if ($filterSearch) {
    $sql .= " AND (o.label_name LIKE ? OR c.name LIKE ? OR o.id = ?)";
    $searchTerm = '%' . $filterSearch . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = is_numeric($filterSearch) ? (int)$filterSearch : 0;
}

$sql .= " ORDER BY 
          CASE o.status 
            WHEN 'new' THEN 1 
            WHEN 'pending' THEN 2 
            WHEN 'in_production' THEN 3 
            WHEN 'completed' THEN 4 
          END,
          o.deadline ASC,
          o.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Stats
$stats = [
    'new' => $db->query("SELECT COUNT(*) FROM orders WHERE status = 'new'")->fetchColumn(),
    'pending' => $db->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn(),
    'in_production' => $db->query("SELECT COUNT(*) FROM orders WHERE status = 'in_production'")->fetchColumn(),
    'completed' => $db->query("SELECT COUNT(*) FROM orders WHERE status = 'completed'")->fetchColumn(),
];

// Get all clients for filter
$clients = $db->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-clipboard2-pulse me-2"></i><?= $pageTitle ?></h1>
        <p class="text-muted mb-0">
            Нови: <?= $stats['new'] ?> | 
            Изчакване: <?= $stats['pending'] ?> | 
            В производство: <?= $stats['in_production'] ?> | 
            Завършени: <?= $stats['completed'] ?>
        </p>
    </div>
    <a href="order_create.php" class="btn btn-navy">
        <i class="bi bi-plus-lg me-1"></i>Нова поръчка
    </a>
</div>

<?php renderFlash(); ?>

<!-- Филтри и търсене -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <!-- Търсене -->
            <div class="col-md-4">
                <label class="form-label small">Търсене</label>
                <input type="text" name="search" class="form-control" 
                       placeholder="Клиент, артикул, №поръчка..." 
                       value="<?= e($filterSearch) ?>">
            </div>
            
            <!-- Клиент -->
            <div class="col-md-3">
                <label class="form-label small">Клиент</label>
                <select name="client" class="form-select">
                    <option value="">Всички клиенти</option>
                    <?php foreach ($clients as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $filterClient == $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <!-- Статус -->
            <div class="col-md-3">
                <label class="form-label small">Статус</label>
                <select name="status" class="form-select">
                    <option value="">Всички</option>
                    <option value="new" <?= $filterStatus === 'new' ? 'selected' : '' ?>>Нови</option>
                    <option value="pending" <?= $filterStatus === 'pending' ? 'selected' : '' ?>>Изчакване</option>
                    <option value="in_production" <?= $filterStatus === 'in_production' ? 'selected' : '' ?>>В производство</option>
                    <option value="completed" <?= $filterStatus === 'completed' ? 'selected' : '' ?>>Завършени</option>
                </select>
            </div>
            
            <!-- Бутони -->
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-search"></i> Търси
                </button>
            </div>
        </form>
        
        <?php if ($filterSearch || $filterClient || $filterStatus): ?>
        <div class="mt-2">
            <a href="?" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-x-lg"></i> Изчисти филтри
            </a>
            <span class="text-muted small ms-2">
                Намерени: <?= count($orders) ?> поръчки
            </span>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Бързи филтри статуси -->
<div class="btn-group mb-3" role="group">
    <a href="?" class="btn btn-sm <?= $filterStatus === '' ? 'btn-navy' : 'btn-outline-secondary' ?>">
        Всички (<?= array_sum($stats) ?>)
    </a>
    <a href="?status=new" class="btn btn-sm <?= $filterStatus === 'new' ? 'btn-primary' : 'btn-outline-primary' ?>">
        Нови (<?= $stats['new'] ?>)
    </a>
    <a href="?status=pending" class="btn btn-sm <?= $filterStatus === 'pending' ? 'btn-warning' : 'btn-outline-warning' ?>">
        Изчакване (<?= $stats['pending'] ?>)
    </a>
    <a href="?status=in_production" class="btn btn-sm <?= $filterStatus === 'in_production' ? 'btn-info' : 'btn-outline-info' ?>">
        В производство (<?= $stats['in_production'] ?>)
    </a>
    <a href="?status=completed" class="btn btn-sm <?= $filterStatus === 'completed' ? 'btn-success' : 'btn-outline-success' ?>">
        Завършени (<?= $stats['completed'] ?>)
    </a>
</div>

<!-- Таблица -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>№</th>
                    <th>Клиент</th>
                    <th>Етикет</th>
                    <th>Материал</th>
                    <th>Ролки</th>
                    <th>Срок</th>
                    <th>Цена</th>
                    <th>Статус</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($orders)): ?>
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">
                        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                        Няма намерени поръчки
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($orders as $order): 
                    $statusConfig = [
                        'new' => ['Нова', 'primary', 'bi-file-earmark-plus'],
                        'pending' => ['Изчакване', 'warning', 'bi-hourglass-split'],
                        'in_production' => ['В производство', 'info', 'bi-gear-fill'],
                        'completed' => ['Завършена', 'success', 'bi-check-circle'],
                    ];
                    [$statusText, $statusColor, $statusIcon] = $statusConfig[$order['status']] ?? ['—', 'secondary', 'bi-question'];
                    
                    $isOverdue = $order['deadline'] && strtotime($order['deadline']) < time() && $order['status'] !== 'completed';
                ?>
                <tr class="<?= $isOverdue ? 'table-danger' : '' ?>">
                    <td><strong>#<?= $order['id'] ?></strong></td>
                    <td><?= e($order['client_name']) ?></td>
                    <td><?= e($order['label_name']) ?></td>
                    <td><span class="badge bg-secondary"><?= e($order['material_name']) ?></span></td>
                    <td><?= $order['total_rolls'] ?></td>
                    <td>
                        <?php if ($order['deadline']): ?>
                        <small class="<?= $isOverdue ? 'text-danger fw-bold' : '' ?>">
                            <?= date('d.m.Y', strtotime($order['deadline'])) ?>
                        </small>
                        <?php else: ?>
                        —
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($order['price']): ?>
								<?= fNum($order['price'], 2) ?> €
                        <?php else: ?>
                        —
                        <?php endif; ?><br>
						<small><?= $order['price_unit'] ?></small>
                    </td>
                    <td>
                        <span class="badge bg-<?= $statusColor ?>">
                            <i class="<?= $statusIcon ?> me-1"></i><?= $statusText ?>
                        </span>
                    </td>
                    <td>
						<a href="print_order.php?id=<?= $order['id'] ?>" 
							target="_blank" 
							class="btn btn-sm btn-outline-primary"
							title="Печат">
							<i class="bi bi-printer"></i>
						</a>
                        <?php if ($order['status'] === 'completed'): ?>
                            <a href="order_create.php?id=<?= $order['id'] ?>&view=1" 
                               class="btn btn-sm btn-outline-info" 
                               title="Преглед">
                                <i class="bi bi-eye"></i>
                            </a>
                        <?php else: ?>
                            <a href="order_create.php?id=<?= $order['id'] ?>" 
                               class="btn btn-sm btn-outline-primary" 
                               title="Редактирай">
                                <i class="bi bi-pencil"></i>
                            </a>
							
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
