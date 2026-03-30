<?php
if (!isset($pageTitle)) $pageTitle = 'ERP Система';
$user = currentUser();
$roleName = getRoleName($user['role']);
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - ERP Система</title>
    
    <!-- Bootstrap CSS (локален) -->
    <link href="<?= BASE_URL ?>/assets/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Bootstrap Icons (локален) -->
    <link href="<?= BASE_URL ?>/assets/css/bootstrap-icons.min.css" rel="stylesheet">
    
    <!-- Google Fonts (локален) -->
    <link href="<?= BASE_URL ?>/assets/css/fonts.css" rel="stylesheet">
    
    <!-- Autocomplete CSS -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/autocomplete.css">
    
    <!-- Dark Mode CSS -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/dark-mode.css">
    
    <!-- Custom CSS -->
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>

<!-- Sidebar -->
<aside class="sidebar">
    <div class="sidebar-logo">
        🏷️ ERP Система
    </div>
    
    <div class="sidebar-user">
        <div class="user-avatar">
            <?= strtoupper(mb_substr($user['first_name'], 0, 1)) ?>
        </div>
        <div>
            <div class="user-name"><?= e($user['name']) ?></div>
            <div class="user-role"><?= e($roleName) ?></div>
        </div>
    </div>
    
    <nav class="sidebar-nav">
        <div class="nav-group-label">Основни</div>
        <a href="<?= BASE_URL ?>/dashboard.php" 
           class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">
            <i class="bi bi-speedometer2"></i>
            <span>Табло</span>
        </a>
        
        <?php if (hasRole(ROLE_ADMIN, ROLE_OFFICE, ROLE_OPERATOR)): ?>
        <div class="nav-group-label">Склад</div>
        <a href="<?= BASE_URL ?>/modules/inventory/categories.php" class="nav-item">
            <i class="bi bi-folder"></i>
            <span>Категории/Артикули</span>
        </a>
        <a href="<?= BASE_URL ?>/modules/inventory/rolls.php" class="nav-item">
            <i class="bi bi-circle"></i>
            <span>Рулони</span>
        </a>
        <a href="<?= BASE_URL ?>/modules/inventory/ribbons.php" class="nav-item">
            <i class="bi bi-upc-scan"></i>
            <span>Ленти</span>
        </a>
        <a href="<?= BASE_URL ?>/modules/inventory/labels.php" class="nav-item">
            <i class="bi bi-tag-fill"></i>
            <span>Етикети</span>
        </a>
        <a href="<?= BASE_URL ?>/modules/inventory/other.php" class="nav-item">
            <i class="bi bi-box"></i>
            <span>Щанци/Шпули/Продукти</span>
        </a>
        <?php endif; ?>
        
        <?php if (hasRole(ROLE_ADMIN, ROLE_OFFICE)): ?>
        <div class="nav-group-label">Клиенти</div>
        <a href="<?= BASE_URL ?>/modules/clients/clients.php" class="nav-item">
            <i class="bi bi-people-fill"></i>
            <span>Клиенти</span>
        </a>
        <?php endif; ?>
        
        <?php if (hasRole(ROLE_ADMIN, ROLE_OFFICE)): ?>
        <div class="nav-group-label">Производство</div>
        <a href="<?= BASE_URL ?>/modules/production/orders.php" class="nav-item">
            <i class="bi bi-clipboard2-pulse"></i>
            <span>Поръчки</span>
        </a>
        <a href="<?= BASE_URL ?>/modules/production/work_orders.php" class="nav-item">
            <i class="bi bi-list-check"></i>
            <span>Работни карти</span>
        </a>
        <?php endif; ?>
        
        <?php if (hasRole(ROLE_ADMIN, ROLE_OFFICE)): ?>
        <div class="nav-group-label">Продажби</div>
        <a href="<?= BASE_URL ?>/modules/sales/sales.php" class="nav-item">
            <i class="bi bi-cash-coin"></i>
            <span>Продажби</span>
        </a>
        <?php endif; ?>
        
		<?php if (hasRole(ROLE_ADMIN)): ?>
        <div class="nav-group-label">Система</div>
        <a href="<?= BASE_URL ?>/modules/admin/employees.php" class="nav-item">
            <i class="bi bi-person"></i>
            <span>Служители</span>
        </a>
        <?php endif; ?>
		
		
        
        <a href="<?= BASE_URL ?>/logout.php" class="nav-item">
            <i class="bi bi-box-arrow-left"></i>
            <span>Изход</span>
        </a>
    </nav>
</aside>

<!-- Mobile Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- Main Wrapper -->
<div class="main-wrapper">
    <header class="topbar">
        <button class="mobile-menu-btn" id="mobileMenuBtn">
            <i class="bi bi-list"></i>
        </button>
        <div class="topbar-title"><?= e($pageTitle) ?></div>
        <div class="topbar-right">
            <button class="dark-mode-toggle" id="darkModeToggle" title="Dark Mode (Shift+D)"></button>
            <span class="topbar-role"><?= e($roleName) ?></span>
        </div>
    </header>
    
    <main class="page-content">
