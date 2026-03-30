<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$pageTitle = 'Работни карти';
$db = getDB();

// Филтри
$filterStatus = get('status', '');
$filterSearch = get('search', '');
$filterBatch = get('batch', ''); // Филтър по ВАЛ

// Филтър по роля
$currentRole = currentUser()['role'];
$roleFilter = "";

if ($currentRole === 'operator') {
    // Оператори виждат само нови и работещи карти
    $roleFilter = "AND wo.status IN ('new', 'working')";
}
// Админ и офис виждат всички

// GET работни карти с филтри
$sql = "SELECT wo.*, 
               o.label_name,
               o.total_rolls,
               c.name AS client_name,
               mc.name AS material_name,
               CONCAT(e.first_name, ' ', e.last_name) AS created_by_name
        FROM work_orders wo
        JOIN orders o ON o.id = wo.order_id
        JOIN clients c ON c.id = o.client_id
        JOIN material_categories mc ON mc.id = o.material_category_id
        JOIN employees e ON e.id = wo.created_by
        WHERE 1=1 $roleFilter";

$params = [];

// Филтър по статус
if ($filterStatus) {
    $sql .= " AND wo.status = ?";
    $params[] = $filterStatus;
}

// Филтър по ВАЛ
if ($filterBatch) {
    if ($filterBatch === 'unassigned') {
        $sql .= " AND wo.production_batch_id IS NULL";
    } else {
        $sql .= " AND wo.production_batch_id = ?";
        $params[] = $filterBatch;
    }
}

// Търсене
if ($filterSearch) {
    $sql .= " AND (o.label_name LIKE ? OR c.name LIKE ? OR wo.id = ?)";
    $searchTerm = '%' . $filterSearch . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = is_numeric($filterSearch) ? (int)$filterSearch : 0;
}

$sql .= " ORDER BY 
            CASE 
                WHEN wo.production_batch_id IS NULL THEN 999999
                ELSE wo.production_batch_id 
            END DESC,
            CASE wo.status
                WHEN 'new' THEN 1
                WHEN 'working' THEN 2
                WHEN 'paused' THEN 3
                WHEN 'completed' THEN 4
                WHEN 'cancelled' THEN 5
            END,
            wo.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$workOrders = $stmt->fetchAll();

// Групиране по VAL
$groupedByBatch = [];
foreach ($workOrders as $wo) {
    $batchId = $wo['production_batch_id'] ?? 'unassigned';
    if (!isset($groupedByBatch[$batchId])) {
        $groupedByBatch[$batchId] = [];
    }
    $groupedByBatch[$batchId][] = $wo;
}

// Stats
$stats = [
    'new' => $db->query("SELECT COUNT(*) FROM work_orders WHERE status = 'new'")->fetchColumn(),
    'working' => $db->query("SELECT COUNT(*) FROM work_orders WHERE status = 'working'")->fetchColumn(),
    'paused' => $db->query("SELECT COUNT(*) FROM work_orders WHERE status = 'paused'")->fetchColumn(),
    'completed' => $db->query("SELECT COUNT(*) FROM work_orders WHERE status = 'completed'")->fetchColumn(),
    'cancelled' => $db->query("SELECT COUNT(*) FROM work_orders WHERE status = 'cancelled'")->fetchColumn(),
];

// Get unique VAL numbers for filter
$batches = $db->query(
    "SELECT DISTINCT production_batch_id 
     FROM work_orders 
     WHERE production_batch_id IS NOT NULL 
     ORDER BY production_batch_id DESC"
)->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-clipboard2-check me-2"></i><?= $pageTitle ?></h1>
        <p class="text-muted mb-0">
            Нови: <?= $stats['new'] ?> | 
            Работи се: <?= $stats['working'] ?> | 
            Пауза: <?= $stats['paused'] ?> | 
            Завършени: <?= $stats['completed'] ?>
        </p>
    </div>
</div>

<?php renderFlash(); ?>

<!-- Търсачка и филтри -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            <!-- Търсене -->
            <div class="col-md-4">
                <label class="form-label">Търсене</label>
                <input type="text" name="search" class="form-control" 
                       placeholder="Клиент, етикет, №карта..." 
                       value="<?= e($filterSearch) ?>">
            </div>
            
            <!-- Филтър по ВАЛ -->
            <div class="col-md-3">
                <label class="form-label">ВАЛ</label>
                <select name="batch" class="form-select">
                    <option value="">-- Всички валове --</option>
                    <option value="unassigned" <?= $filterBatch === 'unassigned' ? 'selected' : '' ?>>
                        Без вал
                    </option>
                    <?php foreach ($batches as $batch): ?>
                    <option value="<?= e($batch) ?>" <?= $filterBatch === $batch ? 'selected' : '' ?>>
                        ВАЛ <?= e($batch) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <!-- Филтър по статус -->
            <div class="col-md-3">
                <label class="form-label">Статус</label>
                <select name="status" class="form-select">
                    <option value="">-- Всички статуси --</option>
                    <option value="new" <?= $filterStatus === 'new' ? 'selected' : '' ?>>Нова</option>
                    <option value="working" <?= $filterStatus === 'working' ? 'selected' : '' ?>>Работи се</option>
                    <option value="paused" <?= $filterStatus === 'paused' ? 'selected' : '' ?>>Пауза</option>
                    <option value="completed" <?= $filterStatus === 'completed' ? 'selected' : '' ?>>Завършена</option>
                    <option value="cancelled" <?= $filterStatus === 'cancelled' ? 'selected' : '' ?>>Отказана</option>
                </select>
            </div>
            
            <!-- Бутони -->
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-search me-1"></i>Търси
                </button>
                <?php if ($filterSearch || $filterStatus || $filterBatch): ?>
                <a href="?" class="btn btn-outline-secondary w-100 mt-2">
                    <i class="bi bi-x-circle me-1"></i>Изчисти
                </a>
                <?php endif; ?>
            </div>
        </form>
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
    <a href="?status=working" class="btn btn-sm <?= $filterStatus === 'working' ? 'btn-info' : 'btn-outline-info' ?>">
        Работи се (<?= $stats['working'] ?>)
    </a>
    <a href="?status=paused" class="btn btn-sm <?= $filterStatus === 'paused' ? 'btn-warning' : 'btn-outline-warning' ?>">
        Пауза (<?= $stats['paused'] ?>)
    </a>
    <a href="?status=completed" class="btn btn-sm <?= $filterStatus === 'completed' ? 'btn-success' : 'btn-outline-success' ?>">
        Завършени (<?= $stats['completed'] ?>)
    </a>
    <a href="?status=cancelled" class="btn btn-sm <?= $filterStatus === 'cancelled' ? 'btn-danger' : 'btn-outline-danger' ?>">
        Отказани (<?= $stats['cancelled'] ?>)
    </a>
</div>

<!-- Списък по ВАЛОВЕ -->
<div class="accordion" id="batchAccordion">
<?php foreach ($groupedByBatch as $batchId => $orders): ?>
    <?php 
    $batchName = $batchId === 'unassigned' ? 'Без вал' : 'ВАЛ ' . $batchId;
    $accordionId = 'batch-' . ($batchId === 'unassigned' ? '0' : $batchId);
    ?>
    
    <div class="accordion-item mb-3">
        <h2 class="accordion-header">
            <button class="accordion-button <?= $batchId === 'unassigned' ? '' : 'collapsed' ?>" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#<?= $accordionId ?>">
                <strong class="fs-5"><?= $batchName ?></strong>
                <span class="badge bg-secondary ms-2"><?= count($orders) ?> карти</span>
            </button>
        </h2>
        <div id="<?= $accordionId ?>" 
             class="accordion-collapse collapse <?= $batchId === 'unassigned' ? 'show' : '' ?>" 
             data-bs-parent="#batchAccordion">
            <div class="accordion-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Клиент</th>
                                <th>Етикет</th>
                                <th>Материал</th>
                                <th>Общо ролки</th>
                                <th>Произведени</th>
                                <th>Създадена</th>
                                <th>Статус</th>
                                <th>Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($orders as $wo): 
                            // Статус конфигурация
                            $statusConfig = [
                                'new' => ['Нова', 'success', 'bi-file-earmark-plus'],
                                'working' => ['Работи се', 'primary', 'bi-gear-fill'],
                                'paused' => ['Пауза', 'warning', 'bi-pause-circle'],
                                'completed' => ['Приключена', 'secondary', 'bi-check-circle'],
                                'cancelled' => ['Отказана', 'danger', 'bi-x-circle']
                            ];
                            [$statusText, $statusColor, $statusIcon] = $statusConfig[$wo['status']] ?? ['—', 'secondary', 'bi-question'];
                            
                            $progress = $wo['total_rolls'] > 0 ? round(($wo['produced_rolls'] / $wo['total_rolls']) * 100) : 0;
                        ?>
                        <tr>
                            <td><?= e($wo['client_name']) ?></td>
                            <td><?= e($wo['label_name']) ?></td>
                            <td><?= e($wo['material_name']) ?></td>
                            <td><?= $wo['total_rolls'] ?></td>
                            <td>
                                <?= $wo['produced_rolls'] ?>
                                <?php if ($progress > 0): ?>
                                <div class="progress" style="height: 4px; width: 60px;">
                                    <div class="progress-bar bg-<?= $statusColor ?>" 
                                         style="width: <?= $progress ?>%"></div>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <small><?= date('d.m.Y', strtotime($wo['created_at'])) ?></small><br>
                                <small class="text-muted"><?= e($wo['created_by_name']) ?></small>
                            </td>
                            <td>
                                <span class="badge bg-<?= $statusColor ?>">
                                    <i class="<?= $statusIcon ?> me-1"></i><?= $statusText ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($wo['status'] === 'new'): ?>
                                <a href="work_order.php?id=<?= $wo['id'] ?>" 
                                   class="btn btn-sm btn-success">
                                    <i class="bi bi-play-fill me-1"></i>Започни
                                </a>
                                <?php elseif ($wo['status'] === 'working'): ?>
                                <a href="work_order.php?id=<?= $wo['id'] ?>" 
                                   class="btn btn-sm btn-primary">
                                    <i class="bi bi-arrow-right-circle me-1"></i>Продължи
                                </a>
                                <?php elseif ($wo['status'] === 'completed'): ?>
                                <a href="work_order.php?id=<?= $wo['id'] ?>" 
                                   class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-eye me-1"></i>Преглед
                                </a>
                                <?php else: ?>
                                <a href="work_order.php?id=<?= $wo['id'] ?>" 
                                   class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-box-arrow-in-right me-1"></i>Отвори
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>

<?php if (empty($workOrders)): ?>
<div class="alert alert-info text-center">
    <i class="bi bi-inbox fs-1 d-block mb-2"></i>
    Няма работни карти
</div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
