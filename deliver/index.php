<?php
// deliver/index.php: Dashboard page for the delivery role
//
// This page displays a list of all pending pick‑up requests so that the
// courier (доставщик) can see where and when to collect the goods. The
// courier does not update statuses manually; instead they will scan a QR
// code associated with a specific pick‑up and confirm that they have
// collected the correct order. Once the scan is confirmed, the system
// updates the record and marks the pick‑up as completed.

// Include your database connection here. The file db_connection.php
// should create a variable `$conn` with an active MySQLi or PDO
// connection. If you store connection logic elsewhere, update the
// require path accordingly.
require_once __DIR__ . '/../db_connection.php';

// Запускаем сессию и проверяем, что роль пользователя — доставщик. Иначе перенаправляем.
require_once '../session_init.php';
session_start();
// Убедимся, что только доставщики могут просматривать эту страницу
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'deliverer') {
    header('Location: /index.php');
    exit();
}

// ID текущего доставщика (используем для фильтрации своих заявок)
$delivererId = (int)($_SESSION['user_id'] ?? 0);

// Определяем фильтр: active|own|archive
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'active';

// Построим условие WHERE в зависимости от выбранного фильтра.
$statusCondition = '';
switch ($filter) {
    case 'own':
        // Заявки, принятые текущим доставщиком и находящиеся в работе
        $statusCondition = "p.status IN ('accepted','in_transit') AND p.assigned_to = " . $delivererId;
        break;
    case 'archive':
        // Выполненные (забранные или доставленные)
        $statusCondition = "p.status IN ('picked_up','delivered')";
        break;
    case 'active':
    default:
        // Свободные новые заявки, которые ещё не принял ни один доставщик
        $statusCondition = "p.status = 'new' AND p.assigned_to IS NULL";
        break;
}

// Фильтр по городу (tabs города). Значение 'all' — без фильтра.
$cityParam = isset($_GET['city']) ? trim((string)$_GET['city']) : 'all';
$activeCity = ($cityParam === '') ? '' : $cityParam;
$conditions = [];
if ($statusCondition !== '') {
    $conditions[] = $statusCondition;
}

// Будем использовать COALESCE(c.name, sc.city), поэтому присоединяем города к расписаниям.
$cityCondition = '';
if ($activeCity !== 'all') {
    if ($activeCity === '') {
        // Пустое значение — заявки без указанного города
        $cityCondition = "(COALESCE(c.name, sc.city) = '' OR COALESCE(c.name, sc.city) IS NULL)";
    } else {
        $cityEscaped = mysqli_real_escape_string($conn, $activeCity);
        $cityCondition = "COALESCE(c.name, sc.city) = '" . $cityEscaped . "'";
    }
    if ($cityCondition !== '') {
        $conditions[] = $cityCondition;
    }
}

// Параметры пагинации
$defaultLimit = 20;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : $defaultLimit;
$limit = max(1, min($limit, 100));
$lastId = isset($_GET['last_id']) ? (int)$_GET['last_id'] : 0;
if ($lastId > 0) {
    $conditions[] = 'p.id < ' . $lastId;
}

// Оптимизированный запрос: используем индексы и выбираем только нужные поля
$query = "SELECT p.id, p.order_id, p.address, p.contact_name, p.contact_phone, "
        . "p.goods_list, p.latitude, p.longitude, p.status, p.assigned_to, p.task_number, p.accepted_at, "
        . "p.requested_at, "
        . "s.accept_time, "
        . "sc.accept_date AS schedule_accept_date, "
        . "sc.delivery_date AS schedule_delivery_date, "
        . "COALESCE(c.name, sc.city) AS pickup_city "
        . "FROM pickups p "
        . "LEFT JOIN shipments s ON s.order_id = p.order_id "
        . "LEFT JOIN orders o ON o.order_id = p.order_id "
        . "LEFT JOIN schedules sc ON sc.id = o.schedule_id "
        . "LEFT JOIN cities c ON c.id = sc.city ";

$whereClause = $conditions ? ('WHERE ' . implode(' AND ', $conditions) . ' ') : '';
$query .= $whereClause . "ORDER BY p.id DESC LIMIT " . $limit;

// Профилирование запросов (временно для отладки)
$startTime = microtime(true);

// Собираем доступные города для табов - ОПТИМИЗИРОВАННЫЙ запрос
$cityConditions = [];
if ($statusCondition !== '') {
    $cityConditions[] = $statusCondition;
}
$cityWhereClause = $cityConditions ? ('WHERE ' . implode(' AND ', $cityConditions) . ' ') : '';
$citiesQuery = "SELECT DISTINCT COALESCE(c.name, sc.city) AS pickup_city "
             . "FROM pickups p "
             . "LEFT JOIN orders o ON o.order_id = p.order_id "
             . "LEFT JOIN schedules sc ON sc.id = o.schedule_id "
             . "LEFT JOIN cities c ON c.id = sc.city "
             . $cityWhereClause
             . "ORDER BY pickup_city ASC LIMIT 50";
$citiesResult = $conn->query($citiesQuery);
$pickupCities = [
    [
        'value' => 'all',
        'label' => 'Все',
    ],
];
if ($citiesResult) {
    $seenValues = [];
    while ($cityRow = $citiesResult->fetch_assoc()) {
        $value = isset($cityRow['pickup_city']) ? (string)$cityRow['pickup_city'] : '';
        $label = trim($value) !== '' ? $value : 'Без города';
        if (!in_array($value, $seenValues, true)) {
            $pickupCities[] = [
                'value' => $value,
                'label' => $label,
            ];
            $seenValues[] = $value;
        }
    }
    $citiesResult->free();
}

$statusTabs = [
    'active'  => 'Активные',
    'own'     => 'Выполняются',
    'archive' => 'Архив',
];

$citiesTime = microtime(true) - $startTime;

$queryStartTime = microtime(true);
$result = $conn->query($query);
$queryTime = microtime(true) - $queryStartTime;

// Вывод времени выполнения в консоль браузера (для отладки)
$totalTime = microtime(true) - $startTime;
$debugInfo = [
    'cities_query_time' => round($citiesTime * 1000, 2) . 'ms',
    'main_query_time' => round($queryTime * 1000, 2) . 'ms',
    'total_php_time' => round($totalTime * 1000, 2) . 'ms'
];

if (!$result) {
    $errorMessage = $conn->error;
    error_log('Ошибка выполнения запроса: ' . $errorMessage);
    if (defined('DEBUG') && DEBUG) {
        die('Ошибка базы данных: ' . htmlspecialchars($errorMessage));
    } else {
        die('Ошибка базы данных. Пожалуйста, попробуйте позже.');
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Задания на забор</title>
    <style>
        /* Общие стили */
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: #f0f2f5;
            color: #222;
        }
        .filters {
            margin-bottom: 20px;
        }
        .tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 0 0 12px 0;
            padding: 0;
            list-style: none;
        }
        .tabs:last-of-type {
            margin-bottom: 0;
        }
        .tab {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 14px;
            border-radius: 999px;
            background: #e5e7eb;
            color: #374151;
            font-weight: 600;
            font-size: 14px;
            text-decoration: none;
            transition: background 0.2s, color 0.2s, box-shadow 0.2s;
        }
        .tab:hover {
            background: #d1d5db;
        }
        .tab--active {
            background: #0d47a1;
            color: #fff;
            box-shadow: 0 4px 12px rgba(13, 71, 161, 0.3);
        }
        /* Шапка */
        .header {
            position: sticky;
            top: 0;
            z-index: 100;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px 20px;
            background: #0d47a1;
            color: #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .header .title {
            font-size: 22px;
            font-weight: 600;
        }
        .header .exit {
            color: #fff;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
        }
        /* Контейнер */
        .container {
            max-width: 900px;
            margin: 20px auto;
            padding: 0 16px;
        }
        /* Статистика */
        .stats {
            background: #fff;
            border-radius: 12px;
            padding: 18px 20px;
            margin-bottom: 18px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .stats__header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }
        .stats__title {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            color: #0d47a1;
        }
        .stats__refresh {
            padding: 8px 12px;
            border-radius: 8px;
            background: #e5e7eb;
            border: none;
            cursor: pointer;
            font-weight: 600;
            transition: background 0.2s;
        }
        .stats__refresh:hover { background: #d1d5db; }
        .stats__cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 12px;
        }
        .stats-card {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 14px;
            background: linear-gradient(180deg, #f8fafc 0%, #fff 100%);
        }
        .stats-card__title {
            font-weight: 700;
            margin: 0 0 6px;
            color: #111827;
        }
        .stats-card__subtitle {
            margin: 0 0 10px;
            color: #6b7280;
            font-size: 13px;
        }
        .stats-metric {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
            color: #374151;
        }
        .stats-metric strong { font-size: 18px; }
        .stats-bar {
            position: relative;
            height: 8px;
            border-radius: 999px;
            background: #e5e7eb;
            overflow: hidden;
            margin-top: 8px;
        }
        .stats-bar__fill {
            position: absolute;
            top: 0;
            left: 0;
            height: 100%;
            background: linear-gradient(90deg, #0ea5e9, #0d47a1);
            width: 0;
            transition: width 0.3s ease;
        }
        .stats__empty {
            color: #6b7280;
            font-size: 14px;
            margin: 0;
        }
        .stats--loading .stats__refresh {
            opacity: 0.7;
            cursor: progress;
        }
        /* Карточка */
        .card {
            background: #fff;
            border-radius: 12px;
            padding: 20px 24px;
            margin-bottom: 18px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            cursor: pointer;
        }
        /* Состояния карточек */
        .card.card-new {
            /* свободная заявка */
            border-left: 6px solid #0ea5e9; /* голубой */
        }
        .card.card-own {
            /* заявка, принятая текущим доставщиком */
            border-left: 6px solid #14b8a6; /* зеленый */
            background: #f0fdf4;
        }
        .card.card-taken {
            /* заявка, занятая другим доставщиком */
            border-left: 6px solid #fbbf24; /* желтый */
            background: #fffbeb;
            opacity: 0.7;
        }
        .card.card-completed {
            /* заявка завершена (архив) */
            border-left: 6px solid #a3a3a3; /* серый */
            background: #f5f5f5;
            opacity: 0.6;
        }
        .card h2 {
            margin: 0 0 10px 0;
            font-size: 19px;
            font-weight: 700;
        }
        .schedule-badge {
            display: inline-block;
            margin-bottom: 12px;
            padding: 6px 12px;
            border-radius: 999px;
            background: #e3f2fd;
            color: #0d47a1;
            font-weight: 600;
            font-size: 14px;
        }
        .schedule-badge span {
            margin-right: 6px;
            text-transform: uppercase;
            font-size: 12px;
            letter-spacing: 0.03em;
            color: #0b3c91;
        }
        .card .info {
            margin-bottom: 6px;
            font-size: 15px;
            color: #555;
        }
        .card .info strong {
            color: #333;
        }
        .card .actions {
            margin-top: 14px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .card .actions .hint {
            flex: 1 1 100%;
            padding: 10px 14px;
            border-radius: 8px;
            background: #e0f2fe;
            color: #1e3a8a;
            font-weight: 500;
            line-height: 1.4;
        }
        .btn {
            display: inline-block;
            padding: 10px 14px;
            border-radius: 8px;
            color: #fff;
            font-weight: 600;
            text-decoration: none;
            transition: background 0.2s;
        }
        .btn.yandex {
            background: #007acc;
        }
        .btn.yandex:hover {
            background: #005fa3;
        }
        .btn.google {
            background: #10b981;
        }
        .btn.google:hover {
            background: #0e9d69;
        }
        .btn.confirm {
            background: #f97316;
        }
        .btn.confirm:hover {
            background: #ea580c;
        }
        .no-tasks {
            text-align: center;
            padding: 30px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            font-size: 16px;
            color: #666;
        }  /* Стили модального окна */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
        .modal-content {
            background: #fff;
            border-radius: 8px;
            padding: 20px;
            max-width: 500px;
            width: 90%;
            max-height: 90%;
            overflow-y: auto;
            position: relative;
        }
        .modal-close {
            position: absolute;
            top: 8px;
            right: 12px;
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
        }
        .schedule-highlight {
            margin: 12px 0;
            padding: 10px 14px;
            border-left: 4px solid #0d47a1;
            background: #e3f2fd;
            font-weight: 600;
            color: #0d47a1;
        }
        .toast-container {
            position: fixed;
            top: 16px;
            right: 16px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            z-index: 2000;
            max-width: 320px;
        }
        .toast {
            background: #0d47a1;
            color: #fff;
            padding: 12px 14px;
            border-radius: 10px;
            box-shadow: 0 6px 18px rgba(0,0,0,0.15);
            font-weight: 600;
            line-height: 1.4;
            animation: fadein 0.3s ease;
        }
        .toast--warning {
            background: #f59e0b;
            color: #1f2937;
        }
        @keyframes fadein {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .card.card-just-added {
            box-shadow: 0 10px 24px rgba(13, 71, 161, 0.2);
            animation: pulse 1.2s ease;
        }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 rgba(13, 71, 161, 0.2); }
            50% { box-shadow: 0 0 16px rgba(13, 71, 161, 0.3); }
            100% { box-shadow: 0 0 0 rgba(13, 71, 161, 0.2); }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="title">Задания на забор</div>
        <a class="exit" href="../logout.php">Выйти</a>
    </header>
    <main class="container">
  <section class="stats" id="stats-section">
    <div class="stats__header">
      <h2 class="stats__title">Статистика</h2>
      <button type="button" class="stats__refresh" id="stats-refresh">Обновить</button>
    </div>
    <div class="stats__cards" id="stats-cards">
      <div class="stats-card" data-period="day">
        <h3 class="stats-card__title">Сегодня</h3>
        <p class="stats-card__subtitle">Агрегаты за последние 24 часа</p>
        <div class="stats-metric"><span>Выполнено</span><strong data-metric="completed">—</strong></div>
        <div class="stats-metric"><span>Среднее время</span><strong data-metric="avg_time">—</strong></div>
        <div class="stats-metric"><span>Своевременность</span><strong data-metric="on_time">—</strong></div>
        <div class="stats-bar"><div class="stats-bar__fill" data-metric="on_time_bar"></div></div>
      </div>
      <div class="stats-card" data-period="week">
        <h3 class="stats-card__title">Неделя</h3>
        <p class="stats-card__subtitle">Последние 7 дней</p>
        <div class="stats-metric"><span>Выполнено</span><strong data-metric="completed">—</strong></div>
        <div class="stats-metric"><span>Среднее время</span><strong data-metric="avg_time">—</strong></div>
        <div class="stats-metric"><span>Своевременность</span><strong data-metric="on_time">—</strong></div>
        <div class="stats-bar"><div class="stats-bar__fill" data-metric="on_time_bar"></div></div>
      </div>
      <div class="stats-card" data-period="month">
        <h3 class="stats-card__title">Месяц</h3>
        <p class="stats-card__subtitle">Последние 30 дней</p>
        <div class="stats-metric"><span>Выполнено</span><strong data-metric="completed">—</strong></div>
        <div class="stats-metric"><span>Среднее время</span><strong data-metric="avg_time">—</strong></div>
        <div class="stats-metric"><span>Своевременность</span><strong data-metric="on_time">—</strong></div>
        <div class="stats-bar"><div class="stats-bar__fill" data-metric="on_time_bar"></div></div>
      </div>
    </div>
    <p class="stats__empty" id="stats-empty" style="display:none;">Нет завершённых заявок за выбранные периоды.</p>
  </section>
  <!-- Фильтры -->
  <div class="filters">
    <nav class="tabs tabs--cities">
      <?php foreach ($pickupCities as $cityItem): ?>
        <?php
          $cityValue = $cityItem['value'];
          $cityLabel = $cityItem['label'];
          $isCityActive = ($activeCity === 'all' && $cityValue === 'all')
              || ($activeCity !== 'all' && $cityValue === $activeCity);
          $cityLinkQuery = http_build_query([
              'filter' => $filter,
              'city'   => $cityValue,
          ]);
        ?>
        <a class="tab <?= $isCityActive ? 'tab--active' : '' ?>" href="?<?= htmlspecialchars($cityLinkQuery) ?>"><?= htmlspecialchars($cityLabel) ?></a>
      <?php endforeach; ?>
    </nav>
    <nav class="tabs tabs--statuses">
      <?php foreach ($statusTabs as $statusValue => $statusLabel): ?>
        <?php
          $isStatusActive = ($filter === $statusValue);
          $statusLinkQuery = http_build_query([
              'filter' => $statusValue,
              'city'   => $activeCity,
          ]);
        ?>
        <a class="tab <?= $isStatusActive ? 'tab--active' : '' ?>" href="?<?= htmlspecialchars($statusLinkQuery) ?>"><?= htmlspecialchars($statusLabel) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
  <?php
    $pickups = [];
    $nextCursor = null;
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $pickups[] = $row;
        }
        if (!empty($pickups)) {
            $ids = array_column($pickups, 'id');
            $nextCursor = min($ids);
        }
    }
  ?>
  <div id="pickup-list" data-next-cursor="<?= $nextCursor !== null ? (int)$nextCursor : '' ?>" data-limit="<?= (int)$limit ?>" data-has-more="<?= ($pickups && count($pickups) === $limit) ? '1' : '0' ?>">
  <?php if (!empty($pickups)): ?>
  <?php foreach ($pickups as $row): ?>
    <?php
      $taskId       = (int)$row['id'];
      $status       = $row['status'];
      $assigned     = (int)($row['assigned_to'] ?? 0);
      $isInTransit  = ($status === 'in_transit');
      $isAccepted   = ($status === 'accepted');
      $isOwn        = (in_array($status, ['accepted','in_transit'], true) && $assigned === $delivererId);

      // Класс карточки по статусу (минимальные стили подсветки)
      $cardClass = 'card';
      if ($status === 'new') {
          $cardClass .= ' card-new';
      } elseif ($isAccepted || $isInTransit) {
          $cardClass .= $isOwn ? ' card-own' : ' card-taken';
      } elseif (in_array($status, ['picked_up','delivered'], true)) {
          $cardClass .= ' card-completed';
      }

      // Заголовок: Задание №N или fallback на ID
      $title = !empty($row['task_number'])
        ? ('Задание №' . (int)$row['task_number'])
        : ('Задание #' . $taskId);

      $contactName  = trim((string)($row['contact_name'] ?? ''));
      $contactPhone = trim((string)($row['contact_phone'] ?? ''));
      $address      = trim((string)($row['address'] ?? ''));
      $acceptedAt   = $row['accepted_at'] ?? '';
      $requestedAt  = $row['requested_at'] ?? '';
      $acceptTime   = $row['accept_time'] ?? '';
      $lat = $row['latitude']  ?? null;
      $lng = $row['longitude'] ?? null;
      $scheduleAcceptDate = $row['schedule_accept_date'] ?? '';
      $pickupCity = $row['pickup_city'] ?? '';

      // Ссылки на навигатор (если есть координаты)
      $yurl = $gurl = '';
      if ($lat && $lng) {
          $yurl = 'https://yandex.ru/maps/?from=api-maps'
                . '&ll=' . rawurlencode($lng) . '%2C' . rawurlencode($lat)
                . '&mode=routes&rtext=%7E' . rawurlencode($lat) . '%2C' . rawurlencode($lng)
                . '&rtt=auto&z=14';
          $gurl = 'https://www.google.com/maps/dir/?api=1'
                . '&destination=' . rawurlencode($lat) . ',' . rawurlencode($lng)
                . '&travelmode=driving';
      }
    ?>
    <article id="pickup_<?= $taskId ?>" class="<?= $cardClass ?>" data-order-id="<?= (int)$row['order_id'] ?>" data-goods-list="<?= htmlspecialchars($row['goods_list'] ?? '', ENT_QUOTES) ?>" data-requested-at="<?= htmlspecialchars($requestedAt) ?>" data-accept-time="<?= htmlspecialchars($acceptTime) ?>" data-contact-name="<?= htmlspecialchars($contactName, ENT_QUOTES) ?>" data-contact-phone="<?= htmlspecialchars($contactPhone, ENT_QUOTES) ?>" data-address="<?= htmlspecialchars($address, ENT_QUOTES) ?>" data-schedule-accept-date="<?= htmlspecialchars($scheduleAcceptDate) ?>" data-pickup-city="<?= htmlspecialchars($pickupCity) ?>">
      <h2><?= htmlspecialchars($title) ?></h2>

      <div class="schedule-badge"><span>Дата выезда:</span> <?= htmlspecialchars($scheduleAcceptDate ?: '—') ?></div>
      <div class="info"><strong>Город забора:</strong> <?= htmlspecialchars($pickupCity !== '' ? $pickupCity : '—') ?></div>

      <div class="info"><strong>Контактное лицо:</strong> <?= htmlspecialchars($contactName ?: '—') ?></div>
      <div class="info"><strong>Телефон:</strong> <?= htmlspecialchars($contactPhone ?: '—') ?></div>
      <div class="info"><strong>Адрес:</strong> <?= htmlspecialchars($address ?: '—') ?></div>
      <div class="info"><strong>Запрос:</strong> <?= htmlspecialchars($requestedAt ?: '—') ?></div>
      <div class="info"><strong>Приёмка:</strong> <?= htmlspecialchars($acceptTime ?: '—') ?></div>

      <?php if ($isOwn && $isInTransit): ?>
        <div class="info pickup-status"><strong>Статус:</strong> В пути — ожидает сдачи на складе</div>
        <?php if (!empty($acceptedAt)): ?>
          <div class="info"><strong>Принято:</strong> <?= htmlspecialchars($acceptedAt) ?></div>
        <?php endif; ?>
      <?php elseif ($isOwn && !empty($acceptedAt)): ?>
        <div class="info"><strong>Принято:</strong> <?= htmlspecialchars($acceptedAt) ?></div>
      <?php elseif ($isAccepted && !$isOwn): ?>
        <div class="info pickup-status"><strong>Статус:</strong> Занято</div>
      <?php elseif ($isInTransit && !$isOwn): ?>
        <div class="info pickup-status"><strong>Статус:</strong> В пути (другой водитель)</div>
      <?php else: ?>
        <div class="info pickup-status"><strong>Статус:</strong> Свободно</div>
      <?php endif; ?>

      <div class="actions">
        <?php if ($yurl): ?>
          <a class="btn yandex" href="<?= $yurl ?>" target="_blank">Яндекс Маршрут</a>
        <?php endif; ?>
        <?php if ($gurl): ?>
          <a class="btn google" href="<?= $gurl ?>" target="_blank">Google Маршрут</a>
        <?php endif; ?>

        <?php if ($status === 'new'): ?>
          <!-- Принять задание -->
          <?php $acceptQuery = http_build_query(['pickup_id' => $taskId, 'filter' => $filter, 'city' => $activeCity]); ?>
          <a class="btn confirm" href="accept_task.php?<?= htmlspecialchars($acceptQuery) ?>">Принять</a>

        <?php elseif ($isOwn && $isInTransit): ?>
          <div class="hint">Груз уже в пути и ожидает сдачи на складе.</div>
        <?php elseif ($isOwn): ?>
          <!-- Отказаться (вернуть в пул) -->
          <?php $rejectQuery = http_build_query(['pickup_id' => $taskId, 'filter' => $filter, 'city' => $activeCity]); ?>
          <a class="btn" style="background:#9ca3af" href="reject_task.php?<?= htmlspecialchars($rejectQuery) ?>">Отказаться</a>
          <!-- Сканировать QR для подтверждения -->
          <a class="btn confirm scan" data-pickup-id="<?= $taskId ?>" href="javascript:void(0)">Сканировать</a>

        <?php else: ?>
          <!-- Занято другим или завершено — без кнопок -->
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
<?php else: ?>
  <div class="no-tasks">Новых заявок на забор нет.</div>
<?php endif; ?>
  </div>
  <div class="load-more-wrapper" style="text-align:center; margin: 12px 0 24px;">
    <button id="load-more-btn" class="tab" style="padding:10px 18px; font-size:15px;">Загрузить ещё</button>
  </div>

<!-- Подключение скриптов - ОПТИМИЗИРОВАНО -->
<!-- Загружаем только необходимые библиотеки асинхронно -->
<link rel="preconnect" href="https://unpkg.com">
<link rel="preconnect" href="https://cdn.jsdelivr.net">
<link rel="preconnect" href="https://cdnjs.cloudflare.com">
<script src="/deliver/deliver.js?v=<?php echo time(); ?>"></script>
<script src="/deliver/scan.js" defer></script>
<script>
// Измеряем время загрузки страницы
const pageLoadStart = performance.now();
let domReady;

// Отладочная информация о производительности
console.log('⚡ SQL Performance:', <?= json_encode($debugInfo, JSON_UNESCAPED_UNICODE) ?>);

document.addEventListener('DOMContentLoaded', () => {
    domReady = performance.now() - pageLoadStart;
    console.log('⚡ DOM Ready:', domReady.toFixed(2) + 'ms');

    initDeliverPage(
        <?= json_encode($filter, JSON_UNESCAPED_UNICODE) ?>,
        <?= json_encode($activeCity, JSON_UNESCAPED_UNICODE) ?>,
        <?= (int)$delivererId ?>
    );
});

window.addEventListener('load', () => {
    const fullLoad = performance.now() - pageLoadStart;
    console.log('⚡ Full Page Load:', fullLoad.toFixed(2) + 'ms');
    const domReadyValue = typeof domReady === 'number' ? domReady : performance.now() - pageLoadStart;
    console.log('⚡ Performance Summary:', {
        sql: '<?= $debugInfo['total_php_time'] ?>',
        dom_ready: domReadyValue.toFixed(2) + 'ms',
        full_load: fullLoad.toFixed(2) + 'ms'
    });
});
</script>

</main>

</body>
</html>
