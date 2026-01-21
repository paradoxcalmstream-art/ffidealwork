<?php
require_once __DIR__ . '/../../session_init.php';
require_once __DIR__ . '/../../auth_helper.php';
require_once __DIR__ . '/../../error_handler.php';

try {
    requireRole(['accountant', 'admin', 'manager']);
    header('Content-Type: application/json; charset=utf-8');

    require_once __DIR__ . '/../../db_connection.php';

    $now = new DateTimeImmutable();
    
    // Текущий онлайн (активные в последние 10 минут)
    $onlineWindowMinutes = 10;
    $onlineThreshold = $now->sub(new DateInterval('PT' . $onlineWindowMinutes . 'M'))->format('Y-m-d H:i:s');
    
    // Видимые пользователи (активные в последние 2 минуты)
    $visibleWindowMinutes = 2;
    $visibleThreshold = $now->sub(new DateInterval('PT' . $visibleWindowMinutes . 'M'))->format('Y-m-d H:i:s');
    
    // Посещаемость за последние 24 часа
    $hours24Ago = $now->sub(new DateInterval('PT24H'))->format('Y-m-d H:i:s');
    
    $currentOnline = 0;
    $currentVisible = 0;
    $hourlyVisits = [];
    $source = null;
    $peakHour = null;
    $peakCount = 0;

    // Проверяем наличие таблицы user_sessions (для видимости)
    $sessionsTableCheck = $conn->query("SHOW TABLES LIKE 'user_sessions'");
    $hasSessionsTable = $sessionsTableCheck instanceof mysqli_result && $sessionsTableCheck->num_rows > 0;
    if ($sessionsTableCheck instanceof mysqli_result) {
        $sessionsTableCheck->free();
    }

    // Проверяем наличие таблицы user_logins
    $tableCheck = $conn->query("SHOW TABLES LIKE 'user_logins'");
    $hasUserLoginsTable = false;
    if ($tableCheck instanceof mysqli_result) {
        $hasUserLoginsTable = $tableCheck->num_rows > 0;
        $tableCheck->free();
    }

    // Видимость из user_sessions (если доступна)
    if ($hasSessionsTable) {
        $stmt = $conn->prepare('SELECT COUNT(DISTINCT user_id) AS cnt FROM user_sessions WHERE last_activity >= ?');
        if ($stmt) {
            $stmt->bind_param('s', $visibleThreshold);
            if (!$stmt->execute()) {
                if ($stmt->errno == 1615) {
                    $stmt->close();
                    $stmt = $conn->prepare('SELECT COUNT(DISTINCT user_id) AS cnt FROM user_sessions WHERE last_activity >= ?');
                    if ($stmt) {
                        $stmt->bind_param('s', $visibleThreshold);
                        if (!$stmt->execute()) {
                            error_log('get_online_stats.php: Failed to execute visible query after reprepare: ' . $stmt->error);
                            $stmt->close();
                            $stmt = null;
                        }
                    }
                } else {
                    error_log('get_online_stats.php: Failed to execute visible query: ' . $stmt->error);
                    $stmt->close();
                    $stmt = null;
                }
            }
            if ($stmt) {
                $stmt->bind_result($cnt);
                if ($stmt->fetch()) {
                    $currentVisible = (int) ($cnt ?? 0);
                }
                $stmt->close();
            }
        }
    }

    if ($hasUserLoginsTable) {
        $source = 'user_logins';
        
        // Текущий онлайн
        $stmt = $conn->prepare('SELECT COUNT(DISTINCT user_id) AS cnt FROM user_logins WHERE login_time >= ?');
        if ($stmt) {
            $stmt->bind_param('s', $onlineThreshold);
            if (!$stmt->execute()) {
                if ($stmt->errno == 1615) {
                    $stmt->close();
                    $stmt = $conn->prepare('SELECT COUNT(DISTINCT user_id) AS cnt FROM user_logins WHERE login_time >= ?');
                    if ($stmt) {
                        $stmt->bind_param('s', $onlineThreshold);
                        if (!$stmt->execute()) {
                            error_log('get_online_stats.php: Failed to execute online query after reprepare: ' . $stmt->error);
                            $stmt->close();
                            $stmt = null;
                        }
                    }
                } else {
                    error_log('get_online_stats.php: Failed to execute online query: ' . $stmt->error);
                    $stmt->close();
                    $stmt = null;
                }
            }
            if ($stmt) {
                $stmt->bind_result($cnt);
                if ($stmt->fetch()) {
                    $currentOnline = (int) ($cnt ?? 0);
                }
                $stmt->close();
            }
        }

        // Посещаемость по часам за последние 24 часа
        $stmt = $conn->prepare("
            SELECT 
                DATE_FORMAT(login_time, '%Y-%m-%d %H:00:00') AS hour_slot,
                COUNT(DISTINCT user_id) AS unique_users
            FROM user_logins 
            WHERE login_time >= ?
            GROUP BY hour_slot
            ORDER BY hour_slot ASC
        ");
        if ($stmt) {
            $stmt->bind_param('s', $hours24Ago);
            if (!$stmt->execute()) {
                if ($stmt->errno == 1615) {
                    $stmt->close();
                    $stmt = $conn->prepare("
                        SELECT 
                            DATE_FORMAT(login_time, '%Y-%m-%d %H:00:00') AS hour_slot,
                            COUNT(DISTINCT user_id) AS unique_users
                        FROM user_logins 
                        WHERE login_time >= ?
                        GROUP BY hour_slot
                        ORDER BY hour_slot ASC
                    ");
                    if ($stmt) {
                        $stmt->bind_param('s', $hours24Ago);
                        if (!$stmt->execute()) {
                            error_log('get_online_stats.php: Failed to execute hourly visits query after reprepare: ' . $stmt->error);
                            $stmt->close();
                            $stmt = null;
                        }
                    }
                } else {
                    error_log('get_online_stats.php: Failed to execute hourly visits query: ' . $stmt->error);
                    $stmt->close();
                    $stmt = null;
                }
            }
            if ($stmt) {
                $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $hourSlot = $row['hour_slot'];
                $count = (int) ($row['unique_users'] ?? 0);
                $hourlyVisits[] = [
                    'hour' => $hourSlot,
                    'count' => $count,
                ];
                
                if ($count > $peakCount) {
                    $peakCount = $count;
                    $peakHour = $hourSlot;
                }
            }
            $stmt->close();
        }
    } else {
        // Если нет user_logins, но есть user_sessions, используем их для онлайна и посещаемости
        if ($hasSessionsTable) {
            $source = 'user_sessions';
            
            // Текущий онлайн из user_sessions
            $stmt = $conn->prepare('SELECT COUNT(DISTINCT user_id) AS cnt FROM user_sessions WHERE last_activity >= ?');
            if ($stmt) {
                $stmt->bind_param('s', $onlineThreshold);
                if (!$stmt->execute()) {
                    if ($stmt->errno == 1615) {
                        $stmt->close();
                        $stmt = $conn->prepare('SELECT COUNT(DISTINCT user_id) AS cnt FROM user_sessions WHERE last_activity >= ?');
                        if ($stmt) {
                            $stmt->bind_param('s', $onlineThreshold);
                            if (!$stmt->execute()) {
                                error_log('get_online_stats.php: Failed to execute online from sessions query after reprepare: ' . $stmt->error);
                                $stmt->close();
                                $stmt = null;
                            }
                        }
                    } else {
                        error_log('get_online_stats.php: Failed to execute online from sessions query: ' . $stmt->error);
                        $stmt->close();
                        $stmt = null;
                    }
                }
                if ($stmt) {
                    $stmt->bind_result($cnt);
                    if ($stmt->fetch()) {
                        $currentOnline = (int) ($cnt ?? 0);
                    }
                    $stmt->close();
                }
            }

            // Посещаемость по часам за последние 24 часа из user_sessions
            $stmt = $conn->prepare("
                SELECT 
                    DATE_FORMAT(last_activity, '%Y-%m-%d %H:00:00') AS hour_slot,
                    COUNT(DISTINCT user_id) AS unique_users
                FROM user_sessions 
                WHERE last_activity >= ?
                GROUP BY hour_slot
                ORDER BY hour_slot ASC
            ");
            if ($stmt) {
                $stmt->bind_param('s', $hours24Ago);
                if (!$stmt->execute()) {
                    if ($stmt->errno == 1615) {
                        $stmt->close();
                        $stmt = $conn->prepare("
                            SELECT 
                                DATE_FORMAT(last_activity, '%Y-%m-%d %H:00:00') AS hour_slot,
                                COUNT(DISTINCT user_id) AS unique_users
                            FROM user_sessions 
                            WHERE last_activity >= ?
                            GROUP BY hour_slot
                            ORDER BY hour_slot ASC
                        ");
                        if ($stmt) {
                            $stmt->bind_param('s', $hours24Ago);
                            if (!$stmt->execute()) {
                                error_log('get_online_stats.php: Failed to execute hourly from sessions query after reprepare: ' . $stmt->error);
                                $stmt->close();
                                $stmt = null;
                            }
                        }
                    } else {
                        error_log('get_online_stats.php: Failed to execute hourly from sessions query: ' . $stmt->error);
                        $stmt->close();
                        $stmt = null;
                    }
                }
                if ($stmt) {
                    $result = $stmt->get_result();
                
                while ($row = $result->fetch_assoc()) {
                    $hourSlot = $row['hour_slot'];
                    $count = (int) ($row['unique_users'] ?? 0);
                    $hourlyVisits[] = [
                        'hour' => $hourSlot,
                        'count' => $count,
                    ];
                    
                    if ($count > $peakCount) {
                        $peakCount = $count;
                        $peakHour = $hourSlot;
                    }
                }
                $stmt->close();
            }
        } else {
            // Fallback на usersff.last_login
            $columnCheck = $conn->query("SHOW COLUMNS FROM usersff LIKE 'last_login'");
            if ($columnCheck instanceof mysqli_result && $columnCheck->num_rows > 0) {
                $source = 'usersff.last_login';
                
                // Текущий онлайн
                $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM usersff WHERE last_login IS NOT NULL AND last_login >= ?');
                if ($stmt) {
                    $stmt->bind_param('s', $onlineThreshold);
                    if (!$stmt->execute()) {
                        if ($stmt->errno == 1615) {
                            $stmt->close();
                            $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM usersff WHERE last_login IS NOT NULL AND last_login >= ?');
                            if ($stmt) {
                                $stmt->bind_param('s', $onlineThreshold);
                                if (!$stmt->execute()) {
                                    error_log('get_online_stats.php: Failed to execute online from usersff query after reprepare: ' . $stmt->error);
                                    $stmt->close();
                                    $stmt = null;
                                }
                            }
                        } else {
                            error_log('get_online_stats.php: Failed to execute online from usersff query: ' . $stmt->error);
                            $stmt->close();
                            $stmt = null;
                        }
                    }
                    if ($stmt) {
                        $stmt->bind_result($cnt);
                        if ($stmt->fetch()) {
                            $currentOnline = (int) ($cnt ?? 0);
                        }
                        $stmt->close();
                    }
                }

                // Посещаемость по часам за последние 24 часа
                $stmt = $conn->prepare("
                    SELECT 
                        DATE_FORMAT(last_login, '%Y-%m-%d %H:00:00') AS hour_slot,
                        COUNT(*) AS unique_users
                    FROM usersff 
                    WHERE last_login IS NOT NULL AND last_login >= ?
                    GROUP BY hour_slot
                    ORDER BY hour_slot ASC
                ");
                if ($stmt) {
                    $stmt->bind_param('s', $hours24Ago);
                    if (!$stmt->execute()) {
                        if ($stmt->errno == 1615) {
                            $stmt->close();
                            $stmt = $conn->prepare("
                                SELECT 
                                    DATE_FORMAT(last_login, '%Y-%m-%d %H:00:00') AS hour_slot,
                                    COUNT(*) AS unique_users
                                FROM usersff 
                                WHERE last_login IS NOT NULL AND last_login >= ?
                                GROUP BY hour_slot
                                ORDER BY hour_slot ASC
                            ");
                            if ($stmt) {
                                $stmt->bind_param('s', $hours24Ago);
                                if (!$stmt->execute()) {
                                    error_log('get_online_stats.php: Failed to execute hourly from usersff query after reprepare: ' . $stmt->error);
                                    $stmt->close();
                                    $stmt = null;
                                }
                            }
                        } else {
                            error_log('get_online_stats.php: Failed to execute hourly from usersff query: ' . $stmt->error);
                            $stmt->close();
                            $stmt = null;
                        }
                    }
                    if ($stmt) {
                        $result = $stmt->get_result();
                    
                    while ($row = $result->fetch_assoc()) {
                        $hourSlot = $row['hour_slot'];
                        $count = (int) ($row['unique_users'] ?? 0);
                        $hourlyVisits[] = [
                            'hour' => $hourSlot,
                            'count' => $count,
                        ];
                        
                        if ($count > $peakCount) {
                            $peakCount = $count;
                            $peakHour = $hourSlot;
                        }
                    }
                    $stmt->close();
                }
            }
            
            if ($columnCheck instanceof mysqli_result) {
                $columnCheck->free();
            }
        }
    }

    // Если есть user_sessions, дополняем данные о видимости по часам
    if ($hasSessionsTable) {
        $stmt = $conn->prepare("
            SELECT 
                DATE_FORMAT(last_activity, '%Y-%m-%d %H:00:00') AS hour_slot,
                COUNT(DISTINCT user_id) AS unique_users
            FROM user_sessions 
            WHERE last_activity >= ?
            GROUP BY hour_slot
            ORDER BY hour_slot ASC
        ");
        if ($stmt) {
            $stmt->bind_param('s', $hours24Ago);
            if (!$stmt->execute()) {
                if ($stmt->errno == 1615) {
                    $stmt->close();
                    $stmt = $conn->prepare("
                        SELECT 
                            DATE_FORMAT(last_activity, '%Y-%m-%d %H:00:00') AS hour_slot,
                            COUNT(DISTINCT user_id) AS unique_users
                        FROM user_sessions 
                        WHERE last_activity >= ?
                        GROUP BY hour_slot
                        ORDER BY hour_slot ASC
                    ");
                    if ($stmt) {
                        $stmt->bind_param('s', $hours24Ago);
                        if (!$stmt->execute()) {
                            error_log('get_online_stats.php: Failed to execute visibility hourly query after reprepare: ' . $stmt->error);
                            $stmt->close();
                            $stmt = null;
                        }
                    }
                } else {
                    error_log('get_online_stats.php: Failed to execute visibility hourly query: ' . $stmt->error);
                    $stmt->close();
                    $stmt = null;
                }
            }
            if ($stmt) {
                $result = $stmt->get_result();
            
            $visibleMap = [];
            while ($row = $result->fetch_assoc()) {
                $visibleMap[$row['hour_slot']] = (int) ($row['unique_users'] ?? 0);
            }
            $stmt->close();
            
            // Объединяем данные о видимости с посещаемостью
            if (!empty($hourlyVisits)) {
                foreach ($hourlyVisits as &$visit) {
                    $visit['visible'] = $visibleMap[$visit['hour']] ?? 0;
                }
                unset($visit);
            } else if (!empty($visibleMap)) {
                // Если hourlyVisits пустой, но есть данные о видимости, создаем структуру из видимости
                foreach ($visibleMap as $hourSlot => $visibleCount) {
                    $hourlyVisits[] = [
                        'hour' => $hourSlot,
                        'count' => $visibleCount,
                        'visible' => $visibleCount,
                    ];
                    if ($visibleCount > $peakCount) {
                        $peakCount = $visibleCount;
                        $peakHour = $hourSlot;
                    }
                }
            }
        }
    }

    // Заполняем пропущенные часы нулями для полных 24 часов
    $filledHourlyVisits = [];
    $startTime = new DateTimeImmutable($hours24Ago);
    $endTime = new DateTimeImmutable();
    
    // Округляем до начала часа (включая текущий час)
    $currentHour = $startTime->setTime((int)$startTime->format('H'), 0, 0);
    $endHour = $endTime->setTime((int)$endTime->format('H'), 0, 0);
    
    $visitsMap = [];
    foreach ($hourlyVisits as $visit) {
        $visitsMap[$visit['hour']] = $visit;
    }
    
    // Включаем все часы от начала до текущего часа включительно
    while ($currentHour <= $endHour) {
        $hourKey = $currentHour->format('Y-m-d H:00:00');
        $filledHourlyVisits[] = [
            'hour' => $hourKey,
            'count' => $visitsMap[$hourKey]['count'] ?? 0,
            'visible' => $visitsMap[$hourKey]['visible'] ?? 0,
        ];
        $currentHour = $currentHour->add(new DateInterval('PT1H'));
    }
    
    // Если данных меньше 24 часов, ограничиваем до максимум 24 часов
    if (count($filledHourlyVisits) > 24) {
        $filledHourlyVisits = array_slice($filledHourlyVisits, -24);
    }

    $response = [
        'success' => true,
        'data' => [
            'current_online' => $currentOnline,
            'current_visible' => $currentVisible,
            'hourly_visits' => $filledHourlyVisits,
            'peak_hour' => $peakHour,
            'peak_count' => $peakCount,
            'checked_at' => $now->format(DATE_ATOM),
            'source' => $source,
            'has_visibility' => $hasSessionsTable,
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
?>
