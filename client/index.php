<?php
require_once __DIR__ . '/../session_init.php';

session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: ../auth_form.php');
    exit;
}

function asset_version(string $relativePath): int
{
    $relativePath = ltrim($relativePath, '/\\');
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);

    $resolvedPath = realpath($fullPath);
    if ($resolvedPath !== false && file_exists($resolvedPath)) {
        $timestamp = filemtime($resolvedPath);
        if ($timestamp !== false) {
            return $timestamp;
        }
    }

    if (file_exists($fullPath)) {
        $timestamp = filemtime($fullPath);
        if ($timestamp !== false) {
            return $timestamp;
        }
    }

    return time();
}

$scheduleAssetsVersion = max(
    asset_version('js/schedule.js'),
    asset_version('js/filterOptions.js')
);
$requestFormScriptVersion = asset_version('../form.js');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IDEAL TranSport - Клиентская панель</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../styles/components.css?v=<?php echo asset_version('../styles/components.css'); ?>">
    <link rel="stylesheet" href="styles/main.css?v=<?php echo asset_version('styles/main.css'); ?>">
    <link rel="stylesheet" href="styles/request-modal.css?v=<?php echo asset_version('styles/request-modal.css'); ?>">
</head>
<body>
    <!-- Верхняя навигация для десктопа -->
    <nav class="desktop-nav">
        <div class="nav-container">
            <div class="nav-brand">
                <h1>FF IDEAL</h1>
                <span class="tagline">TranSport</span>
            </div>
            <div class="nav-links">
                <button class="nav-link active" data-section="schedule">
                    <i class="fas fa-calendar-alt"></i>
                    <span>Расписание</span>
                </button>
                <button class="nav-link" data-section="tariffs">
                    <i class="fas fa-money-bill-wave"></i>
                    <span>Тарифы</span>
                </button>
                <button class="nav-link" data-section="orders">
                    <i class="fas fa-box"></i>
                    <span>Мои заказы</span>
                </button>
                <button class="nav-link" data-section="profile">
                    <i class="fas fa-user-circle"></i>
                    <span>Личный кабинет</span>
                </button>
            </div>
            <div class="nav-actions">
                <button class="notification-btn" id="notificationBtn">
                    <i class="fas fa-bell"></i>
                    <span class="notification-badge" id="notificationBadge">3</span>
                </button>
                <div class="profile-menu">
                    <button class="profile-btn">
                        <div class="avatar" data-profile-initials></div>
                        <span class="profile-name" data-profile-name></span>
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="profile-dropdown">
                        <a href="#" class="dropdown-item">
                            <i class="fas fa-cog"></i>
                            Настройки
                        </a>
                        <a href="../logout.php" class="dropdown-item" data-action="logout">
                            <i class="fas fa-sign-out-alt"></i>
                            Выйти
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- Основной контент -->
    <main class="main-content" id="mainContent">
        <!-- Раздел расписания -->
        <section class="content-section active" id="scheduleSection">

            <div class="schedule-panel" id="schedulePanel">
                <div class="schedule-wrap">
                    <div class="schedule-filters">
                        <div class="schedule-filters__primary">
                            <div class="schedule-filters__selects">
                                <select id="marketplace" class="schedule-select" aria-label="Выбор маркетплейса">
                                </select>
                                <select id="warehouse" class="schedule-select schedule-select--warehouse" aria-label="Выбор склада">
                                </select>
                            </div>
                            <div class="schedule-view-switch" role="group" aria-label="Режим отображения расписания">
                                <button type="button" class="schedule-view-switch__button is-active" id="scheduleViewTimeline" aria-pressed="true" data-view="timeline">
                                    Понедельно
                                </button>
                                <button type="button" class="schedule-view-switch__button" id="scheduleViewList" aria-pressed="false" data-view="list">
                                    Списком
                                </button>
                            </div>
                        </div>
                        <div class="schedule-origin-tabs" id="originTabs" role="tablist" aria-label="Города отправления">
                            <!-- Табы городов генерируются динамически -->
                        </div>
                    </div>

                    <div class="schedule-week-nav" id="weekNav">
                        <button type="button" class="schedule-btn schedule-btn--nav" id="prev" aria-label="Предыдущая неделя">
                            <span aria-hidden="true">←</span>
                        </button>
                        <div class="schedule-range" id="range"></div>
                        <button type="button" class="schedule-btn schedule-btn--nav" id="next" aria-label="Следующая неделя">
                            <span aria-hidden="true">→</span>
                        </button>
                    </div>

                    <div class="schedule-timeline" id="grid" aria-live="polite"></div>
                </div>
            </div>
        </section>

        <!-- Раздел тарифов -->
        <section class="content-section" id="tariffsSection">
            <div class="section-header">
                <h2>Тарифы доставки</h2>
                <p>Актуальные цены на доставку по направлениям</p>
            </div>

            <div class="tariffs-container">
                <div class="tariffs-filters">
                    <div class="tariffs-filter-control">
                        <label class="tariffs-filter-label" for="tariffsMarketplaceFilter">Маркетплейс</label>
                        <select id="tariffsMarketplaceFilter" class="tariffs-filter-select" aria-label="Фильтр по маркетплейсу">
                            <option value="all">Загрузка...</option>
                        </select>
                    </div>
                </div>
                <div class="city-tabs" id="cityTabs">
                    <!-- Табы городов генерируются динамически -->
                </div>
                <div class="tariffs-table-container" id="tariffsTable">
                    <!-- Таблица тарифов генерируется динамически -->
                </div>
            </div>
        </section>

        <!-- Раздел заказов -->
        <section class="content-section" id="ordersSection">
            <div class="section-header">
                <h2>Мои заказы</h2>
                <p>Управление вашими заявками и отслеживание статусов</p>
            </div>

            <div class="orders-controls">
                <div class="orders-tabs">
                    <button class="tab-btn active" data-tab="active">Активные</button>
                    <button class="tab-btn" data-tab="archive">Архив</button>
                </div>
                <button class="create-order-btn" id="createOrderBtn">
                    <i class="fas fa-plus"></i>
                    Создать заявку
                </button>
            </div>

            <div class="orders-grid" id="ordersGrid">
                <!-- Карточки заказов генерируются динамически -->
            </div>
        </section>

        <!-- Раздел профиля -->
        <section class="content-section" id="profileSection">
            <div class="section-header">
                <h2>Личный кабинет</h2>
                <p>Управление данными профиля и настройками</p>
            </div>

            <div class="profile-container">
                <div class="profile-card">
                    <div class="profile-header">
                        <div class="profile-avatar" data-profile-card-initials></div>
                        <div class="profile-info">
                            <h3 class="profile-full-name" data-profile-full-name></h3>
                            <p>Клиент с января 2024</p>
                        </div>
                    </div>

                    <form class="profile-form" id="profileForm">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Фамилия</label>
                                <input type="text" name="lastName" value="" required>
                            </div>
                            <div class="form-group">
                                <label>Имя</label>
                                <input type="text" name="firstName" value="" required>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label>Отчество</label>
                                <input type="text" name="middleName" value="">
                            </div>
                            <div class="form-group">
                                <label>Телефон</label>
                                <input type="tel" name="phone" value="" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" value="" required>
                        </div>

                        <!-- Telegram username field (optional, for display only) -->
                        <div class="form-group">
                            <label>Telegram username</label>
                            <input type="text" name="telegramUsername" value="" placeholder="@username (необязательно)">
                            <small style="font-size: 0.8rem; color: var(--text-light); margin-top: 4px; display: block;">
                                Только для информации. Для получения уведомлений нужно привязать аккаунт через бота.
                            </small>
                        </div>

                        <div class="form-group">
                            <label>Название ИП</label>
                            <input type="text" name="companyName" value="" required>
                        </div>

                        <div class="form-group">
                            <label>Название магазина</label>
                            <input type="text" name="storeName" value="" required>
                        </div>

                        <button type="submit" class="save-btn">
                            <i class="fas fa-save"></i>
                            Сохранить изменения
                        </button>
                    </form>

                    <!-- Telegram linking block -->
                    <div class="telegram-link-section" id="telegramLinkSection" style="margin-top: 24px; padding: 20px; background: var(--bg-secondary); border: 1px solid var(--border); border-radius: var(--radius);">
                        <h3 style="font-size: 1rem; font-weight: 600; color: var(--text-primary); margin: 0 0 12px 0; display: flex; align-items: center; gap: 8px;">
                            <i class="fab fa-telegram" style="color: var(--secondary);"></i>
                            Привязка Telegram
                        </h3>
                        <p id="telegramStatus" style="margin: 0 0 16px 0; font-size: 0.9rem; color: var(--text-secondary);">
                            ⏳ Загрузка статуса...
                        </p>
                        <button type="button" id="telegramLinkBtn" class="save-btn">
                            <i class="fab fa-telegram"></i>
                            <span>Привязать Telegram</span>
                        </button>
                    </div>
                </div>

                <div class="stats-card">
                    <h3>Статистика</h3>
                    <div class="stats-grid">
                        <div class="stat-item">
                            <div class="stat-value">12</div>
                            <div class="stat-label">Всего заказов</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value">8</div>
                            <div class="stat-label">Выполнено</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value">₽24,500</div>
                            <div class="stat-label">Общая сумма</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-value">95%</div>
                            <div class="stat-label">Успешность</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

     <!-- Мобильная навигация -->
    <nav class="mobile-nav">
        <button class="mobile-nav-item active" data-section="schedule">
            <i class="fas fa-calendar-alt"></i>
            <span>Расписание</span>
        </button>
        <button class="mobile-nav-item" data-section="tariffs">
            <i class="fas fa-money-bill-wave"></i>
            <span>Тарифы</span>
        </button>
        <button class="mobile-nav-item" data-section="orders">
            <i class="fas fa-box"></i>
            <span>Заказы</span>
        </button>
        <button class="mobile-nav-item" data-section="profile">
            <i class="fas fa-user"></i>
            <span>Профиль</span>
        </button>
        <button class="mobile-nav-item" data-action="logout">
            <i class="fas fa-sign-out-alt"></i>
            <span>Выйти</span>
        </button>
    </nav>

    <div class="modal" id="orderDetailsModal">
        <div class="modal-content modal-content--wide">
            <div class="modal-header">
                <h3>Детали заказа</h3>
                <button type="button" class="modal-close" id="closeDetailsModal" aria-label="Закрыть модальное окно">
                    <span class="modal-close__icon" aria-hidden="true">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </span>
                </button>
            </div>
            <div class="modal-body" id="orderDetailsContent">
                <!-- Контент заполняется динамически -->
            </div>
        </div>
    </div>

    <div class="modal" id="scheduleDetailsModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Детали отправления</h3>
                <button type="button" class="modal-close" id="closeScheduleModal" aria-label="Закрыть модальное окно">
                    <span class="modal-close__icon" aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="scheduleDetailsContent">
                <!-- Контент заполняется динамически -->
            </div>
        </div>
    </div>

    <div class="modal" id="clientRequestModal">
        <div class="modal-content" id="clientRequestModalContent"></div>
    </div>

    <div class="modal" id="logoutConfirmModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Подтверждение выхода</h3>
                <button class="modal-close" type="button" aria-label="Закрыть модальное окно">
                    <span class="modal-close__icon" aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Вы действительно хотите завершить сеанс?</p>
                <div class="modal-actions">
                    <button type="button" class="confirm-btn" id="confirmLogoutBtn">
                        <i class="fas fa-sign-out-alt"></i>
                        Выйти
                    </button>
                    <button type="button" class="reject-btn" id="cancelLogoutBtn">Отмена</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Уведомления -->
    <div class="notifications-panel" id="notificationsPanel">
        <div class="notifications-header">
            <h3>Уведомления</h3>
            <button class="close-notifications" id="closeNotifications">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="notifications-content" id="notificationsContent">
            <!-- Уведомления генерируются динамически -->
        </div>
    </div>

    <script>
        window.assetVersion = <?php echo json_encode($scheduleAssetsVersion); ?>;
        window.requestFormScriptVersion = <?php echo json_encode($requestFormScriptVersion); ?>;
    </script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="../form.js?v=<?php echo $requestFormScriptVersion; ?>"></script>
    <script src="../requestForm.js?v=<?php echo asset_version('../requestForm.js'); ?>"></script>
    <script src="js/app.js?v=<?php echo asset_version('js/app.js'); ?>"></script>
    <script type="module" src="js/schedule/index.js?v=<?php echo asset_version('js/schedule/index.js'); ?>"></script>
    <script src="js/tariffs.js?v=<?php echo asset_version('js/tariffs.js'); ?>"></script>
    <script src="js/orders.js?v=<?php echo asset_version('js/orders.js'); ?>"></script>
    <script src="js/profile.js?v=<?php echo asset_version('js/profile.js'); ?>"></script>
</body>
</html>