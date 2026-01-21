<?php
require_once 'session_init.php';
session_start();
require_once 'db_connection.php';
require_once 'auth_common.php';

function redirectWithMessage(array $params): void
{
    $query = http_build_query($params);
    header('Location: auth_form.php' . ($query ? ('?' . $query) : ''));
    exit();
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    redirectWithMessage(['error' => 'Неверный метод запроса.']);
}

$identifier = trim($_REQUEST['identifier'] ?? '');
$params = [];
if ($identifier !== '') {
    $params['identifier'] = $identifier;
}

if ($identifier === '') {
    $params['error'] = 'Укажите логин, email или телефон.';
    redirectWithMessage($params);
}

[$user] = findUserByIdentifier($conn, $identifier);
if (!$user) {
    $params['error'] = 'Пользователь не найден.';
    redirectWithMessage($params);
}

if (isset($user['is_verified']) && (int)$user['is_verified'] === 1) {
    $params['success'] = 'Аккаунт уже подтверждён.';
    redirectWithMessage($params);
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$resendResult = ff_resend_verification($conn, $user, $ip);
$key = $resendResult['status'] === 'ok' ? 'success' : 'error';
$params[$key] = $resendResult['message'];

redirectWithMessage($params);
