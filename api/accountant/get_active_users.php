<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=UTF-8');

    require_once __DIR__ . '/../../db_connection.php';

    $windowMinutes = isset($_GET['window']) ? (int) $_GET['window'] : 15;
    if ($windowMinutes < 1) {
        $windowMinutes = 1;
    } elseif ($windowMinutes > 1440) {
        $windowMinutes = 1440;
    }

    $threshold = (new DateTimeImmutable())
        ->sub(new DateInterval('PT' . $windowMinutes . 'M'))
        ->format('Y-m-d H:i:s');

    $count = 0;
    $source = null;

    $tableCheck = $conn->query("SHOW TABLES LIKE 'user_logins'");
    $hasUserLoginsTable = false;
    if ($tableCheck instanceof mysqli_result) {
        $hasUserLoginsTable = $tableCheck->num_rows > 0;
        $tableCheck->free();
    }

    if ($hasUserLoginsTable) {
        $source = 'user_logins';
        $stmt = $conn->prepare('SELECT COUNT(DISTINCT user_id) AS cnt FROM user_logins WHERE login_time >= ?');
        if (!$stmt) {
            throw new RuntimeException('Failed to prepare statement: ' . $conn->error);
        }
        $stmt->bind_param('s', $threshold);
        $stmt->execute();
        $stmt->bind_result($cnt);
        $fetchResult = $stmt->fetch();
        if ($stmt->errno) {
            __logError(json_encode([
                'type' => 'mysqli_stmt_error',
                'message' => $stmt->error,
                'code' => $stmt->errno,
            ], JSON_UNESCAPED_UNICODE));
            $stmt->close();
            $conn->close();
            echo json_encode(['success' => false, 'message' => 'Database error']);
            exit;
        }
        if ($fetchResult !== null && $fetchResult !== false) {
            $count = (int) ($cnt ?? 0);
        }
        $stmt->close();
    } else {
        $columnCheck = $conn->query("SHOW COLUMNS FROM usersff LIKE 'last_login'");
        if ($columnCheck instanceof mysqli_result && $columnCheck->num_rows > 0) {
            $source = 'usersff.last_login';
            $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM usersff WHERE last_login IS NOT NULL AND last_login >= ?');
            if (!$stmt) {
                throw new RuntimeException('Failed to prepare statement: ' . $conn->error);
            }
            $stmt->bind_param('s', $threshold);
            $stmt->execute();
            $stmt->bind_result($cnt);
            $fetchResult = $stmt->fetch();
            if ($stmt->errno) {
                __logError(json_encode([
                    'type' => 'mysqli_stmt_error',
                    'message' => $stmt->error,
                    'code' => $stmt->errno,
                ], JSON_UNESCAPED_UNICODE));
                $stmt->close();
                $conn->close();
                echo json_encode(['success' => false, 'message' => 'Database error']);
                exit;
            }
            if ($fetchResult !== null && $fetchResult !== false) {
                $count = (int) ($cnt ?? 0);
            }
            $stmt->close();
        }

        if ($columnCheck instanceof mysqli_result) {
            $columnCheck->free();
        }
    }

    $response = [
        'success' => true,
        'data' => [
            'count' => $count,
            'checked_at' => (new DateTimeImmutable())->format(DATE_ATOM),
            'window_minutes' => $windowMinutes,
            'source' => $source,
        ],
    ];

    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal Server Error']);
    exit;
}
