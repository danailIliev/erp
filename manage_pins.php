<?php
// ============================================================
//  SET PIN CODES
//  Използвай за задаване на PIN кодове на служители
// ============================================================

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';

try {
    $db = getDB();
    
    echo "<h2>Управление на PIN кодове</h2>";
    echo "<p>Текущи служители:</p>";
    
    $employees = $db->query(
        "SELECT id, username, first_name, last_name, pin, role 
         FROM employees 
         WHERE is_active = 1 
         ORDER BY id"
    )->fetchAll();
    
    if (empty($employees)) {
        echo "<p><strong>Няма служители в базата!</strong></p>";
        echo "<p>Първо направи import на SQL файла.</p>";
        exit;
    }
    
    echo "<table border='1' cellpadding='8' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'>";
    echo "<th>ID</th><th>Потребител</th><th>Име</th><th>Роля</th><th>Текущ PIN</th><th>Действие</th>";
    echo "</tr>";
    
    foreach ($employees as $emp) {
        echo "<tr>";
        echo "<td>{$emp['id']}</td>";
        echo "<td>{$emp['username']}</td>";
        echo "<td>{$emp['first_name']} {$emp['last_name']}</td>";
        echo "<td>{$emp['role']}</td>";
        echo "<td><strong>" . ($emp['pin'] ?: 'Няма') . "</strong></td>";
        echo "<td>";
        
        // Form за задаване на PIN
        echo "<form method='POST' style='display: inline;'>";
        echo "<input type='hidden' name='employee_id' value='{$emp['id']}'>";
        echo "<input type='text' name='pin' placeholder='4 цифри' maxlength='4' pattern='[0-9]{4}' required style='width: 80px;'>";
        echo " <button type='submit'>Задай PIN</button>";
        echo "</form>";
        
        echo "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    // Handle POST
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $employeeId = (int)$_POST['employee_id'];
        $pin = $_POST['pin'];
        
        if (strlen($pin) === 4 && ctype_digit($pin)) {
            $db->prepare("UPDATE employees SET pin = ? WHERE id = ?")
               ->execute([$pin, $employeeId]);
            
            echo "<p style='color: green; font-weight: bold;'>✅ PIN обновен успешно! Refresh страницата.</p>";
        } else {
            echo "<p style='color: red;'>❌ PIN трябва да е точно 4 цифри!</p>";
        }
    }
    
    echo "<hr>";
    echo "<h3>⚠️ ВАЖНО:</h3>";
    echo "<ul>";
    echo "<li>Изтрий този файл след като зададеш всички PIN кодове!</li>";
    echo "<li>PIN кодовете се съхраняват в базата в таблица <code>employees</code></li>";
    echo "<li>По подразбиране admin има PIN: <strong>1234</strong></li>";
    echo "</ul>";
    
} catch (PDOException $e) {
    echo "<p style='color: red;'>❌ Грешка: " . $e->getMessage() . "</p>";
    echo "<p>Първо изпълни <code>add_pin_field.sql</code> за да добавиш PIN колона!</p>";
}
?>
