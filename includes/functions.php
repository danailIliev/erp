<?php
// ============================================================
//  Helper Functions
// ============================================================

/**
 * POST helper
 */
function post(string $key, $default = null) {
    return $_POST[$key] ?? $default;
}

/**
 * GET helper
 */
function get(string $key, $default = null) {
    return $_GET[$key] ?? $default;
}

/**
 * HTML escape
 */
function e(?string $str): string {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Redirect
 */
function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

/**
 * Flash messages
 */
function setFlash(string $type, string $message): void {
    $_SESSION['flash'][$type][] = $message;
}

function getFlash(): array {
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flash;
}

function renderFlash(): void {
    $flash = getFlash();
    
    foreach ($flash as $type => $messages) {
        $alertClass = [
            'success' => 'alert-success',
            'danger' => 'alert-danger',
            'warning' => 'alert-warning',
            'info' => 'alert-info'
        ][$type] ?? 'alert-info';
        
        foreach ($messages as $message) {
            echo '<div class="alert ' . $alertClass . ' alert-dismissible fade show" role="alert">';
            echo e($message);
            echo '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
            echo '</div>';
        }
    }
}

/**
 * Format number
 */
function fNum(?float $num, int $decimals = 2): string {
    if ($num === null) return '-';
    return number_format($num, $decimals, ',', ' ');
}

/**
 * Format date
 */
function fDate(?string $date, string $format = 'd.m.Y'): string {
    if (!$date) return '-';
    return date($format, strtotime($date));
}

/**
 * Validate required fields
 */
function validateRequired(array $fields, array $data): array {
    $errors = [];
    
    foreach ($fields as $field => $label) {
        if (empty($data[$field]) && $data[$field] !== '0') {
            $errors[] = "$label е задължително поле.";
        }
    }
    
    return $errors;
}

/**
 * File upload helper
 */
function uploadFile(array $file, string $subdir = ''): ?string {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $filename = uniqid() . '.' . $ext;
    $targetDir = UPLOAD_DIR . ($subdir ? $subdir . '/' : '');
    
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    
    $targetPath = $targetDir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ($subdir ? $subdir . '/' : '') . $filename;
    }
    
    return null;
}

/**
 * Debug helper
 */
function dd($var): void {
    echo '<pre>';
    var_dump($var);
    echo '</pre>';
    exit;
}
