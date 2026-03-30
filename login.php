<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Ако вече е logged in → redirect към dashboard
if (isLoggedIn()) {
    redirect(BASE_URL . '/dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pin = post('pin');
    
    if ($pin && strlen($pin) === 4 && ctype_digit($pin)) {
        $db = getDB();
        
        $stmt = $db->prepare(
            'SELECT * FROM employees WHERE pin = ? AND is_active = 1'
        );
        $stmt->execute([$pin]);
        $user = $stmt->fetch();
        
        if ($user) {
            loginUser($user);
            redirect(BASE_URL . '/dashboard.php');
        } else {
            $error = 'Грешен PIN код.';
        }
    } else {
        $error = 'Моля, въведете 4-цифрен PIN.';
    }
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Вход - ERP Система</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * {
            -webkit-tap-highlight-color: transparent;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        
        .login-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            padding: 40px 30px;
            max-width: 400px;
            width: 100%;
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .login-header h1 {
            font-size: 32px;
            font-weight: 700;
            color: #333;
            margin-bottom: 8px;
        }
        
        .login-header p {
            color: #666;
            font-size: 14px;
            margin: 0;
        }
        
        .pin-display {
            background: #f8f9fa;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            text-align: center;
            font-size: 48px;
            font-weight: 700;
            letter-spacing: 16px;
            color: #333;
            min-height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Courier New', monospace;
        }
        
        .pin-display.filled {
            border-color: #667eea;
            background: #f0f4ff;
        }
        
        .pin-dots {
            display: flex;
            gap: 12px;
            justify-content: center;
        }
        
        .pin-dot {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #ddd;
            transition: all 0.2s;
        }
        
        .pin-dot.filled {
            background: #667eea;
            transform: scale(1.2);
        }
        
        .keypad {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }
        
        .key {
            background: #f8f9fa;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 20px;
            font-size: 28px;
            font-weight: 600;
            color: #333;
            cursor: pointer;
            transition: all 0.15s;
            user-select: none;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 70px;
        }
        
        .key:active {
            transform: scale(0.95);
            background: #e9ecef;
        }
        
        .key:hover {
            border-color: #667eea;
            background: #f0f4ff;
        }
        
        .key.delete {
            background: #fff3f3;
            border-color: #ffcccc;
            color: #dc3545;
            font-size: 24px;
        }
        
        .key.delete:hover {
            background: #ffe6e6;
            border-color: #ff9999;
        }
        
        .key.clear {
            background: #fff9f0;
            border-color: #ffd699;
            color: #ff8c00;
            font-size: 14px;
        }
        
        .key.clear:hover {
            background: #fff3e0;
            border-color: #ffb366;
        }
        
        .key.zero {
            grid-column: 2;
        }
        
        .footer-text {
            text-align: center;
            margin-top: 20px;
        }
        
        .footer-text small {
            color: #999;
            font-size: 12px;
        }
        
        @media (max-width: 480px) {
            .login-card {
                padding: 30px 20px;
            }
            
            .pin-display {
                font-size: 40px;
                padding: 15px;
                min-height: 70px;
            }
            
            .key {
                min-height: 60px;
                font-size: 24px;
            }
        }
        
        .shake {
            animation: shake 0.5s;
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-10px); }
            75% { transform: translateX(10px); }
        }
    </style>
</head>
<body>

<div class="login-card">
    <div class="login-header">
        <h1>🏷️ ERP</h1>
        <p>Въведете PIN код</p>
    </div>
    
    <?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?= e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <form method="POST" id="loginForm">
        <input type="hidden" name="pin" id="pinInput" value="">
        
        <div class="pin-display" id="pinDisplay">
            <div class="pin-dots">
                <div class="pin-dot" id="dot1"></div>
                <div class="pin-dot" id="dot2"></div>
                <div class="pin-dot" id="dot3"></div>
                <div class="pin-dot" id="dot4"></div>
            </div>
        </div>
        
        <div class="keypad">
            <div class="key" data-key="1">1</div>
            <div class="key" data-key="2">2</div>
            <div class="key" data-key="3">3</div>
            <div class="key" data-key="4">4</div>
            <div class="key" data-key="5">5</div>
            <div class="key" data-key="6">6</div>
            <div class="key" data-key="7">7</div>
            <div class="key" data-key="8">8</div>
            <div class="key" data-key="9">9</div>
            <div class="key clear" data-key="clear">Изчисти</div>
            <div class="key zero" data-key="0">0</div>
            <div class="key delete" data-key="delete">←</div>
        </div>
    </form>
    
    <div class="footer-text">
        <small>Версия 2.0 | По подразбиране PIN: 1234</small>
    </div>
</div>

<script>
(function() {
    let pin = '';
    const pinInput = document.getElementById('pinInput');
    const pinDisplay = document.getElementById('pinDisplay');
    const loginForm = document.getElementById('loginForm');
    const dots = [
        document.getElementById('dot1'),
        document.getElementById('dot2'),
        document.getElementById('dot3'),
        document.getElementById('dot4')
    ];
    
    // Update display
    function updateDisplay() {
        // Update dots
        dots.forEach((dot, index) => {
            if (index < pin.length) {
                dot.classList.add('filled');
            } else {
                dot.classList.remove('filled');
            }
        });
        
        // Update display border
        if (pin.length > 0) {
            pinDisplay.classList.add('filled');
        } else {
            pinDisplay.classList.remove('filled');
        }
        
        // Update hidden input
        pinInput.value = pin;
        
        // Auto-submit when 4 digits entered
        if (pin.length === 4) {
            setTimeout(() => {
                loginForm.submit();
            }, 200);
        }
    }
    
    // Handle key clicks
    document.querySelectorAll('.key').forEach(key => {
        key.addEventListener('click', function(e) {
            e.preventDefault();
            const value = this.dataset.key;
            
            if (value === 'delete') {
                // Delete last digit
                pin = pin.slice(0, -1);
            } else if (value === 'clear') {
                // Clear all
                pin = '';
            } else {
                // Add digit (max 4)
                if (pin.length < 4) {
                    pin += value;
                }
            }
            
            updateDisplay();
        });
    });
    
    // Handle physical keyboard
    document.addEventListener('keydown', function(e) {
        if (e.key >= '0' && e.key <= '9') {
            e.preventDefault();
            if (pin.length < 4) {
                pin += e.key;
                updateDisplay();
            }
        } else if (e.key === 'Backspace' || e.key === 'Delete') {
            e.preventDefault();
            pin = pin.slice(0, -1);
            updateDisplay();
        } else if (e.key === 'Escape') {
            e.preventDefault();
            pin = '';
            updateDisplay();
        } else if (e.key === 'Enter' && pin.length === 4) {
            loginForm.submit();
        }
    });
    
    // Error shake animation
    <?php if ($error): ?>
    pinDisplay.classList.add('shake');
    setTimeout(() => {
        pinDisplay.classList.remove('shake');
    }, 500);
    <?php endif; ?>
})();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
