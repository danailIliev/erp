<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE, ROLE_OPERATOR);

$pageTitle = 'Склад етикети';
$db = getDB();

// ========== POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    if ($action === 'add') {
        $templateId = (int)post('template_id');
        $isNewTemplate = post('is_new_template') === '1';
        $materialId = (int)post('material_id');
        $quantity = (int)post('quantity');
        $pricePer1000 = (float)post('price_per_1000');
        $supplier = post('supplier');
        $productionDate = post('production_date') ?: date('Y-m-d');
        $notes = post('notes');
        
        // Ако е нов template - създай го първо
        if ($isNewTemplate) {
            $templateName = post('template_name');
            $width = (float)post('width');
            $height = (float)post('height');
            $gap = (float)post('gap');
            $across = (int)post('across');
            $labelsPerRoll = (int)post('labels_per_roll');
            $coreDiameter = (int)post('core_diameter');
            $materialCategoryId = (int)post('material_category_id');
            
            $errors = validateRequired([
                'template_name' => 'Име на етикет',
                'width' => 'Широчина',
                'height' => 'Височина',
                'gap' => 'Gap редове',
                'across' => 'Етикети на ред',
                'labels_per_roll' => 'Етикети в ролка',
                'core_diameter' => 'Шпула',
                'material_category_id' => 'Категория материал'
            ], $_POST);
            
            if (!empty($errors)) {
                foreach ($errors as $error) {
                    setFlash('danger', $error);
                }
                redirect($_SERVER['PHP_SELF']);
            }
            
            try {
                // Създай нов template (без client_id, защото е общ)
                $stmt = $db->prepare(
                    "INSERT INTO label_templates 
                     (client_id, material_category_id, name, width, height, gap, across,
                      core_diameter, labels_per_row, labels_per_roll, has_print, created_at)
                     VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NOW())"
                );
                $stmt->execute([
                    $materialCategoryId, $templateName, $width, $height, $gap,
                    $across, $coreDiameter, $across, $labelsPerRoll
                ]);
                
                $templateId = (int)$db->lastInsertId();
                
                setFlash('info', "Създаден нов етикет template: $templateName");
            } catch (PDOException $e) {
                setFlash('danger', 'Грешка при създаване на template: ' . $e->getMessage());
                redirect($_SERVER['PHP_SELF']);
            }
        }
        
        // Генерирай code ако няма
        $code = post('code');
        if (empty($code)) {
            $code = 'L-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        }
        
        $errors = validateRequired([
            'template_id' => 'Етикет',
            'material_id' => 'Материал',
            'quantity' => 'Количество',
            'price_per_1000' => 'Цена'
        ], [
            'template_id' => $templateId,
            'material_id' => $materialId,
            'quantity' => $quantity,
            'price_per_1000' => $pricePer1000
        ]);
        
        if (empty($errors)) {
            try {
                $db->prepare(
                    "INSERT INTO labels 
                     (code, template_id, material_id, work_order_id, quantity, 
                      price_per_1000, production_date, supplier, status, notes)
                     VALUES (?, ?, ?, NULL, ?, ?, ?, ?, 'available', ?)"
                )->execute([
                    $code, $templateId, $materialId, $quantity,
                    $pricePer1000, $productionDate, $supplier, $notes
                ]);
                
                setFlash('success', 'Етикетите са добавени успешно!');
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), 'Duplicate') !== false) {
                    setFlash('danger', 'Етикет с този КОД вече съществува!');
                } else {
                    setFlash('danger', 'Грешка: ' . $e->getMessage());
                }
            }
        } else {
            foreach ($errors as $error) {
                setFlash('danger', $error);
            }
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'edit') {
        $id = (int)post('id');
        $code = post('code');
        $templateId = (int)post('template_id');
        $materialId = (int)post('material_id');
        $quantity = (int)post('quantity');
        $pricePer1000 = (float)post('price_per_1000');
        $supplier = post('supplier');
        $productionDate = post('production_date');
        $status = post('status');
        $notes = post('notes');
        
        try {
            $db->prepare(
                "UPDATE labels 
                 SET code = ?, template_id = ?, material_id = ?, 
                     quantity = ?, price_per_1000 = ?, supplier = ?,
                     production_date = ?, status = ?, notes = ?
                 WHERE id = ?"
            )->execute([
                $code, $templateId, $materialId, $quantity, 
                $pricePer1000, $supplier, $productionDate, $status, $notes, $id
            ]);
            
            setFlash('success', 'Етикетът е обновен успешно!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'delete') {
        $id = (int)post('id');
        
        try {
            $db->prepare("DELETE FROM labels WHERE id = ?")->execute([$id]);
            setFlash('success', 'Етикетът е изтрит.');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка при изтриване.');
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
}

// ========== GET DATA ==========

// Филтри
$view = get('view', 'all');
$filterCategory = (int)get('category', 0);
$filterTemplate = (int)get('template', 0);
$search = get('search', '');

$sql = "SELECT l.*, 
               t.name AS template_name,
               COALESCE(t.width, 0) AS template_width,
               COALESCE(t.height, 0) AS template_height,
               m.name AS material_name,
               mc.name AS category_name,
               w.id AS work_order_id_ref,
               CASE 
                   WHEN l.work_order_id IS NOT NULL THEN CONCAT('WO-', LPAD(w.id, 4, '0'))
                   ELSE COALESCE(l.supplier, 'Доставка')
               END AS origin
        FROM labels l
        LEFT JOIN label_templates t ON t.id = l.template_id
        LEFT JOIN raw_materials m ON m.id = l.material_id
        LEFT JOIN material_categories mc ON mc.id = m.category_id
        LEFT JOIN work_orders w ON w.id = l.work_order_id
        WHERE 1=1";

$params = [];

// View filter
if ($view === 'available') {
    $sql .= " AND l.status = 'available'";
} elseif ($view === 'reserved') {
    $sql .= " AND l.status = 'reserved'";
}

// Category filter
if ($filterCategory) {
    $sql .= " AND mc.id = ?";
    $params[] = $filterCategory;
}

// Template filter
if ($filterTemplate) {
    $sql .= " AND t.id = ?";
    $params[] = $filterTemplate;
}

// Search
if ($search) {
    $sql .= " AND (l.code LIKE ? OR t.name LIKE ? OR m.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY l.production_date DESC, l.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$labels = $stmt->fetchAll();

// Категории материали
$categories = $db->query("SELECT * FROM material_categories ORDER BY name")->fetchAll();

// Етикет templates
$templates = $db->query("SELECT * FROM label_templates ORDER BY name")->fetchAll();

// Материали за dropdown
$materials = $db->query(
    "SELECT m.*, c.name AS category_name 
     FROM raw_materials m
     JOIN material_categories c ON c.id = m.category_id
     ORDER BY c.name, m.name"
)->fetchAll();

// Статистика
$stats = $db->query(
    "SELECT 
        COUNT(*) AS total_batches,
        COALESCE(SUM(quantity), SUM(stock_rolls * labels_per_roll)) AS total_quantity,
        COALESCE(
            SUM(CASE WHEN status = 'available' THEN quantity ELSE 0 END),
            SUM(CASE WHEN stock_rolls > 0 THEN stock_rolls * labels_per_roll ELSE 0 END)
        ) AS available_qty,
        COALESCE(
            SUM(CASE WHEN status = 'reserved' THEN quantity ELSE 0 END),
            0
        ) AS reserved_qty,
        COALESCE(
            SUM(CASE WHEN status = 'sold' THEN quantity ELSE 0 END),
            0
        ) AS sold_qty
     FROM labels"
)->fetch();

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-tag-fill"></i> <?= $pageTitle ?></h1>
        <p class="text-muted">Управление на готови етикети</p>
    </div>
    <button class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#modalAdd">
        <i class="bi bi-plus-lg"></i> Добави етикети
    </button>
</div>

<!-- Stats -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Общо партиди</p>
                        <h3 class="mb-0"><?= number_format($stats['total_batches'] ?: 0) ?></h3>
                    </div>
                    <i class="bi bi-boxes fs-1 text-primary"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Общо етикети</p>
                        <h3 class="mb-0"><?= number_format($stats['total_quantity'] ?: 0) ?></h3>
                    </div>
                    <i class="bi bi-tag-fill fs-1 text-info"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Налични</p>
                        <h3 class="mb-0 text-success"><?= number_format($stats['available_qty'] ?: 0) ?></h3>
                    </div>
                    <i class="bi bi-check-circle fs-1 text-success"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Резервирани</p>
                        <h3 class="mb-0 text-warning"><?= number_format($stats['reserved_qty'] ?: 0) ?></h3>
                    </div>
                    <i class="bi bi-clock-history fs-1 text-warning"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-auto">
                <div class="btn-group" role="group">
                    <a href="?view=all" class="btn btn-sm btn-outline-primary <?= $view === 'all' ? 'active' : '' ?>">
                        <i class="bi bi-list-ul"></i> Всички
                    </a>
                    <a href="?view=available" class="btn btn-sm btn-outline-success <?= $view === 'available' ? 'active' : '' ?>">
                        <i class="bi bi-check-circle"></i> Налични
                    </a>
                    <a href="?view=reserved" class="btn btn-sm btn-outline-warning <?= $view === 'reserved' ? 'active' : '' ?>">
                        <i class="bi bi-clock-history"></i> Резервирани
                    </a>
                </div>
            </div>
            
            <div class="col-md-2">
                <select name="category" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Всички категории</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= $filterCategory == $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-2">
                <select name="template" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Всички етикети</option>
                    <?php foreach ($templates as $tpl): ?>
                    <option value="<?= $tpl['id'] ?>" <?= $filterTemplate == $tpl['id'] ? 'selected' : '' ?>>
                        <?= e($tpl['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-3">
                <div class="input-group input-group-sm">
                    <input type="text" name="search" class="form-control" 
                           placeholder="КОД, материал..." value="<?= e($search) ?>">
                    <button type="submit" class="btn btn-outline-secondary">
                        <i class="bi bi-search"></i>
                    </button>
                </div>
            </div>
            
            <?php if ($filterCategory || $filterTemplate || $search): ?>
            <div class="col-auto">
                <a href="?" class="btn btn-sm btn-outline-secondary">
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
                    <th>КОД</th>
                    <th>Етикет</th>
                    <th>Материал</th>
                    <th>Количество</th>
                    <th>Цена €/1000</th>
                    <th>Произход</th>
                    <th>Дата</th>
                    <th>Статус</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($labels)): ?>
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">
                        Няма етикети
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($labels as $label): 
                    $status = $label['status'] ?: 'available'; // Default за стари записи
                    $statusColors = [
                        'available' => 'success',
                        'reserved' => 'warning',
                        'sold' => 'secondary'
                    ];
                    $statusLabels = [
                        'available' => 'Налични',
                        'reserved' => 'Резервирани',
                        'sold' => 'Продадени'
                    ];
                    $statusColor = $statusColors[$status] ?? 'secondary';
                    $statusLabel = $statusLabels[$status] ?? $status;
                ?>
                <tr>
                    <td><strong><?= e($label['code']) ?></strong></td>
                    <td>
                        <?php if ($label['template_name']): ?>
                            <?= e($label['template_name']) ?>
                            <?php if ($label['template_width'] && $label['template_height']): ?>
                            <br><small class="text-muted">
                                <?= fNum($label['template_width'], 0) ?>×<?= fNum($label['template_height'], 0) ?>мм
                            </small>
                            <?php endif; ?>
                        <?php elseif (!empty($label['name'])): ?>
                            <?= e($label['name']) ?>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($label['material_name']): ?>
                            <?= e($label['material_name']) ?>
                            <br><small class="text-muted"><?= e($label['category_name']) ?></small>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <strong>
                            <?php if (!empty($label['quantity'])): ?>
                                <?= number_format($label['quantity']) ?> бр.
                            <?php elseif (!empty($label['stock_rolls'])): ?>
                                <?= number_format($label['stock_rolls']) ?> ролки
                            <?php else: ?>
                                0
                            <?php endif; ?>
                        </strong>
                    </td>
                    <td>
                        <?php if (!empty($label['price_per_1000'])): ?>
                            €<?= fNum($label['price_per_1000'], 2) ?>
                        <?php elseif (!empty($label['cost_per_label'])): ?>
                            €<?= fNum($label['cost_per_label'] * 1000, 2) ?>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($label['work_order_id']): ?>
                            <span class="badge bg-primary">
                                <i class="bi bi-gear-fill"></i> <?= e($label['origin']) ?>
                            </span>
                        <?php else: ?>
                            <span class="badge bg-info">
                                <i class="bi bi-truck"></i> <?= e($label['origin'] ?: 'Доставка') ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php 
                        $displayDate = $label['production_date'] ?: date('Y-m-d', strtotime($label['created_at']));
                        echo date('d.m.Y', strtotime($displayDate)); 
                        ?>
                    </td>
                    <td>
                        <span class="badge bg-<?= $statusColor ?>">
                            <?= $statusLabel ?>
                        </span>
                    </td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <button class="btn btn-outline-primary btn-edit-label" 
                                    data-id="<?= $label['id'] ?>"
                                    title="Редакция">
                                <i class="bi bi-pencil"></i>
                            </button>
                            
                            <form method="POST" class="d-inline" 
                                  onsubmit="return confirm('Сигурни ли сте?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $label['id'] ?>">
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

<!-- Modal: Add Label -->
<div class="modal fade" id="modalAdd">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="is_new_template" id="isNewTemplate" value="0">
                
                <div class="modal-header">
                    <h5 class="modal-title">Добави етикети</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle me-2"></i>
                        Използвай тази форма за добавяне на доставени готови етикети.
                        Етикети от производство се добавят автоматично при завършване на работна карта.
                    </div>
                    
                    <div class="row g-3">
                        <!-- КОД -->
                        <div class="col-md-6">
                            <label class="form-label">КОД</label>
                            <input type="text" name="code" class="form-control" 
                                   placeholder="Автоматичен ако е празно">
                            <small class="text-muted">Остави празно за автоматично генериране</small>
                        </div>
                        
                        <!-- Етикет Template -->
                        <div class="col-md-6">
                            <label class="form-label">Етикет *</label>
                            <select name="template_id" id="templateSelect" class="form-select" required>
                                <option value="">-- Избери етикет --</option>
                                <option value="new">➕ Нов етикет</option>
                                <?php foreach ($templates as $tpl): ?>
                                <option value="<?= $tpl['id'] ?>">
                                    <?= e($tpl['name']) ?>
                                    <?php if ($tpl['width'] && $tpl['height']): ?>
                                        (<?= fNum($tpl['width'], 0) ?>×<?= fNum($tpl['height'], 0) ?>мм)
                                    <?php endif; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Нов етикет секция (hidden by default) -->
                        <div id="newTemplateSection" style="display: none;">
                            <div class="col-12">
                                <hr>
                                <h6 class="text-primary"><i class="bi bi-plus-circle"></i> Нов етикет template</h6>
                            </div>
                            
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label">Име на етикет *</label>
                                    <input type="text" name="template_name" id="templateName" class="form-control" 
                                           placeholder="Напр: 100/72/пг/1/76/2000">
                                </div>
                                
                                <div class="col-md-3">
                                    <label class="form-label">Широчина (мм) *</label>
                                    <input type="number" name="width" id="templateWidth" class="form-control" 
                                           step="0.01" min="0" placeholder="100">
                                </div>
                                
                                <div class="col-md-3">
                                    <label class="form-label">Височина (мм) *</label>
                                    <input type="number" name="height" id="templateHeight" class="form-control" 
                                           step="0.01" min="0" placeholder="72">
                                </div>
                                
                                <div class="col-md-3">
                                    <label class="form-label">Gap редове (мм) *</label>
                                    <input type="number" name="gap" id="templateGap" class="form-control" 
                                           step="0.0001" min="0" placeholder="2.6125" value="2.6125">
                                </div>
                                
                                <div class="col-md-3">
                                    <label class="form-label">Етикети на ред *</label>
                                    <input type="number" name="across" id="templateAcross" class="form-control" 
                                           min="1" max="10" placeholder="1" value="1">
                                </div>
                                
                                <div class="col-md-4">
                                    <label class="form-label">Бр. етикети в ролка *</label>
                                    <input type="number" name="labels_per_roll" id="templateLabelsPerRoll" class="form-control" 
                                           min="1" placeholder="2000">
                                </div>
                                
                                <div class="col-md-4">
                                    <label class="form-label">Шпула (мм) *</label>
                                    <select name="core_diameter" id="templateCore" class="form-select">
                                        <option value="25">25мм</option>
                                        <option value="40">40мм</option>
                                        <option value="76" selected>76мм</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-4">
                                    <label class="form-label">Категория материал *</label>
                                    <select name="material_category_id" id="templateMaterialCategory" class="form-select">
                                        <option value="">-- Избери --</option>
                                        <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>">
                                            <?= e($cat['name']) ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="col-12">
                                <hr>
                                <h6 class="text-secondary"><i class="bi bi-box"></i> Детайли за склада</h6>
                            </div>
                        </div>
                        
                        <!-- Материал -->
                        <div class="col-md-6">
                            <label class="form-label">Материал *</label>
                            <select name="material_id" class="form-select" required>
                                <option value="">-- Избери материал --</option>
                                <?php foreach ($materials as $mat): ?>
                                <option value="<?= $mat['id'] ?>">
                                    <?= e($mat['category_name']) ?> - <?= e($mat['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Количество -->
                        <div class="col-md-6">
                            <label class="form-label">Количество (бр.) *</label>
                            <input type="number" name="quantity" class="form-control" required
                                   min="1" placeholder="50000">
                        </div>
                        
                        <!-- Цена -->
                        <div class="col-md-6">
                            <label class="form-label">Цена €/1000 бр. *</label>
                            <input type="number" name="price_per_1000" class="form-control" required
                                   step="0.01" min="0" placeholder="2.30">
                        </div>
                        
                        <!-- Доставчик -->
                        <div class="col-md-6">
                            <label class="form-label">Доставчик</label>
                            <input type="text" name="supplier" class="form-control" 
                                   placeholder="Име на доставчик">
                        </div>
                        
                        <!-- Дата -->
                        <div class="col-md-12">
                            <label class="form-label">Дата на доставка</label>
                            <input type="date" name="production_date" class="form-control"
                                   value="<?= date('Y-m-d') ?>">
                        </div>
                        
                        <!-- Бележки -->
                        <div class="col-12">
                            <label class="form-label">Бележки</label>
                            <textarea name="notes" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-navy">Запази</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Toggle new template fields
document.getElementById('templateSelect').addEventListener('change', function() {
    const isNew = this.value === 'new';
    const newSection = document.getElementById('newTemplateSection');
    const isNewInput = document.getElementById('isNewTemplate');
    
    if (isNew) {
        newSection.style.display = 'block';
        isNewInput.value = '1';
        
        // Make new template fields required
        document.getElementById('templateName').required = true;
        document.getElementById('templateWidth').required = true;
        document.getElementById('templateHeight').required = true;
        document.getElementById('templateGap').required = true;
        document.getElementById('templateAcross').required = true;
        document.getElementById('templateLabelsPerRoll').required = true;
        document.getElementById('templateCore').required = true;
        document.getElementById('templateMaterialCategory').required = true;
    } else {
        newSection.style.display = 'none';
        isNewInput.value = '0';
        
        // Remove required from new template fields
        document.getElementById('templateName').required = false;
        document.getElementById('templateWidth').required = false;
        document.getElementById('templateHeight').required = false;
        document.getElementById('templateGap').required = false;
        document.getElementById('templateAcross').required = false;
        document.getElementById('templateLabelsPerRoll').required = false;
        document.getElementById('templateCore').required = false;
        document.getElementById('templateMaterialCategory').required = false;
    }
});
</script>

<!-- Modal: Edit Label -->
<div class="modal fade" id="modalEdit">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Редакция на етикет</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="editLabelContent">
                    <!-- Ще се попълни от JavaScript -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-navy">Запази промените</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let labelsData = <?= json_encode($labels) ?>;
let templatesData = <?= json_encode($templates) ?>;
let materialsData = <?= json_encode($materials) ?>;

// Event listeners
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.btn-edit-label').forEach(btn => {
        btn.addEventListener('click', function() {
            const labelId = parseInt(this.dataset.id);
            editLabel(labelId);
        });
    });
});

function editLabel(id) {
    const label = labelsData.find(l => l.id == id);
    if (!label) return;
    
    let html = '<input type="hidden" name="action" value="edit">';
    html += '<input type="hidden" name="id" value="' + id + '">';
    html += '<div class="row g-3">';
    
    html += '<div class="col-md-6"><label class="form-label">КОД *</label>';
    html += '<input type="text" name="code" class="form-control" value="' + (label.code || '') + '" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Етикет *</label>';
    html += '<select name="template_id" class="form-select" required>';
    templatesData.forEach(tpl => {
        const selected = tpl.id == label.template_id ? ' selected' : '';
        html += `<option value="${tpl.id}"${selected}>${tpl.name} (${tpl.width}×${tpl.height}мм)</option>`;
    });
    html += '</select></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Материал *</label>';
    html += '<select name="material_id" class="form-select" required>';
    materialsData.forEach(mat => {
        const selected = mat.id == label.material_id ? ' selected' : '';
        html += `<option value="${mat.id}"${selected}>${mat.category_name} - ${mat.name}</option>`;
    });
    html += '</select></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Количество (бр.) *</label>';
    html += '<input type="number" name="quantity" class="form-control" value="' + label.quantity + '" required min="0"></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Цена €/1000 бр. *</label>';
    html += '<input type="number" name="price_per_1000" class="form-control" value="' + label.price_per_1000 + '" step="0.01" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Доставчик</label>';
    html += '<input type="text" name="supplier" class="form-control" value="' + (label.supplier || '') + '"';
    if (label.work_order_id) {
        html += ' readonly title="От работна карта"';
    }
    html += '></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Дата</label>';
    html += '<input type="date" name="production_date" class="form-control" value="' + label.production_date + '"></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Статус *</label>';
    html += '<select name="status" class="form-select" required>';
    html += '<option value="available"' + (label.status == 'available' ? ' selected' : '') + '>Налични</option>';
    html += '<option value="reserved"' + (label.status == 'reserved' ? ' selected' : '') + '>Резервирани</option>';
    html += '<option value="sold"' + (label.status == 'sold' ? ' selected' : '') + '>Продадени</option>';
    html += '</select></div>';
    
    html += '<div class="col-12"><label class="form-label">Бележки</label>';
    html += '<textarea name="notes" class="form-control" rows="2">' + (label.notes || '') + '</textarea></div>';
    
    html += '</div>';
    
    document.getElementById('editLabelContent').innerHTML = html;
    new bootstrap.Modal(document.getElementById('modalEdit')).show();
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
