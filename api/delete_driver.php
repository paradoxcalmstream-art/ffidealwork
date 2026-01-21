<?php
require_once __DIR__ . '/../auth_helper.php';
require_once __DIR__ . '/../db_connection.php';
require_once __DIR__ . '/../driver/driver_service.php';

header('Content-Type: application/json; charset=utf-8');

try {
    requireLogin();
    requireRole(['admin']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException('Неподдерживаемый метод запроса.');
    }

    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        throw new InvalidArgumentException('Некорректные данные запроса.');
    }

    $driverId = isset($payload['driver_id']) ? (int)$payload['driver_id'] : 0;
    $driverRecordId = isset($payload['driver_record_id']) ? (int)$payload['driver_record_id'] : 0;
    if ($driverId <= 0 && $driverRecordId <= 0) {
        throw new InvalidArgumentException('Некорректный идентификатор водителя.');
    }

    if (!$conn->begin_transaction()) {
        throw new RuntimeException('Не удалось начать транзакцию: ' . $conn->error);
    }

    $driverRecord = null;
    if ($driverRecordId > 0) {
        $driverRecordSql = <<<SQL
            SELECT
                d.id AS driver_record_id,
                d.name AS driver_name_primary,
                d.telegram_id AS driver_telegram_id,
                COALESCE(u_chat.id, u_id.id) AS account_id,
                COALESCE(u_chat.telegram_id, u_id.telegram_id) AS account_telegram_id,
                td.chat_id AS telegram_chat_id,
                td.driver_name AS telegram_driver_name
            FROM drivers d
            LEFT JOIN usersff u_chat ON u_chat.telegram_id = d.telegram_id
            LEFT JOIN usersff u_id ON u_id.id = d.telegram_id
            LEFT JOIN telegram_drivers td ON td.chat_id = COALESCE(
                d.telegram_id,
                u_chat.telegram_id,
                u_id.telegram_id,
                u_chat.id,
                u_id.id
            )
            WHERE d.id = ? FOR UPDATE
        SQL;

        $driverRecord = prepareAndExecuteWithRetry(
            $conn,
            $driverRecordSql,
            static function (mysqli_stmt $stmt) use ($driverRecordId) {
                $stmt->bind_param('i', $driverRecordId);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result ? $result->fetch_assoc() : null;
                if ($result instanceof mysqli_result) {
                    $result->free();
                }
                return $row;
            },
            static function (mysqli $connection): string {
                return 'Не удалось подготовить запрос по записи водителя: ' . $connection->error;
            }
        );

        if ($driverId <= 0 && $driverRecord && isset($driverRecord['account_id'])) {
            $resolvedAccountId = (int)$driverRecord['account_id'];
            if ($resolvedAccountId > 0) {
                $driverId = $resolvedAccountId;
            }
        }
    }

    if ($driverId <= 0) {
        throw new InvalidArgumentException('Не удалось определить учётную запись водителя.');
    }

    $driverRow = prepareAndExecuteWithRetry(
        $conn,
        'SELECT u.id, u.role, u.telegram_id, td.chat_id, td.driver_name FROM usersff u ' .
        'LEFT JOIN telegram_drivers td ON td.chat_id = u.id WHERE u.id = ? FOR UPDATE',
        static function (mysqli_stmt $stmt) use ($driverId) {
            $stmt->bind_param('i', $driverId);
            $stmt->execute();
            $driverResult = $stmt->get_result();
            $row = $driverResult ? $driverResult->fetch_assoc() : null;
            if ($driverResult instanceof mysqli_result) {
                $driverResult->free();
            }
            return $row;
        },
        static function (mysqli $connection): string {
            return 'Не удалось подготовить запрос пользователя: ' . $connection->error;
        }
    );

    if (!$driverRow || ($driverRow['role'] ?? '') !== 'driver') {
        throw new RuntimeException('Водитель не найден.');
    }

    $driverRecordChatId = is_array($driverRecord) ? ($driverRecord['telegram_chat_id'] ?? null) : null;
    $driverRecordTelegramId = is_array($driverRecord) ? ($driverRecord['driver_telegram_id'] ?? null) : null;
    $driverRecordAccountTelegram = is_array($driverRecord) ? ($driverRecord['account_telegram_id'] ?? null) : null;
    $driverRecordDriverName = is_array($driverRecord) ? ($driverRecord['driver_name_primary'] ?? null) : null;
    $driverRecordTelegramName = is_array($driverRecord) ? ($driverRecord['telegram_driver_name'] ?? null) : null;

    $chatCandidates = [
        $driverRow['chat_id'] ?? null,
        $driverRecordChatId,
        $driverRecordTelegramId,
        $driverRow['telegram_id'] ?? null,
        $driverRecordAccountTelegram,
        $driverId,
        $driverRecordId,
    ];
    $chatId = 0;
    foreach ($chatCandidates as $candidate) {
        if ($candidate === null || $candidate === '') {
            continue;
        }
        $intCandidate = (int)$candidate;
        if ($intCandidate > 0) {
            $chatId = $intCandidate;
            break;
        }
    }
    if ($chatId <= 0) {
        $chatId = $driverId;
    }

    $driverNameSources = [
        $driverRow['driver_name'] ?? null,
        $driverRecordTelegramName,
        $driverRecordDriverName,
    ];
    $driverName = '';
    foreach ($driverNameSources as $source) {
        $normalized = normalizeDriverValue($source ?? null);
        if ($normalized !== '') {
            $driverName = $normalized;
            break;
        }
    }

    $scheduleIds = [];
    if ($driverName !== '') {
        $scheduleIds = prepareAndExecuteWithRetry(
            $conn,
            'SELECT id FROM schedules WHERE TRIM(driver_name) = ? FOR UPDATE',
            static function (mysqli_stmt $stmt) use ($driverName): array {
                $stmt->bind_param('s', $driverName);
                $stmt->execute();
                $scheduleRes = $stmt->get_result();
                $ids = [];
                while ($scheduleRes && ($row = $scheduleRes->fetch_assoc())) {
                    $ids[] = (int)$row['id'];
                }
                if ($scheduleRes instanceof mysqli_result) {
                    $scheduleRes->free();
                }
                return $ids;
            },
            static function (mysqli $connection): string {
                return 'Не удалось получить список рейсов: ' . $connection->error;
            }
        );
    }

    releaseDriverSchedules($conn, $scheduleIds, $driverName !== '' ? $driverName : null);
    if ($chatId > 0) {
        driver_clear_route_payload($chatId, $scheduleIds);
    }

    prepareAndExecuteWithRetry(
        $conn,
        'DELETE FROM driver_route_sequence WHERE chat_id = ?',
        static function (mysqli_stmt $stmt) use ($chatId): void {
            $stmt->bind_param('i', $chatId);
            $stmt->execute();
        },
        static function (mysqli $connection): string {
            return 'Не удалось очистить последовательность маршрутов: ' . $connection->error;
        }
    );

    prepareAndExecuteWithRetry(
        $conn,
        'DELETE FROM driver_route_history WHERE chat_id = ?',
        static function (mysqli_stmt $stmt) use ($chatId): void {
            $stmt->bind_param('i', $chatId);
            $stmt->execute();
        },
        static function (mysqli $connection): string {
            return 'Не удалось очистить историю маршрутов: ' . $connection->error;
        }
    );

    prepareAndExecuteWithRetry(
        $conn,
        'DELETE FROM telegram_drivers WHERE chat_id = ?',
        static function (mysqli_stmt $stmt) use ($chatId): void {
            $stmt->bind_param('i', $chatId);
            $stmt->execute();
        },
        static function (mysqli $connection): string {
            return 'Не удалось удалить профиль водителя: ' . $connection->error;
        }
    );

    prepareAndExecuteWithRetry(
        $conn,
        'DELETE FROM driver_registration WHERE chat_id = ?',
        static function (mysqli_stmt $stmt) use ($chatId): void {
            $stmt->bind_param('i', $chatId);
            $stmt->execute();
        },
        static function (mysqli $connection): string {
            return 'Не удалось удалить анкету водителя: ' . $connection->error;
        }
    );

    $deletedRows = prepareAndExecuteWithRetry(
        $conn,
        'DELETE FROM usersff WHERE id = ?',
        static function (mysqli_stmt $stmt) use ($driverId): int {
            $stmt->bind_param('i', $driverId);
            $stmt->execute();
            return $stmt->affected_rows;
        },
        static function (mysqli $connection): string {
            return 'Не удалось удалить пользователя: ' . $connection->error;
        }
    );
    if ($deletedRows <= 0) {
        throw new RuntimeException('Не удалось удалить пользователя.');
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Водитель удалён.',
        'released_schedules' => $scheduleIds,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
    }

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}