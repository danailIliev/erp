<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN, ROLE_OFFICE);

$pageTitle = 'Клиенти';
$db = getDB();

// ========== POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    if ($action === 'add') {
        $name = post('name');
        $vat = post('vat');
        $email = post('email');
        $phone = post('phone');
        $address = post('address');
        $notes = post('notes');
        
        $errors = validateRequired(['name' => 'Име'], $_POST);
        
        if (empty($errors)) {
            try {
                $db->prepare(
                    "INSERT INTO clients (name, vat, email, phone, address, notes)
                     VALUES (?, ?, ?, ?, ?, ?)"
                )->execute([$name, $vat, $email, $phone, $address, $notes]);
                
                setFlash('success', 'Клиентът е добавен успешно!');
            } catch (PDOException $e) {
                setFlash('danger', 'Грешка: ' . $e->getMessage());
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
        $name = post('name');
        $vat = post('vat');
        $email = post('email');
        $phone = post('phone');
        $address = post('address');
        $notes = post('notes');
        
        try {
            $db->prepare(
                "UPDATE clients 
                 SET name = ?, vat = ?, email = ?, 
                     phone = ?, address = ?, notes = ?
                 WHERE id = ?"
            )->execute([$name, $vat, $email, $phone, $address, $notes, $id]);
            
            setFlash('success', 'Клиентът е обновен успешно!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'delete') {
        $id = (int)post('id');
        
        try {
            $db->prepare("DELETE FROM clients WHERE id = ?")->execute([$id]);
            setFlash('success', 'Клиентът е изтрит.');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка при изтриване. Клиентът може да има свързани записи.');
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
}

// ========== GET DATA ==========

$search = get('search', '');

$sql = "SELECT c.*,
               (SELECT COUNT(*) FROM orders WHERE client_id = c.id) AS orders_count,
               (SELECT COUNT(*) FROM sales WHERE client_id = c.id) AS sales_count,
               (SELECT SUM(total_price) FROM sales WHERE client_id = c.id) AS total_revenue
        FROM clients c
        WHERE 1=1";

$params = [];

if ($search) {
    $sql .= " AND (c.name LIKE ? OR c.company LIKE ? OR c.email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY c.name";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$clients = $stmt->fetchAll();

// Stats
$stats = $db->query(
    "SELECT 
        COUNT(*) AS total_clients,
        COUNT(DISTINCT o.client_id) AS active_clients,
        SUM(s.total_price) AS total_revenue
     FROM clients c
     LEFT JOIN orders o ON o.client_id = c.id
     LEFT JOIN sales s ON s.client_id = c.id"
)->fetch();

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1><i class="bi bi-people-fill"></i> <?= $pageTitle ?></h1>
        <p class="text-muted">Управление на клиенти и ценови листи</p>
    </div>
    <button class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#modalAdd">
        <i class="bi bi-plus-lg"></i> Нов клиент
    </button>
</div>

<!-- Stats -->
<div class="row mb-4">
    <div class="col-md-4">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Общо клиенти</p>
                        <h3 class="mb-0"><?= number_format($stats['total_clients'] ?: 0) ?></h3>
                    </div>
                    <i class="bi bi-people fs-1 text-primary"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Активни клиенти</p>
                        <h3 class="mb-0"><?= number_format($stats['active_clients'] ?: 0) ?></h3>
                    </div>
                    <i class="bi bi-person-check fs-1 text-success"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <p class="text-muted mb-1">Общ оборот</p>
                        <h3 class="mb-0 text-success">€<?= number_format($stats['total_revenue'] ?: 0, 2) ?></h3>
                    </div>
                    <i class="bi bi-currency-euro fs-1 text-warning"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <div class="input-group">
                    <input type="text" name="search" class="form-control" 
                           placeholder="Име, компания, email..." value="<?= e($search) ?>">
                    <button type="submit" class="btn btn-outline-secondary">
                        <i class="bi bi-search"></i>
                    </button>
                </div>
            </div>
            
            <?php if ($search): ?>
            <div class="col-auto">
                <a href="?" class="btn btn-outline-secondary">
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
                    <th>Клиент</th>
                    <th>Контакти</th>
                    <th>Поръчки</th>
                    <th>Продажби</th>
                    <th>Оборот</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($clients)): ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">
                        Няма клиенти
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($clients as $client): ?>
                <tr>
                    <td>
                        <strong><?= e($client['name']) ?></strong>
                        <?php if ($client['vat']): ?>
                        <br><small class="text-muted">ДДС: <?= e($client['vat']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($client['email']): ?>
                        <i class="bi bi-envelope"></i> <?= e($client['email']) ?><br>
                        <?php endif; ?>
                        <?php if ($client['phone']): ?>
                        <i class="bi bi-telephone"></i> <?= e($client['phone']) ?>
                        <?php endif; ?>
                        <?php if (!$client['email'] && !$client['phone']): ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($client['orders_count'] > 0): ?>
                        <span class="badge bg-primary"><?= $client['orders_count'] ?></span>
                        <?php else: ?>
                        <span class="text-muted">0</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($client['sales_count'] > 0): ?>
                        <span class="badge bg-success"><?= $client['sales_count'] ?></span>
                        <?php else: ?>
                        <span class="text-muted">0</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($client['total_revenue'] > 0): ?>
                        <strong class="text-success">€<?= number_format($client['total_revenue'], 2) ?></strong>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <a href="client_detail.php?id=<?= $client['id'] ?>" 
                               class="btn btn-outline-info" title="Детайли и цени">
                                <i class="bi bi-card-list"></i>
                            </a>
                            <button class="btn btn-outline-primary btn-edit-client" 
                                    data-id="<?= $client['id'] ?>"
                                    title="Редакция">
                                <i class="bi bi-pencil"></i>
                            </button>
                            
                            <form method="POST" class="d-inline" 
                                  onsubmit="return confirm('Сигурни ли сте? Това ще изтрие и всички цени на клиента!')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $client['id'] ?>">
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

<!-- Modal: Add Client -->
<div class="modal fade" id="modalAdd">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="modal-header">
                    <h5 class="modal-title">Нов клиент</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="form-label">Име *</label>
                            <input type="text" name="name" class="form-control" required
                                   placeholder="Име на клиент/фирма">
                        </div>
                        
                        <div class="col-md-12">
                            <label class="form-label">ДДС номер</label>
                            <input type="text" name="vat" class="form-control" 
                                   placeholder="BG123456789">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" 
                                   placeholder="email@example.com">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Телефон</label>
                            <input type="text" name="phone" class="form-control" 
                                   placeholder="+359 123 456 789">
                        </div>
                        
                        <div class="col-12">
                            <label class="form-label">Адрес</label>
                            <textarea name="address" class="form-control" rows="2"
                                      placeholder="Пълен адрес"></textarea>
                        </div>
                        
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

<!-- Modal: Edit Client -->
<div class="modal fade" id="modalEdit">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Редакция на клиент</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="editClientContent">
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
let clientsData = <?= json_encode($clients) ?>;

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.btn-edit-client').forEach(btn => {
        btn.addEventListener('click', function() {
            const clientId = parseInt(this.dataset.id);
            editClient(clientId);
        });
    });
});

function editClient(id) {
    const client = clientsData.find(c => c.id == id);
    if (!client) return;
    
    let html = '<input type="hidden" name="action" value="edit">';
    html += '<input type="hidden" name="id" value="' + id + '">';
    html += '<div class="row g-3">';
    
    html += '<div class="col-md-12"><label class="form-label">Име *</label>';
    html += '<input type="text" name="name" class="form-control" value="' + (client.name || '') + '" required></div>';
    
    html += '<div class="col-md-12"><label class="form-label">ДДС номер</label>';
    html += '<input type="text" name="vat" class="form-control" value="' + (client.vat || '') + '"></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Email</label>';
    html += '<input type="email" name="email" class="form-control" value="' + (client.email || '') + '"></div>';
    
    html += '<div class="col-md-6"><label class="form-label">Телефон</label>';
    html += '<input type="text" name="phone" class="form-control" value="' + (client.phone || '') + '"></div>';
    
    html += '<div class="col-12"><label class="form-label">Адрес</label>';
    html += '<textarea name="address" class="form-control" rows="2">' + (client.address || '') + '</textarea></div>';
    
    html += '<div class="col-12"><label class="form-label">Бележки</label>';
    html += '<textarea name="notes" class="form-control" rows="2">' + (client.notes || '') + '</textarea></div>';
    
    html += '</div>';
    
    document.getElementById('editClientContent').innerHTML = html;
    new bootstrap.Modal(document.getElementById('modalEdit')).show();
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
