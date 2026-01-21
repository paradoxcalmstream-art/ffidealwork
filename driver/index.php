<?php
require_once __DIR__ . '/../session_init.php';
session_start();

if (($_SESSION['role'] ?? '') !== 'driver') {
    header('Location: /index.php');
    exit();
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Кабинет водителя</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha512-1ycn6IcaQQ40/MKBW2W4Rhis/DbILU74C1vFb8Hc7uwjHtcjCFpJo36V7M1XKcs5vBTd2JxZr74x0U8Q+7i2IQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        :root {
            color-scheme: light dark;
            --bg-color: #f5f7fb;
            --card-bg: #ffffff;
            --border-color: rgba(15, 23, 42, 0.08);
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --danger: #dc2626;
            --success: #16a34a;
            --text-main: #0f172a;
            --text-muted: #475569;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            font-family: "Inter", "Segoe UI", system-ui, -apple-system, sans-serif;
            background: var(--bg-color);
            color: var(--text-main);
            min-height: 100vh;
        }
        .driver-header {
            background: linear-gradient(135deg, #1d4ed8, #2563eb);
            color: #fff;
            padding: 18px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            box-shadow: 0 12px 30px rgba(37, 99, 235, 0.25);
        }
        .driver-header h1 {
            margin: 0;
            font-size: 22px;
            font-weight: 600;
        }
        .driver-header a {
            color: #fff;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.18);
            transition: background 0.2s ease;
        }
        .driver-header a:hover {
            background: rgba(255, 255, 255, 0.32);
        }
        .driver-layout {
            max-width: 1200px;
            margin: 24px auto 40px;
            padding: 0 16px 32px;
            display: grid;
            gap: 24px;
        }
        .card {
            background: var(--card-bg);
            border-radius: 18px;
            padding: 24px;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.07);
            border: 1px solid var(--border-color);
        }
        .card h2 {
            margin: 0 0 16px;
            font-size: 20px;
            font-weight: 600;
        }
        .card p.description {
            margin: 0 0 18px;
            color: var(--text-muted);
            font-size: 14px;
        }
        form.profile-form {
            display: grid;
            gap: 18px;
        }
        .form-row {
            display: grid;
            gap: 6px;
        }
        label {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-muted);
        }
        input[type="text"],
        input[type="tel"],
        input[type="search"],
        select {
            width: 100%;
            border-radius: 12px;
            border: 1px solid rgba(15, 23, 42, 0.12);
            padding: 12px 14px;
            font-size: 15px;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
            background: rgba(255, 255, 255, 0.92);
            color: var(--text-main);
        }
        input[type="search"] {
            -webkit-appearance: none;
        }
        input[type="search"]::-webkit-search-cancel-button {
            display: none;
        }
        select option {
            color: var(--text-main);
        }
        input:focus,
        select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18);
        }
        button.primary {
            background: var(--primary);
            border: none;
            color: #fff;
            font-weight: 600;
            padding: 12px 18px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 15px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
        }
        button.primary:hover {
            background: var(--primary-dark);
            box-shadow: 0 12px 20px rgba(37, 99, 235, 0.24);
        }
        button.primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            box-shadow: none;
        }
        .feedback {
            font-size: 14px;
            margin-top: 6px;
        }
        .feedback.success {
            color: var(--success);
        }
        .feedback.error {
            color: var(--danger);
        }
        .grid-two {
            display: grid;
            gap: 24px;
        }
        @media (min-width: 960px) {
            .grid-two {
                grid-template-columns: 1.1fr 1fr;
            }
        }
        .pill-list {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        .pill-list li {
            margin: 0;
        }
        .pill-button {
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 999px;
            padding: 8px 16px;
            background: rgba(15, 23, 42, 0.03);
            cursor: pointer;
            transition: all 0.15s ease;
            font-size: 14px;
            color: var(--text-muted);
        }
        .pill-button.active {
            background: var(--primary);
            color: #fff;
            border-color: var(--primary);
        }
        .pill-button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .routes-list {
            display: grid;
            gap: 12px;
        }
        .route-item {
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 14px;
            padding: 14px 16px;
            display: grid;
            gap: 10px;
            background: rgba(255, 255, 255, 0.9);
        }
        .route-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .route-warehouses {
            font-weight: 600;
        }
        .status-tag {
            font-size: 12px;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(37, 99, 235, 0.1);
            color: var(--primary);
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }
        .route-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            color: var(--text-muted);
            font-size: 13px;
        }
        .route-checkbox {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .route-checkbox input[type="checkbox"] {
            width: 20px;
            height: 20px;
        }
        .route-locked {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--danger);
            font-weight: 600;
            font-size: 13px;
        }
        .assigned-list {
            display: grid;
            gap: 12px;
        }
        .assigned-card {
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 14px;
            padding: 14px 16px;
            display: grid;
            gap: 8px;
            background: rgba(37, 99, 235, 0.04);
        }
        .assigned-card-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 6px;
        }
        .assigned-card-header strong {
            flex: 1 1 auto;
        }
        .assigned-pallets-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(37, 99, 235, 0.16);
            color: var(--primary-dark);
            font-size: 12px;
            font-weight: 600;
            line-height: 1.4;
            white-space: nowrap;
        }
        .assigned-card strong {
            font-size: 15px;
        }
        .assigned-pallets-block {
            border: 1px solid rgba(37, 99, 235, 0.18);
            border-radius: 12px;
            padding: 12px 14px;
            display: grid;
            gap: 8px;
            background: rgba(255, 255, 255, 0.7);
        }
        .assigned-pallets-block[hidden] {
            display: none !important;
        }
        .assigned-pallets-lines {
            display: grid;
            gap: 4px;
            font-size: 13px;
            color: var(--text-main);
        }
        .assigned-pallets-line {
            display: block;
        }
        .assigned-pallets-lines.assigned-pallets-lines-compact {
            font-size: 12px;
            color: var(--text-muted);
        }
        .assigned-pallets-total {
            font-weight: 600;
            color: var(--primary-dark);
        }
        .assigned-city-volume {
            display: grid;
            gap: 6px;
        }
        .assigned-city-volume-title {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-muted);
        }
        .assigned-city-volume-list {
            display: grid;
            gap: 4px;
        }
        .assigned-city-volume-line {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 12px;
            font-size: 13px;
            color: var(--text-muted);
        }
        .assigned-city-volume-name {
            color: var(--text-main);
            font-weight: 500;
        }
        .assigned-city-volume-value {
            color: var(--primary-dark);
            font-weight: 600;
            font-variant-numeric: tabular-nums;
        }
        .assigned-custom-groups {
            display: grid;
            gap: 6px;
        }
        .assigned-custom-groups-title {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-muted);
        }
        .assigned-custom-groups-list {
            margin: 0;
            padding-left: 18px;
            list-style: disc;
            display: grid;
            gap: 4px;
            color: var(--text-muted);
            font-size: 12px;
        }
        .assigned-custom-groups-list-compact {
            padding-left: 16px;
            font-size: 11.5px;
        }
        .assigned-custom-groups-item {
            line-height: 1.35;
        }
        .assigned-actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .assigned-status-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .status-action {
            border: 1px solid rgba(15, 23, 42, 0.12);
            background: rgba(15, 23, 42, 0.04);
            color: var(--text-main);
            font-weight: 600;
            padding: 8px 14px;
            border-radius: 10px;
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
        }
        .status-action.status-action-active,
        .status-action[aria-pressed="true"] {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
            box-shadow: 0 8px 18px rgba(37, 99, 235, 0.2);
            font-weight: 700;
        }
        .status-action:hover {
            background: rgba(37, 99, 235, 0.12);
            border-color: rgba(37, 99, 235, 0.32);
            color: var(--primary-dark);
        }
        .status-action:disabled {
            cursor: not-allowed;
            opacity: 0.6;
            background: rgba(15, 23, 42, 0.06);
            color: var(--text-muted);
            border-color: rgba(15, 23, 42, 0.12);
        }
        .release-action {
            background: rgba(220, 38, 38, 0.12);
            border-color: rgba(220, 38, 38, 0.36);
            color: var(--danger);
        }
        .release-action:hover {
            background: rgba(220, 38, 38, 0.22);
            border-color: rgba(220, 38, 38, 0.48);
            color: var(--danger);
        }
        .release-action:disabled {
            background: rgba(220, 38, 38, 0.12);
            border-color: rgba(220, 38, 38, 0.24);
            color: rgba(220, 38, 38, 0.65);
        }
        .empty-state {
            border: 1px dashed rgba(15, 23, 42, 0.18);
            border-radius: 14px;
            padding: 24px;
            text-align: center;
            color: var(--text-muted);
            font-size: 14px;
            background: rgba(15, 23, 42, 0.04);
        }
        .actions-bar {
            display: flex;
            justify-content: flex-end;
            margin-top: 18px;
        }
        .alert {
            margin-top: 12px;
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 14px;
        }
        .alert.error {
            background: rgba(220, 38, 38, 0.1);
            color: var(--danger);
        }
        .alert.info {
            background: rgba(37, 99, 235, 0.12);
            color: var(--primary-dark);
        }
        .alert.success {
            background: rgba(22, 163, 74, 0.12);
            color: var(--success);
        }
        .assigned-chat-button {
            margin-top: 6px;
            background: rgba(37, 99, 235, 0.12);
            border: none;
            color: var(--primary-dark);
            padding: 8px 12px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            transition: background 0.2s ease, color 0.2s ease;
        }
        .assigned-chat-button:hover {
            background: rgba(37, 99, 235, 0.18);
            color: var(--primary);
        }
        .assigned-chat-button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .driver-chat-section {
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--border-color);
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .driver-chat-header {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .driver-chat-header h3 {
            margin: 0;
            font-size: 18px;
            font-weight: 600;
        }
        .driver-chat-meta {
            font-size: 13px;
            color: var(--text-muted);
        }
        .driver-chat-controls {
            display: none;
            gap: 12px;
            align-items: center;
        }
        .driver-chat-controls label {
            margin: 0;
            font-size: 13px;
            color: var(--text-muted);
        }
        .driver-chat-controls select {
            max-width: 260px;
        }
        .driver-chat-history {
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 14px;
            padding: 16px;
            min-height: 160px;
            max-height: 280px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 12px;
            background: rgba(15, 23, 42, 0.03);
        }
        .driver-chat-history.empty {
            justify-content: center;
        }
        .driver-chat-placeholder {
            color: var(--text-muted);
            font-size: 14px;
            text-align: center;
            padding: 20px;
            border: 1px dashed rgba(15, 23, 42, 0.12);
            border-radius: 12px;
            background: rgba(15, 23, 42, 0.04);
        }
        .driver-chat-message {
            max-width: 85%;
            border-radius: 14px;
            padding: 10px 14px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            font-size: 14px;
            line-height: 1.4;
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.05);
        }
        .driver-chat-message.driver {
            align-self: flex-start;
            background: rgba(37, 99, 235, 0.16);
        }
        .driver-chat-message.admin {
            align-self: flex-end;
            background: rgba(22, 163, 74, 0.16);
        }
        .driver-chat-message time {
            font-size: 12px;
            color: var(--text-muted);
            align-self: flex-end;
        }
        .driver-chat-message p {
            margin: 0;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .driver-chat-error {
            color: var(--danger);
            font-size: 13px;
            min-height: 18px;
        }
        .driver-chat-form {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .driver-chat-form textarea {
            resize: vertical;
            min-height: 80px;
            border-radius: 12px;
            border: 1px solid rgba(15, 23, 42, 0.12);
            padding: 12px 14px;
            font-size: 14px;
            background: rgba(255, 255, 255, 0.92);
            color: var(--text-main);
        }
        .driver-chat-actions {
            display: flex;
            justify-content: flex-end;
        }
        .driver-chat-history.loading::after {
            content: 'Загрузка переписки…';
            color: var(--text-muted);
            text-align: center;
            width: 100%;
        }
    </style>
</head>
<body>
<header class="driver-header">
    <h1>Кабинет водителя</h1>
    <a href="/logout.php"><i class="fa-solid fa-right-from-bracket"></i> Выйти</a>
</header>
<main class="driver-layout">
    <div class="grid-two">
        <section class="card">
            <h2>Профиль водителя</h2>
            <p class="description">Заполните данные, чтобы бронировать и сопровождать рейсы.</p>
            <form class="profile-form" id="driverProfileForm">
                <div class="form-row">
                    <label for="fioInput">ФИО</label>
                    <input type="text" id="fioInput" name="fio" placeholder="Введите полное имя" required>
                </div>
                <div class="form-row">
                    <label for="phoneInput">Телефон</label>
                    <input type="tel" id="phoneInput" name="phone" placeholder="Например, +7 999 000-00-00" required>
                </div>
                <div class="form-row">
                    <label for="carBrandInput">Марка автомобиля</label>
                    <input type="text" id="carBrandInput" name="car_brand" placeholder="Например, ГАЗель" required>
                </div>
                <div class="form-row">
                    <label for="carNumberInput">Номер автомобиля</label>
                    <input type="text" id="carNumberInput" name="car_number" placeholder="Например, А123БВ05" required>
                </div>
                <div class="actions-bar">
                    <button type="submit" class="primary"><i class="fa-solid fa-floppy-disk"></i> Сохранить</button>
                </div>
                <div id="profileFeedback" class="feedback" role="status"></div>
            </form>
        </section>
        <section class="card">
            <h2>Мои рейсы</h2>
            <p class="description">Отображаются все отправления, закреплённые за вами. Можно снять рейс при необходимости.</p>
            <div id="assignedRoutes" class="assigned-list"></div>
            <div id="assignedFeedback" class="feedback" role="status"></div>
            <div id="assignedEmpty" class="empty-state" style="display:none;">Пока нет закреплённых рейсов.</div>
            <div class="driver-chat-section" id="driverChatSection">
                <div class="driver-chat-header">
                    <h3>Переписка с администратором</h3>
                    <div class="driver-chat-meta" id="driverChatMeta">Выберите рейс, чтобы начать переписку.</div>
                </div>
                <div class="driver-chat-controls" id="driverChatControls">
                    <label for="driverChatSchedule">Рейс</label>
                    <select id="driverChatSchedule">
                        <option value="">Выберите рейс</option>
                    </select>
                </div>
                <div class="driver-chat-history empty" id="driverChatHistory">
                    <div class="driver-chat-placeholder" id="driverChatPlaceholder">Выберите рейс, чтобы просмотреть переписку.</div>
                </div>
                <div class="driver-chat-error" id="driverChatError" role="status"></div>
                <form id="driverChatForm" class="driver-chat-form">
                    <textarea id="driverChatMessage" placeholder="Введите сообщение администратору" required disabled></textarea>
                    <div class="driver-chat-actions">
                        <button type="submit" class="primary" disabled>Отправить</button>
                    </div>
                </form>
            </div>
        </section>
    </div>

    <section class="card">
        <h2>Выбор рейсов</h2>
        <p class="description">Выберите город, дату и отметьте отправления, которые хотите закрепить за собой.</p>
        <div class="form-row">
            <label for="marketplaceSelect">Маркетплейс</label>
            <select id="marketplaceSelect">
                <option value="">Все маркетплейсы</option>
            </select>
        </div>
        <div class="form-row">
            <label for="citySelect">Город отправления</label>
            <select id="citySelect">
                <option value="">Выберите город</option>
            </select>
        </div>
        <div class="form-row">
            <label>Дата отправления</label>
            <ul id="datesList" class="pill-list"></ul>
        </div>
        <div class="form-row">
            <label for="routeSearch">Поиск по рейсам</label>
            <input type="search" id="routeSearch" placeholder="Введите склад, маршрут или статус рейса">
        </div>
        <div id="routesContainer">
            <div class="empty-state">Сначала выберите город и дату.</div>
        </div>
        <div class="actions-bar">
            <button id="confirmSelection" class="primary" disabled><i class="fa-solid fa-circle-check"></i> Подтвердить выбор</button>
        </div>
        <div id="selectionFeedback" class="feedback" role="status"></div>
    </section>
</main>
<script src="driver.js?v=<?php echo time(); ?>" defer></script>
</body>
</html>
