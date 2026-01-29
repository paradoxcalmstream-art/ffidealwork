<?php
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../session_init.php';
require_once __DIR__ . '/../auth_helper.php';

session_start();
$allowedRoles = ['accountant', 'admin', 'manager'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowedRoles, true)) {
    header('Location: /index.php');
    exit();
}
requireRole($allowedRoles);

// Перенаправляем на новый интерфейс
header('Location: /accountant/index.php');
exit();
?>
