<?php
// ============================================================
//  ERP СИСТЕМА - Конфигурация
//  Версия 2.0 - От нулата
// ============================================================

// Database
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'erp_system');
define('DB_USER', 'root');
define('DB_PASS', '');

// App - ДИНАМИЧНО определяне на BASE_URL
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseDir = str_replace('\\', '/', dirname(dirname(__FILE__)));
$docRoot = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '');
$relPath = str_replace($docRoot, '', $baseDir);
define('BASE_URL', $protocol . '://' . $host . $relPath);

define('UPLOAD_DIR', __DIR__ . '/../assets/uploads/');

// Business Logic
define('UV_PRINT_SURCHARGE', 0.05); // 5% надценка UV печат

// Roles
define('ROLE_ADMIN', 'admin');
define('ROLE_OFFICE', 'office');
define('ROLE_OPERATOR', 'operator');
define('ROLE_SALES', 'sales');

// Session
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
session_start();
