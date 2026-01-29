<?php

declare(strict_types=1);

// ПЕРВЫМ делом подключаем error_handler, чтобы перехватывать все ошибки
require_once __DIR__ . '/../error_handler.php';

// СРАЗУ устанавливаем заголовок JSON, чтобы даже при ошибках вернуть JSON
header('Content-Type: application/json; charset=utf-8');

try {
    require_once __DIR__ . '/../db_connection.php';

    // Проверяем, что соединение установлено
    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new RuntimeException('Ошибка подключения к базе данных');
    }

function respondError(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode([
        'success' => false,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function normaliseBadge(?string $rawBadge): array
{
    $label = '';
    $color = '#2563eb';

    if ($rawBadge === null || $rawBadge === '') {
        return [
            'label' => $label,
            'color' => $color,
        ];
    }

    $parts = array_map('trim', explode('|', $rawBadge));
    if (count($parts) === 1) {
        $labelCandidate = $parts[0];
        if ($labelCandidate !== '') {
            $label = $labelCandidate;
        }
    } else {
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if (preg_match('/^#([\da-fA-F]{3}|[\da-fA-F]{6})$/', $part) === 1) {
                $color = $part;
                continue;
            }

            if ($label === '') {
                $label = $part;
            }
        }

        if ($label === '' && $parts[0] !== '') {
            $label = $parts[0];
        }
    }

    return [
        'label' => $label,
        'color' => $color,
    ];
}

function buildExcerpt(string $text, int $length = 180): string
{
    $cleanText = trim(strip_tags($text));
    if ($cleanText === '') {
        return '';
    }

    if (mb_strlen($cleanText) <= $length) {
        return $cleanText;
    }

    $excerpt = mb_substr($cleanText, 0, $length);
    $lastSpace = mb_strrpos($excerpt, ' ');
    if ($lastSpace !== false && $lastSpace > (int)($length * 0.6)) {
        $excerpt = mb_substr($excerpt, 0, $lastSpace);
    }

    return rtrim($excerpt, '.,;:!') . '…';
}

function detectMediaItems(?string $rawMedia): array
{
    if ($rawMedia === null) {
        return [];
    }

    $rawMedia = trim($rawMedia);
    if ($rawMedia === '') {
        return [];
    }

    $items = [];

    if ($rawMedia[0] === '[') {
        $decoded = json_decode($rawMedia, true);
        if (is_array($decoded)) {
            $items = $decoded;
        }
    }

    if (empty($items)) {
        $items = preg_split('/[\n,]+/', $rawMedia);
    }

    $media = [];
    foreach ($items as $item) {
        $url = '';
        $explicitType = null;

        if (is_array($item)) {
            $url = isset($item['url']) ? trim((string)$item['url']) : '';
            $explicitType = isset($item['type']) ? strtolower((string)$item['type']) : null;
        } elseif (is_string($item)) {
            $url = trim($item);
        }

        if ($url === '') {
            continue;
        }

        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $isVideo = $explicitType === 'video' || (
            $explicitType === null
            && preg_match('/\.(mp4|webm|ogg)$/i', (string)$path) === 1
        );

        $media[] = [
            'url' => $url,
            'type' => $isVideo ? 'video' : 'image',
        ];
    }

    return $media;
}

    $now = date('Y-m-d H:i:s');

    $query = $conn->prepare(
        "SELECT id, title, body, media_url, badge, button_url, is_pinned, published_at, created_at
         FROM posts
         WHERE status = 'published'
           AND (published_at IS NULL OR published_at <= ?)
         ORDER BY is_pinned DESC, COALESCE(published_at, created_at) DESC, id DESC"
    );

    if (!$query) {
        throw new RuntimeException('Не удалось подготовить запрос: ' . $conn->error);
    }

    $query->bind_param('s', $now);
    $query->execute();
    $result = $query->get_result();

    $posts = [];

    while ($row = $result->fetch_assoc()) {
        $media = detectMediaItems($row['media_url']);
        $badge = normaliseBadge($row['badge']);
        $publishedAt = $row['published_at'];

        $posts[] = [
            'id' => (int)$row['id'],
            'title' => $row['title'] ?? '',
            'body' => $row['body'] ?? '',
            'excerpt' => buildExcerpt((string)($row['body'] ?? '')),
            'badge' => $badge,
            'button_url' => $row['button_url'] ?? null,
            'is_pinned' => (int)$row['is_pinned'] === 1,
            'published_at' => $publishedAt,
            'published_at_iso' => $publishedAt ? date(DATE_ATOM, strtotime($publishedAt)) : null,
            'media' => $media,
        ];
    }

    $query->close();

    $nextRefreshAt = null;
    $scheduledStmt = $conn->prepare(
        "SELECT MIN(scheduled_for) AS next_time
         FROM posts
         WHERE status = 'scheduled' AND scheduled_for IS NOT NULL AND scheduled_for > ?"
    );

    if ($scheduledStmt) {
        $scheduledStmt->bind_param('s', $now);
        $scheduledStmt->execute();
        $scheduledResult = $scheduledStmt->get_result();
        if ($scheduledRow = $scheduledResult->fetch_assoc()) {
            if (!empty($scheduledRow['next_time'])) {
                $nextRefreshAt = date(DATE_ATOM, strtotime($scheduledRow['next_time']));
            }
        }
        $scheduledStmt->close();
    }

    $response = [
        'success' => true,
        'data' => $posts,
        'next_refresh_at' => $nextRefreshAt,
        'server_time' => date(DATE_ATOM),
    ];

    echo json_encode($response, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    // Убеждаемся, что заголовок установлен
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
    }
    
    respondError(500, 'Ошибка сервера: ' . $e->getMessage());
} finally {
    // Закрываем соединение только если оно было установлено
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
