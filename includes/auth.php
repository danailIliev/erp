<?php
// ============================================================
//  Authentication & Authorization
// ============================================================

/**
 * Проверка дали потребител е logged in
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user']) && is_array($_SESSION['user']);
}

/**
 * Текущ потребител
 */
function currentUser(): ?array {
    return $_SESSION['user'] ?? null;
}

/**
 * Задължителен login
 */
function requireLogin(): void {
    if (!isLoggedIn()) {
        redirect(BASE_URL . '/login.php');
    }
}

/**
 * Проверка за роля
 */
function requireRole(string ...$roles): void {
    requireLogin();
    $user = currentUser();
    
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        die('Нямате достъп до тази страница.');
    }
}

/**
 * Проверка дали има роля
 */
function hasRole(string ...$roles): bool {
    $user = currentUser();
    return $user && in_array($user['role'], $roles, true);
}

/**
 * Login потребител
 */
function loginUser(array $user): void {
    $_SESSION['user'] = [
        'id' => $user['id'],
        'username' => $user['username'],
        'name' => $user['first_name'] . ' ' . $user['last_name'],
        'first_name' => $user['first_name'],
        'last_name' => $user['last_name'],
        'role' => $user['role']
    ];
    
    // Regenerate session ID за security
    session_regenerate_id(true);
}

/**
 * Logout
 */
function logoutUser(): void {
    $_SESSION = [];
    
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 3600, '/');
    }
    
    session_destroy();
}

/**
 * Име на роля на български
 */
function getRoleName(string $role): string {
    $roles = [
        'admin' => 'Администратор',
        'office' => 'Офис Асистент',
        'operator' => 'Оператор',
        'sales' => 'Търговски'
    ];
    
    return $roles[$role] ?? $role;
}
