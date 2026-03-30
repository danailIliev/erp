<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$pageTitle = 'Категории и Артикули';
$db = getDB();

// Тип: materials или ribbons
$type = get('type', 'materials');

// ========== POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    // КАТЕГОРИИ
    if ($action === 'add_category') {
        $name = post('name');
        $description = post('description');
        $categoryType = post('category_type');
        
        $table = $categoryType === 'materials' ? 'material_categories' : 'ribbon_categories';
        
        try {
            $db->prepare("INSERT INTO $table (name, description) VALUES (?, ?)")
               ->execute([$name, $description]);
            setFlash('success', 'Категорията е добавена успешно!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=' . $categoryType);
    }
    
    elseif ($action === 'edit_category') {
        $id = (int)post('id');
        $name = post('name');
        $description = post('description');
        $categoryType = post('category_type');
        
        $table = $categoryType === 'materials' ? 'material_categories' : 'ribbon_categories';
        
        try {
            $db->prepare("UPDATE $table SET name = ?, description = ? WHERE id = ?")
               ->execute([$name, $description, $id]);
            setFlash('success', 'Категорията е обновена!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=' . $categoryType);
    }
    
    elseif ($action === 'delete_category') {
        $id = (int)post('id');
        $categoryType = post('category_type');
        
        $table = $categoryType === 'materials' ? 'material_categories' : 'ribbon_categories';
        
        try {
            $db->prepare("DELETE FROM $table WHERE id = ?")->execute([$id]);
            setFlash('success', 'Категорията е изтрита.');
        } catch (PDOException $e) {
            setFlash('danger', 'Не може да се изтрие категория с артикули.');
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=' . $categoryType);
    }
    
    // АРТИКУЛИ
    elseif ($action === 'add_article') {
        $categoryId = (int)post('category_id');
        $code = post('code');
        $name = post('name');
        $manufacturer = post('manufacturer');
        $adhesive = post('adhesive');
        $liner = post('liner');
        $notes = post('notes');
        $articleType = post('article_type');
        
        // Файл
        $specFile = null;
        if (!empty($_FILES['spec_file']['name'])) {
            $specFile = uploadFile($_FILES['spec_file'], 'specs');
        }
        
        $table = $articleType === 'materials' ? 'raw_materials' : 'ribbon_types';
        
        try {
            if ($articleType === 'materials') {
                $db->prepare(
                    "INSERT INTO $table (category_id, code, name, manufacturer, adhesive, liner, spec_file, notes) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([$categoryId, $code, $name, $manufacturer, $adhesive, $liner, $specFile, $notes]);
            } else {
                $db->prepare(
                    "INSERT INTO $table (category_id, code, name, manufacturer, spec_file, notes) 
                     VALUES (?, ?, ?, ?, ?, ?)"
                )->execute([$categoryId, $code, $name, $manufacturer, $specFile, $notes]);
            }
            
            setFlash('success', 'Артикулът е добавен успешно!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=' . $articleType);
    }
    
    elseif ($action === 'edit_article') {
        $id = (int)post('id');
        $categoryId = (int)post('category_id');
        $code = post('code');
        $name = post('name');
        $manufacturer = post('manufacturer');
        $adhesive = post('adhesive');
        $liner = post('liner');
        $notes = post('notes');
        $articleType = post('article_type');
        
        // Файл
        $specFile = null;
        if (!empty($_FILES['spec_file']['name'])) {
            $specFile = uploadFile($_FILES['spec_file'], 'specs');
        }
        
        $table = $articleType === 'materials' ? 'raw_materials' : 'ribbon_types';
        
        try {
            if ($specFile) {
                // С нов файл
                if ($articleType === 'materials') {
                    $db->prepare(
                        "UPDATE $table SET category_id = ?, code = ?, name = ?, manufacturer = ?, 
                                          adhesive = ?, liner = ?, spec_file = ?, notes = ? 
                         WHERE id = ?"
                    )->execute([$categoryId, $code, $name, $manufacturer, $adhesive, $liner, $specFile, $notes, $id]);
                } else {
                    $db->prepare(
                        "UPDATE $table SET category_id = ?, code = ?, name = ?, manufacturer = ?, 
                                          spec_file = ?, notes = ? 
                         WHERE id = ?"
                    )->execute([$categoryId, $code, $name, $manufacturer, $specFile, $notes, $id]);
                }
            } else {
                // Без нов файл
                if ($articleType === 'materials') {
                    $db->prepare(
                        "UPDATE $table SET category_id = ?, code = ?, name = ?, manufacturer = ?, 
                                          adhesive = ?, liner = ?, notes = ? 
                         WHERE id = ?"
                    )->execute([$categoryId, $code, $name, $manufacturer, $adhesive, $liner, $notes, $id]);
                } else {
                    $db->prepare(
                        "UPDATE $table SET category_id = ?, code = ?, name = ?, manufacturer = ?, notes = ? 
                         WHERE id = ?"
                    )->execute([$categoryId, $code, $name, $manufacturer, $notes, $id]);
                }
            }
            
            setFlash('success', 'Артикулът е обновен!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=' . $articleType);
    }
    
    elseif ($action === 'delete_article') {
        $id = (int)post('id');
        $articleType = post('article_type');
        
        $table = $articleType === 'materials' ? 'raw_materials' : 'ribbon_types';
        
        try {
            $db->prepare("DELETE FROM $table WHERE id = ?")->execute([$id]);
            setFlash('success', 'Артикулът е изтрит.');
        } catch (PDOException $e) {
            setFlash('danger', 'Не може да се изтрие артикул с рулони.');
        }
        
        redirect($_SERVER['PHP_SELF'] . '?type=' . $articleType);
    }
}

// ========== GET DATA ==========

if ($type === 'materials') {
    $categories = $db->query(
        "SELECT c.*, COUNT(a.id) AS articles_count
         FROM material_categories c
         LEFT JOIN raw_materials a ON a.category_id = c.id
         GROUP BY c.id
         ORDER BY c.name"
    )->fetchAll();
    
    $articles = $db->query(
        "SELECT a.*, c.name AS category_name
         FROM raw_materials a
         JOIN material_categories c ON c.id = a.category_id
         ORDER BY c.name, a.name"
    )->fetchAll();
} else {
    $categories = $db->query(
        "SELECT c.*, COUNT(a.id) AS articles_count
         FROM ribbon_categories c
         LEFT JOIN ribbon_types a ON a.category_id = c.id
         GROUP BY c.id
         ORDER BY c.name"
    )->fetchAll();
    
    $articles = $db->query(
        "SELECT a.*, c.name AS category_name
         FROM ribbon_types a
         JOIN ribbon_categories c ON c.id = a.category_id
         ORDER BY c.name, a.name"
    )->fetchAll();
}

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-folder me-2"></i><?= $pageTitle ?></h1>
</div>

<?php renderFlash(); ?>

<!-- Type Selector -->
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $type === 'materials' ? 'active' : '' ?>" 
           href="?type=materials">
            <i class="bi bi-circle me-1"></i>Материали
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $type === 'ribbons' ? 'active' : '' ?>" 
           href="?type=ribbons">
            <i class="bi bi-upc-scan me-1"></i>Ленти
        </a>
    </li>
</ul>

<div class="row g-4">
    <!-- КАТЕГОРИИ -->
    <div class="col-md-5">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-folder me-2"></i>Категории</span>
                <button class="btn btn-sm btn-navy" data-bs-toggle="modal" data-bs-target="#modalAddCategory">
                    <i class="bi bi-plus-lg me-1"></i>Добави
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Име</th>
                            <th>Артикули</th>
                            <th width="80">Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($categories)): ?>
                        <tr>
                            <td colspan="3" class="text-center text-muted py-3">
                                Няма категории
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td>
                                <strong><?= e($cat['name']) ?></strong>
                                <?php if ($cat['description']): ?>
                                <br><small class="text-muted"><?= e($cat['description']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= $cat['articles_count'] ?></td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <button class="btn btn-outline-primary" 
                                            onclick="editCategory(<?= $cat['id'] ?>, '<?= e($cat['name']) ?>', '<?= e($cat['description']) ?>', '<?= $type ?>')"
                                            title="Редакция">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form method="POST" class="d-inline" 
                                          onsubmit="return confirm('Сигурни ли сте?')">
                                        <input type="hidden" name="action" value="delete_category">
                                        <input type="hidden" name="id" value="<?= $cat['id'] ?>">
                                        <input type="hidden" name="category_type" value="<?= $type ?>">
                                        <button type="submit" class="btn btn-outline-danger">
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
    
    <!-- АРТИКУЛИ -->
    <div class="col-md-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-tags me-2"></i>Артикули</span>
                <button class="btn btn-sm btn-amber" data-bs-toggle="modal" data-bs-target="#modalAddArticle">
                    <i class="bi bi-plus-lg me-1"></i>Добави
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Код</th>
                            <th>Име</th>
                            <th>Категория</th>
                            <th>Производител</th>
                            <th width="80">Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($articles)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-3">
                                Няма артикули
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($articles as $art): ?>
                        <tr>
                            <td><code><?= e($art['code']) ?></code></td>
                            <td><?= e($art['name']) ?></td>
                            <td><?= e($art['category_name']) ?></td>
                            <td><?= e($art['manufacturer']) ?></td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <button class="btn btn-outline-primary" 
                                            onclick="editArticle(<?= $art['id'] ?>, '<?= $type ?>')"
                                            title="Редакция">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form method="POST" class="d-inline" 
                                          onsubmit="return confirm('Сигурни ли сте?')">
                                        <input type="hidden" name="action" value="delete_article">
                                        <input type="hidden" name="id" value="<?= $art['id'] ?>">
                                        <input type="hidden" name="article_type" value="<?= $type ?>">
                                        <button type="submit" class="btn btn-outline-danger">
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
</div>

<!-- Modal: Add Category -->
<div class="modal fade" id="modalAddCategory">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Добавяне на категория</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_category">
                    <input type="hidden" name="category_type" value="<?= $type ?>">
                    
                    <div class="mb-3">
                        <label class="form-label">Име *</label>
                        <input type="text" name="name" class="form-control" required
                               placeholder="напр. Полугланц, Wax">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Описание</label>
                        <textarea name="description" class="form-control" rows="2"></textarea>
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

<!-- Modal: Add Article -->
<div class="modal fade" id="modalAddArticle">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title">Добавяне на артикул</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_article">
                    <input type="hidden" name="article_type" value="<?= $type ?>">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Категория *</label>
                            <select name="category_id" class="form-select" required>
                                <option value="">-- Избери --</option>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Продуктов код *</label>
                            <input type="text" name="code" class="form-control" required>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Име артикул *</label>
                            <input type="text" name="name" class="form-control" required
                                   placeholder="напр. Полугланц FE">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Производител</label>
                            <input type="text" name="manufacturer" class="form-control"
                                   placeholder="напр. Fedrigoni">
                        </div>
                        
                        <?php if ($type === 'materials'): ?>
                        <div class="col-md-6">
                            <label class="form-label">Лепило</label>
                            <input type="text" name="adhesive" class="form-control">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Глазина/Подложка</label>
                            <input type="text" name="liner" class="form-control">
                        </div>
                        <?php endif; ?>
                        
                        <div class="col-md-6">
                            <label class="form-label">Спецификация (PDF)</label>
                            <input type="file" name="spec_file" class="form-control" accept=".pdf">
                        </div>
                        
                        <div class="col-12">
                            <label class="form-label">Бележки</label>
                            <textarea name="notes" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-amber">Запази</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Edit Category -->
<div class="modal fade" id="modalEditCategory">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="formEditCategory">
                <div class="modal-header">
                    <h5 class="modal-title">Редакция на категория</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit_category">
                    <input type="hidden" name="id" id="editCategoryId">
                    <input type="hidden" name="category_type" id="editCategoryType">
                    
                    <div class="mb-3">
                        <label class="form-label">Име *</label>
                        <input type="text" name="name" id="editCategoryName" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Описание</label>
                        <textarea name="description" id="editCategoryDescription" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-navy">Запази промените</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Edit Article -->
<div class="modal fade" id="modalEditArticle">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data" id="formEditArticle">
                <div class="modal-header">
                    <h5 class="modal-title">Редакция на артикул</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="editArticleContent">
                    <!-- Ще се попълни от JavaScript -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-amber">Запази промените</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let articlesData = <?= json_encode($articles) ?>;
let categoriesData = <?= json_encode($categories) ?>;

function editCategory(id, name, description, type) {
    document.getElementById('editCategoryId').value = id;
    document.getElementById('editCategoryName').value = name;
    document.getElementById('editCategoryDescription').value = description || '';
    document.getElementById('editCategoryType').value = type;
    new bootstrap.Modal(document.getElementById('modalEditCategory')).show();
}

function editArticle(id, type) {
    const article = articlesData.find(a => a.id == id);
    if (!article) return;
    
    let html = '<input type="hidden" name="action" value="edit_article">';
    html += '<input type="hidden" name="id" value="' + id + '">';
    html += '<input type="hidden" name="article_type" value="' + type + '">';
    html += '<div class="row g-3">';
    
    html += '<div class="col-md-6"><label class="form-label">Категория *</label>';
    html += '<select name="category_id" class="form-select" required>';
    categoriesData.forEach(cat => {
        html += '<option value="' + cat.id + '"' + (cat.id == article.category_id ? ' selected' : '') + '>' + cat.name + '</option>';
    });
    html += '</select></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Продуктов код *</label>';
    html += '<input type="text" name="code" class="form-control" value="' + (article.code || '') + '" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Име артикул *</label>';
    html += '<input type="text" name="name" class="form-control" value="' + (article.name || '') + '" required></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Производител</label>';
    html += '<input type="text" name="manufacturer" class="form-control" value="' + (article.manufacturer || '') + '"></div>';
    
    if (type === 'materials') {
        html += '<div class="col-md-6"><label class="form-label">Лепило</label>';
        html += '<input type="text" name="adhesive" class="form-control" value="' + (article.adhesive || '') + '"></div>';
        
        html += '<div class="col-md-6"><label class="form-label">Глазина/Подложка</label>';
        html += '<input type="text" name="liner" class="form-control" value="' + (article.liner || '') + '"></div>';
    }
    
    html += '<div class="col-md-6"><label class="form-label">Спецификация (PDF)</label>';
    html += '<input type="file" name="spec_file" class="form-control" accept=".pdf"></div>';
    
    html += '<div class="col-12"><label class="form-label">Бележки</label>';
    html += '<textarea name="notes" class="form-control" rows="2">' + (article.notes || '') + '</textarea></div>';
    
    html += '</div>';
    
    document.getElementById('editArticleContent').innerHTML = html;
    new bootstrap.Modal(document.getElementById('modalEditArticle')).show();
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
