<?php
require_once 'session_init.php';
session_start();
require_once 'auth_helper.php';
require_once 'auth_common.php';
require_once 'db_connection.php';
require_once 'log_system_event.php';

requireLogin();

$userId = (int)($_SESSION['user_id'] ?? 0);
$userRole = $_SESSION['role'] ?? '';
$forceChange = !empty($_SESSION['password_change_required']);

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (mb_strlen($password) < 8) {
        $errors[] = 'Пароль должен содержать минимум 8 символов.';
    }

    if (!preg_match('/[A-Za-zА-Яа-яЁё]/u', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Пароль должен содержать буквы и цифры.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Пароли не совпадают.';
    }

    if (!$errors) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $sql = 'UPDATE usersff SET password = ?';
        if (usersffHasColumn($conn, 'reset_code')) {
            $sql .= ', reset_code = NULL';
        }
        if (usersffHasColumn($conn, 'reset_expires')) {
            $sql .= ', reset_expires = NULL';
        }
        $sql .= ' WHERE id = ?';

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('si', $passwordHash, $userId);
            if ($stmt->execute()) {
                $success = true;
                $_SESSION['password_change_required'] = false;
                log_system_event('security', 'Пароль пользователя обновлён после входа по коду. user_id=' . $userId, $conn);
            } else {
                $errors[] = 'Не удалось сохранить пароль. Попробуйте позже.';
            }
            $stmt->close();
        } else {
            $errors[] = 'Не удалось подготовить запрос к базе данных.';
        }
    }

    if ($success) {
        $targets = [
            'accountant' => '/accountant/index.php',
            'client' => '/client/index.php',
            'admin' => '/admin/index.php',
        ];
        $target = $targets[$userRole] ?? 'index.php';
        header('Location: ' . $target);
        exit();
    }
}

?><!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Смена пароля</title>
    <link rel="stylesheet" href="styles/auth_form.css?v=<?php echo time(); ?>">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #f2f6fc, #ffffff);
            font-family: 'Inter', sans-serif;
            margin: 0;
        }
        .change-password-card {
            background: #fff;
            padding: 32px;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(15, 23, 42, 0.12);
            width: min(420px, 90vw);
        }
        .change-password-card h1 {
            margin-top: 0;
            font-size: 24px;
            margin-bottom: 12px;
        }
        .change-password-card p {
            color: #475569;
            margin-top: 0;
        }
        .field {
            display: flex;
            flex-direction: column;
            margin-bottom: 16px;
        }
        .field label {
            font-weight: 600;
            margin-bottom: 6px;
        }
        .field input {
            border: 1px solid #cbd5f5;
            border-radius: 8px;
            padding: 12px;
            font-size: 16px;
        }
        .field input:focus {
            outline: none;
            border-color: #22c55e;
            box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.15);
        }
        .submit-btn {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 999px;
            background: linear-gradient(45deg, #00c853, #64dd17);
            color: #fff;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .submit-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 24px rgba(34, 197, 94, 0.3);
        }
        .error {
            background: rgba(239, 68, 68, 0.08);
            color: #b91c1c;
            border-radius: 8px;
            padding: 12px 16px;
            margin-bottom: 16px;
        }
        .info {
            background: rgba(37, 99, 235, 0.08);
            color: #1d4ed8;
            border-radius: 8px;
            padding: 12px 16px;
            margin-bottom: 16px;
        }
    </style>
</head>
<body>
    <div class="change-password-card" role="form">
        <h1>Смена пароля</h1>
        <?php if ($forceChange): ?>
            <p>Для повышения безопасности задайте новый пароль. После сохранения мы перенаправим вас в личный кабинет.</p>
        <?php else: ?>
            <p>Вы можете обновить пароль для своего аккаунта.</p>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="error" role="alert">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <div class="field">
                <label for="password">Новый пароль</label>
                <input type="password" id="password" name="password" required autocomplete="new-password" minlength="8">
            </div>
            <div class="field">
                <label for="confirm_password">Повторите пароль</label>
                <input type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password" minlength="8">
            </div>
            <button type="submit" class="submit-btn">Сохранить пароль</button>
        </form>
    </div>
</body>
</html>
