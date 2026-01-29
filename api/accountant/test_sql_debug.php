<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';

session_start();

if (!isset($_SESSION['role'])) {
    die('Not authenticated');
}

require_once __DIR__ . '/../../db_connection.php';

// Простой тестовый запрос
$sql = 'SELECT COUNT(*) AS shipments_count, COALESCE(SUM(payment), 0) AS total_payments FROM shipments';

echo "<h2>Testing SQL Query</h2>";
echo "<p><strong>SQL:</strong> " . htmlspecialchars($sql) . "</p>";

$result = $conn->query($sql);

if ($result === false) {
    echo "<p style='color:red'><strong>ERROR:</strong> " . htmlspecialchars($conn->error) . "</p>";
    echo "<p><strong>Error Code:</strong> " . $conn->errno . "</p>";
} else {
    echo "<p style='color:green'><strong>SUCCESS!</strong></p>";

    if ($result instanceof mysqli_result) {
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();

        echo "<p><strong>Rows returned:</strong> " . count($rows) . "</p>";
        echo "<pre>" . print_r($rows, true) . "</pre>";
    }
}

$conn->close();
?>
