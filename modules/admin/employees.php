<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();
requireRole(ROLE_ADMIN); // Само admin може да управлява служители

$pageTitle = 'Управление на служители';
$db = getDB();

// ========== POST ACTIONS ==========

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    
    if ($action === 'add_employee') {
        $username = post('username');
        $password = post('password');
        $pin = post('pin');
        $firstName = post('first_name');
        $lastName = post('last_name');
        $role = post('role');
        $phone = post('phone');
        $email = post('email');
        
        // Validate
        if (strlen($username) < 3) {
            setFlash('danger', 'Username трябва да е поне 3 символа!');
            redirect($_SERVER['PHP_SELF']);
        }
        
        if (strlen($password) < 6) {
            setFlash('danger', 'Паролата трябва да е поне 6 символа!');
            redirect($_SERVER['PHP_SELF']);
        }
        
        if ($pin && !preg_match('/^\d{4}$/', $pin)) {
            setFlash('danger', 'PIN трябва да е точно 4 цифри!');
            redirect($_SERVER['PHP_SELF']);
        }
        
        // Check if username exists
        $exists = $db->prepare("SELECT id FROM employees WHERE username = ?");
        $exists->execute([$username]);
        if ($exists->fetch()) {
            setFlash('danger', 'Username вече съществува!');
            redirect($_SERVER['PHP_SELF']);
        }
        
        try {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            
            $db->prepare(
                "INSERT INTO employees (username, password, pin, first_name, last_name, role, phone, email)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $username, $hashedPassword, $pin ?: null, $firstName, $lastName, 
                $role, $phone ?: null, $email ?: null
            ]);
            
            setFlash('success', 'Служителят е добавен успешно!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'edit_employee') {
        $id = (int)post('id');
        $username = post('username');
        $pin = post('pin');
        $firstName = post('first_name');
        $lastName = post('last_name');
        $role = post('role');
        $phone = post('phone');
        $email = post('email');
        
        // Validate
        if ($pin && !preg_match('/^\d{4}$/', $pin)) {
            setFlash('danger', 'PIN трябва да е точно 4 цифри!');
            redirect($_SERVER['PHP_SELF']);
        }
        
        try {
            $db->prepare(
                "UPDATE employees 
                 SET username = ?, pin = ?, first_name = ?, last_name = ?, 
                     role = ?, phone = ?, email = ?
                 WHERE id = ?"
            )->execute([
                $username, $pin ?: null, $firstName, $lastName, 
                $role, $phone ?: null, $email ?: null, $id
            ]);
            
            setFlash('success', 'Служителят е обновен!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'toggle_status') {
        $id = (int)post('id');
        $newStatus = (int)post('status');
        
        try {
            $db->prepare("UPDATE employees SET is_active = ? WHERE id = ?")->execute([$newStatus, $id]);
            
            $statusText = $newStatus ? 'активиран' : 'деактивиран';
            setFlash('success', "Служителят е {$statusText}!");
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
    
    elseif ($action === 'reset_password') {
        $id = (int)post('id');
        $newPassword = post('new_password');
        
        if (strlen($newPassword) < 6) {
            setFlash('danger', 'Паролата трябва да е поне 6 символа!');
            redirect($_SERVER['PHP_SELF']);
        }
        
        try {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $db->prepare("UPDATE employees SET password = ? WHERE id = ?")->execute([$hashedPassword, $id]);
            
            setFlash('success', 'Паролата е променена успешно!');
        } catch (PDOException $e) {
            setFlash('danger', 'Грешка: ' . $e->getMessage());
        }
        
        redirect($_SERVER['PHP_SELF']);
    }
}

// ========== FILTERS & SEARCH ==========

$search = get('search', '');
$filterRole = get('role', '');
$filterStatus = get('status', '');

$query = "SELECT * FROM employees WHERE 1=1";
$params = [];

if ($search) {
    $query .= " AND (first_name LIKE ? OR last_name LIKE ? OR username LIKE ? OR email LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);
}

if ($filterRole) {
    $query .= " AND role = ?";
    $params[] = $filterRole;
}

if ($filterStatus !== '') {
    $query .= " AND is_active = ?";
    $params[] = (int)$filterStatus;
}

$query .= " ORDER BY created_at DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$employees = $stmt->fetchAll();

// Role names
$roleNames = [
    'admin' => 'Администратор',
    'office' => 'Офис',
    'operator' => 'Оператор',
    'sales' => 'Търговец'
];

include __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <h1><i class="bi bi-people-fill me-2"></i><?= e($pageTitle) ?></h1>
</div>

<?php renderFlash(); ?>

<!-- Filters -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row align-items-end">
            <div class="col-md-4 mb-3">
                <label class="form-label">Търсене:</label>
                <input type="search" name="search" class="form-control" 
                       placeholder="Име, username, email..." 
                       value="<?= e($search) ?>">
            </div>
            
            <div class="col-md-3 mb-3">
                <label class="form-label">Роля:</label>
                <select name="role" class="form-select">
                    <option value="">Всички</option>
                    <?php foreach ($roleNames as $roleKey => $roleName): ?>
                        <option value="<?= $roleKey ?>" <?= $filterRole === $roleKey ? 'selected' : '' ?>>
                            <?= $roleName ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-3 mb-3">
                <label class="form-label">Статус:</label>
                <select name="status" class="form-select">
                    <option value="">Всички</option>
                    <option value="1" <?= $filterStatus === '1' ? 'selected' : '' ?>>Активни</option>
                    <option value="0" <?= $filterStatus === '0' ? 'selected' : '' ?>>Деактивирани</option>
                </select>
            </div>
            
            <div class="col-md-2 mb-3">
                <button type="submit" class="btn btn-navy w-100">
                    <i class="bi bi-funnel"></i> Филтрирай
                </button>
            </div>
        </form>
        
        <?php if ($search || $filterRole || $filterStatus !== ''): ?>
            <div class="mt-2">
                <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-x-circle"></i> Изчисти филтри
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Employees Table -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Служители (<?= count($employees) ?>)</span>
        <button class="btn btn-sm btn-navy" data-bs-toggle="modal" data-bs-target="#modalAddEmployee">
            <i class="bi bi-plus-lg me-1"></i>Добави служител
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Име</th>
                    <th>Username</th>
                    <th>PIN</th>
                    <th>Роля</th>
                    <th>Контакти</th>
                    <th>Статус</th>
                    <th>Създаден</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($employees)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">
                            Няма намерени служители
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($employees as $employee): ?>
                    <tr>
                        <td>
                            <strong><?= e($employee['first_name'] . ' ' . $employee['last_name']) ?></strong>
                        </td>
                        <td>
                            <code><?= e($employee['username']) ?></code>
                        </td>
                        <td>
                            <?php if ($employee['pin']): ?>
                                <span class="badge bg-info"><?= e($employee['pin']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge bg-primary"><?= $roleNames[$employee['role']] ?? $employee['role'] ?></span>
                        </td>
                        <td>
                            <?php if ($employee['phone']): ?>
                                <div><i class="bi bi-telephone"></i> <?= e($employee['phone']) ?></div>
                            <?php endif; ?>
                            <?php if ($employee['email']): ?>
                                <div><i class="bi bi-envelope"></i> <?= e($employee['email']) ?></div>
                            <?php endif; ?>
                            <?php if (!$employee['phone'] && !$employee['email']): ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($employee['is_active']): ?>
                                <span class="badge bg-success">Активен</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Деактивиран</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <small class="text-muted">
                                <?= date('d.m.Y', strtotime($employee['created_at'])) ?>
                            </small>
                        </td>
                        <td>
                            <div class="btn-group btn-group-sm">
                                <button class="btn btn-outline-primary" 
                                        onclick="editEmployee(<?= $employee['id'] ?>)"
                                        title="Редактирай">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                
                                <button class="btn btn-outline-warning" 
                                        onclick="resetPassword(<?= $employee['id'] ?>)"
                                        title="Смени парола">
                                    <i class="bi bi-key"></i>
                                </button>
                                
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= $employee['id'] ?>">
                                    <input type="hidden" name="status" value="<?= $employee['is_active'] ? 0 : 1 ?>">
                                    <button type="submit" 
                                            class="btn btn-outline-<?= $employee['is_active'] ? 'danger' : 'success' ?>"
                                            title="<?= $employee['is_active'] ? 'Деактивирай' : 'Активирай' ?>">
                                        <i class="bi bi-<?= $employee['is_active'] ? 'x-circle' : 'check-circle' ?>"></i>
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

<!-- Modal: Add Employee -->
<div class="modal fade" id="modalAddEmployee">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Добавяне на служител</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_employee">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Име *</label>
                            <input type="text" name="first_name" class="form-control" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Фамилия *</label>
                            <input type="text" name="last_name" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username *</label>
                            <input type="text" name="username" class="form-control" 
                                   minlength="3" required>
                            <small class="text-muted">Минимум 3 символа</small>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Парола *</label>
                            <input type="password" name="password" class="form-control" 
                                   minlength="6" required>
                            <small class="text-muted">Минимум 6 символа</small>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">PIN (4 цифри)</label>
                            <input type="text" name="pin" class="form-control" 
                                   pattern="\d{4}" maxlength="4" placeholder="1234">
                            <small class="text-muted">За бърз вход в production</small>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Роля *</label>
                            <select name="role" class="form-select" required>
                                <option value="">Избери...</option>
                                <?php foreach ($roleNames as $roleKey => $roleName): ?>
                                    <option value="<?= $roleKey ?>"><?= $roleName ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Телефон</label>
                            <input type="text" name="phone" class="form-control">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control">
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

<!-- Modal: Edit Employee -->
<div class="modal fade" id="modalEditEmployee">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" id="formEditEmployee">
                <div class="modal-header">
                    <h5 class="modal-title">Редакция на служител</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit_employee">
                    <input type="hidden" name="id" id="editEmployeeId">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Име *</label>
                            <input type="text" name="first_name" id="editFirstName" class="form-control" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Фамилия *</label>
                            <input type="text" name="last_name" id="editLastName" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username *</label>
                            <input type="text" name="username" id="editUsername" class="form-control" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">PIN (4 цифри)</label>
                            <input type="text" name="pin" id="editPin" class="form-control" 
                                   pattern="\d{4}" maxlength="4">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Роля *</label>
                            <select name="role" id="editRole" class="form-select" required>
                                <?php foreach ($roleNames as $roleKey => $roleName): ?>
                                    <option value="<?= $roleKey ?>"><?= $roleName ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Телефон</label>
                            <input type="text" name="phone" id="editPhone" class="form-control">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="editEmail" class="form-control">
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> За смяна на парола използвай бутон "Смени парола"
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

<!-- Modal: Reset Password -->
<div class="modal fade" id="modalResetPassword">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="formResetPassword">
                <div class="modal-header">
                    <h5 class="modal-title">Смяна на парола</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="id" id="resetPasswordId">
                    
                    <p>Служител: <strong id="resetPasswordName"></strong></p>
                    
                    <div class="mb-3">
                        <label class="form-label">Нова парола *</label>
                        <input type="password" name="new_password" class="form-control" 
                               minlength="6" required>
                        <small class="text-muted">Минимум 6 символа</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Откажи</button>
                    <button type="submit" class="btn btn-warning">Смени паролата</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let employeesData = <?= json_encode($employees) ?>;

function editEmployee(id) {
    const employee = employeesData.find(e => e.id == id);
    if (!employee) return;
    
    document.getElementById('editEmployeeId').value = employee.id;
    document.getElementById('editFirstName').value = employee.first_name;
    document.getElementById('editLastName').value = employee.last_name;
    document.getElementById('editUsername').value = employee.username;
    document.getElementById('editPin').value = employee.pin || '';
    document.getElementById('editRole').value = employee.role;
    document.getElementById('editPhone').value = employee.phone || '';
    document.getElementById('editEmail').value = employee.email || '';
    
    new bootstrap.Modal(document.getElementById('modalEditEmployee')).show();
}

function resetPassword(id) {
    const employee = employeesData.find(e => e.id == id);
    if (!employee) return;
    
    document.getElementById('resetPasswordId').value = employee.id;
    document.getElementById('resetPasswordName').textContent = 
        employee.first_name + ' ' + employee.last_name;
    
    new bootstrap.Modal(document.getElementById('modalResetPassword')).show();
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
