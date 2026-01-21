<?php
require_once 'session_init.php';
require_once 'db_connection.php';
session_start();
if (!isset($_SESSION['role'])) {
    header('Location: auth_form.php');
    exit();
}
$role = $_SESSION['role'];

if ($role === 'client') {
    header('Location: /client/index.php');
    exit();
} elseif ($role === 'deliverer') {
    header('Location: /deliver/index.php');
    exit();
} elseif ($role === 'driver') {
    header('Location: /driver/index.php');
    exit();
} elseif ($role === 'accountant') {
    header('Location: /accountant/index.php');
    exit();
} elseif ($role === 'receiver') {
    header('Location: /receiver/index.php');
    exit();
}

$currentAccountId = $_SESSION['admin_id'] ?? $_SESSION['user_id'] ?? null;
$currentAccountContact = '';

if ($currentAccountId) {
    $contactStmt = $conn->prepare('SELECT email, phone FROM usersff WHERE id = ? LIMIT 1');
    if ($contactStmt) {
        $accountIdInt = (int)$currentAccountId;
        $contactStmt->bind_param('i', $accountIdInt);
        if ($contactStmt->execute()) {
            $res = $contactStmt->get_result();
            if ($res) {
                $row = $res->fetch_assoc();
                $email = isset($row['email']) ? trim((string)$row['email']) : '';
                $phone = isset($row['phone']) ? trim((string)$row['phone']) : '';
                $currentAccountContact = $email !== '' ? $email : $phone;
            }
            if ($res instanceof mysqli_result) {
                $res->free();
            }
        }
        $contactStmt->close();
    }
}

if ($currentAccountContact !== '') {
    $_SESSION['improvement_contact'] = $currentAccountContact;
}


?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>IDEAL TranSport</title>
    
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://api-maps.yandex.ru/2.1/?lang=ru_RU" type="text/javascript"></script>
    <?php $version = time(); ?>
    <link rel="stylesheet" href="styles/layout.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/base.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/buttons.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/components.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/tariffs_section.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/form.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/table.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/table-new.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/edit_profile_styles.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/delivery_pricing_styles.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/navbar.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/styles.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/import.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/auth_form.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/order_tile_styles.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/schedule.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/processing_styles.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/profile.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/responsive.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/camera.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/clients.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="styles/photo-preview.css?v=<?php echo $version; ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@700&display=swap" rel="stylesheet">
</head>
<body class="sidebar-layout">
<script>
Object.defineProperty(window, 'userRole', {
  value: '<?php echo $_SESSION['role'] ?? 'client'; ?>',
  writable: false,
  configurable: false
});
const currentClientId = '<?php echo $_SESSION['user_id'] ?? 0; ?>';
const currentAdminId = <?php echo json_encode($_SESSION['admin_id'] ?? $_SESSION['user_id'] ?? null, JSON_UNESCAPED_UNICODE); ?>;
const currentImprovementContact = <?php echo json_encode($currentAccountContact, JSON_UNESCAPED_UNICODE); ?>;
window.assetVersion = <?php echo json_encode($version, JSON_UNESCAPED_UNICODE); ?>;
window.HUB_SETTINGS_API_BASE = 'api';
window.HUB_SETTINGS_ASSET_BASE = 'admin/js';
window.currentAdminId = currentAdminId;
window.currentImprovementContact = currentImprovementContact;
</script>

<button class="sidebar-toggle sidebar-toggle--floating" type="button" aria-label="Переключить меню" aria-expanded="false" aria-controls="sidebar" data-toggle-sidebar>
    <span class="sidebar-toggle__icon" aria-hidden="true">
        <span class="sidebar-toggle__bar"></span>
        <span class="sidebar-toggle__bar"></span>
        <span class="sidebar-toggle__bar"></span>
    </span>
</button>

<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar__inner">
            <?php if ($role === 'admin' || $role === 'manager'): ?>
                <div class="sidebar__branch">
                    <label for="branchSelect">Филиал</label>
                    <select id="branchSelect" class="branch-select">
                        <option value="">Загрузка…</option>
                    </select>
                </div>
            <?php endif; ?>
            <div class="sidebar__brand">
                <span>IDEAL TranSport</span>
            </div>
            <nav class="sidebar__nav" aria-label="Основная навигация">
                <ul class="sidebar__menu">
                    <li>
                        <button class="sidebar__link" type="button" onclick="openDashboard()">
                            <i class="fas fa-gauge-high"></i>
                            <span>Дашборд</span>
                        </button>
                    </li>
                    <li>
                        <div class="sidebar__group" id="driversGroup">
                            <div class="sidebar__group-header">
                                <i class="fas fa-truck"></i>
                                <span>Водители</span>
                            </div>
                            <div class="sidebar__submenu">
                                <button class="sidebar__link" type="button" data-driver-tab="drivers" onclick="openDriversTab('drivers')">
                                    <span>Водители</span>
                                </button>
                                <button class="sidebar__link" type="button" data-driver-tab="departures" onclick="openDriversTab('departures')">
                                    <span>Отправления</span>
                                </button>
                                <button class="sidebar__link" type="button" data-driver-tab="routes" onclick="openDriversTab('routes')">
                                    <span>Рейсы</span>
                                </button>
                                <button class="sidebar__link" type="button" data-driver-tab="chats" onclick="openDriversTab('chats')">
                                    <span>Чаты</span>
                                </button>
                                <?php if ($role === 'admin'): ?>
                                    <button class="sidebar__link" type="button" data-driver-tab="shipments" onclick="openDriversTab('shipments')">
                                        <span>Список отправлений</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                    <li>
                        <button class="sidebar__link" type="button" onclick="loadSchedule()">
                            <i class="fas fa-calendar"></i>
                            <span>Расписание</span>
                        </button>
                    </li>
                    <li>
                        <button class="sidebar__link" type="button" onclick="loadAdminUsers()">
                            <i class="fas fa-id-card"></i>
                            <span>Пользователи / Роли</span>
                        </button>
                    </li>
                    <li>
                        <button class="sidebar__link" id="tariffsBtn" type="button">
                            <i class="fas fa-money-bill"></i>
                            <span>Тарифы</span>
                        </button>
                    </li>
                    <li>
                        <button class="sidebar__link" id="notificationsBtn" type="button" onclick="loadNotifications()">
                            <i class="fas fa-bell"></i>
                            <span>Уведомления</span>
                            <span id="notificationBadge" class="sidebar__badge hidden">0</span>
                        </button>
                    </li>
                    <li>
                        <div class="sidebar__group" id="settingsGroup">
                            <div class="sidebar__group-header">
                                <i class="fas fa-gear"></i>
                                <span>Настройки</span>
                            </div>
                            <div class="sidebar__submenu">
                                <button class="sidebar__link" type="button" onclick="loadSettings()">
                                    <span>Обзор</span>
                                </button>
                                <?php if ($role === 'admin'): ?>
                                    <button class="sidebar__link" type="button" onclick="loadHubSettings()">
                                        <span>Хабы</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                    <?php if ($role === 'admin' || $role === 'manager'): ?>
                        <li class="sidebar__divider" aria-hidden="true"></li>
                        <li>
                            <button class="sidebar__link" type="button" onclick="loadImprovements()">
                                <i class="fas fa-wrench"></i>
                                <span>Доработки</span>
                            </button>
                        </li>
                        <li>
                            <button class="sidebar__link" type="button" onclick="loadProcessing()">
                                <i class="fas fa-cogs"></i>
                                <span>Обработка</span>
                            </button>
                        </li>
                        <li>
                            <button class="sidebar__link" type="button" onclick="loadAllOrders()">
                                <i class="fas fa-list"></i>
                                <span>Все заказы</span>
                            </button>
                        </li>
                        <li>
                            <button class="sidebar__link" type="button" onclick="loadTable()">
                                <i class="fas fa-table"></i>
                                <span>Таблица</span>
                            </button>
                        </li>
                        <li>
                            <button class="sidebar__link" type="button" onclick="loadStatistics()">
                                <i class="fas fa-chart-pie"></i>
                                <span>Статистика</span>
                            </button>
                        </li>
                        <li>
                            <button class="sidebar__link" type="button" onclick="loadDebts()">
                                <i class="fas fa-money-bill-wave"></i>
                                <span>Долги</span>
                            </button>
                        </li>
                    <?php endif; ?>
                    <?php if ($role === 'admin'): ?>
                        <li>
                            <button class="sidebar__link" type="button" onclick="loadScheduleSettings()">
                                <i class="fas fa-calendar-check"></i>
                                <span>Настройки расписания</span>
                            </button>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <div class="sidebar__footer">
                <div class="profile-menu profile-menu--sidebar">
                    <button class="sidebar__link profile-button" type="button" onclick="toggleProfileMenu()">
                        <i class="fas fa-user-circle"></i>
                        <span>Личный кабинет</span>
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="profile-dropdown profile-dropdown--sidebar" id="profileDropdown">
                        <ul>
                            <li onclick="loadOrders()">
                                <i class="fas fa-list"></i>
                                <span>Мои заказы</span>
                            </li>
                            <?php if ($role === 'admin'): ?>
                                <li onclick="loadChangeHistory()">
                                    <i class="fas fa-clock-rotate-left"></i>
                                    <span>История изменений</span>
                                </li>
                                <li onclick="loadScheduleSettings()">
                                    <i class="fas fa-calendar-check"></i>
                                    <span>Настройки расписания</span>
                                </li>
                                <li onclick="loadHubSettings()">
                                    <i class="fas fa-diagram-project"></i>
                                    <span>Логистические хабы</span>
                                </li>
                            <?php endif; ?>
                            <li onclick="loadEditData()">
                                <i class="fas fa-pen"></i>
                                <span>Редактирование данных</span>
                            </li>
                            <li onclick="loadSettings()">
                                <i class="fas fa-gear"></i>
                                <span>Настройки</span>
                            </li>
                            <li>
                                <a href="logout.php">
                                    <i class="fas fa-arrow-right-from-bracket"></i>
                                    <span>Выйти</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </aside>
    <div class="workspace" id="workspace">
        <main class="main-content">
            <div class="content-region">
                <div class="dynamic-content" id="dynamicContent"></div>
            </div>
        </main>
    </div>
</div>

<!-- Мобильная нижняя навигация -->
<nav class="mobile-tab-bar">
    <?php if ($role === 'admin' || $role === 'manager'): ?>
        <!-- Дашборд -->
        <button onclick="openDashboard()" title="Дашборд" data-nav="dashboard">
            <i class="fas fa-gauge-high"></i>
        </button>
    <?php endif; ?>

    <!-- Расписание -->
    <button onclick="loadSchedule()" title="Расписание" data-nav="schedule">
        <i class="fas fa-calendar"></i>
    </button>

    <?php if ($role === 'admin' || $role === 'manager'): ?>
        <!-- Обработка -->
        <button onclick="loadProcessing()" title="Обработка" data-nav="processing">
            <i class="fas fa-cogs"></i>
        </button>
    <?php endif; ?>

    <!-- Меню -->
    <button onclick="toggleMobileProfileMenu()" title="Меню" data-nav="menu">
        <i class="fas fa-bars"></i>
    </button>
</nav>



<!-- Мобильное выдвижное меню -->
<div class="mobile-profile-menu" id="mobileProfileMenu">
    <?php if ($role === 'admin' || $role === 'manager'): ?>
        <button onclick="loadTariffs(); toggleMobileProfileMenu();">
            <i class="fas fa-money-bill"></i>
            <span>Тарифы</span>
        </button>
        <button onclick="loadAllOrders(); toggleMobileProfileMenu();">
            <i class="fas fa-list"></i>
            <span>Все заказы</span>
        </button>
        <button onclick="loadTable(); toggleMobileProfileMenu();">
            <i class="fas fa-table"></i>
            <span>Таблица</span>
        </button>
        <button onclick="loadStatistics(); toggleMobileProfileMenu();">
            <i class="fas fa-chart-pie"></i>
            <span>Статистика</span>
        </button>
    <?php endif; ?>
    <?php if ($role === 'admin'): ?>
        <button onclick="openDriversTab('drivers'); toggleMobileProfileMenu();">
            <i class="fas fa-truck"></i>
            <span>Водители</span>
        </button>
        <button onclick="loadAdminUsers(); toggleMobileProfileMenu();">
            <i class="fas fa-id-card"></i>
            <span>Пользователи / Роли</span>
        </button>
        <button onclick="loadImprovements(); toggleMobileProfileMenu();">
            <i class="fas fa-wrench"></i>
            <span>Доработки</span>
        </button>
        <button onclick="loadSettings(); toggleMobileProfileMenu();">
            <i class="fas fa-gear"></i>
            <span>Настройки</span>
        </button>
    <?php elseif ($role === 'manager'): ?>
        <button onclick="loadImprovements(); toggleMobileProfileMenu();">
            <i class="fas fa-wrench"></i>
            <span>Доработки</span>
        </button>
    <?php else: ?>
        <button onclick="loadTariffs(); toggleMobileProfileMenu();">
            <i class="fas fa-money-bill"></i>
            <span>Тарифы</span>
        </button>
    <?php endif; ?>
    <button onclick="loadOrders(); toggleMobileProfileMenu();">
        <i class="fas fa-box"></i>
        <span>Мои заказы</span>
    </button>
    <a href="logout.php">
        <i class="fas fa-arrow-right-from-bracket"></i>
        <span>Выйти</span>
    </a>
</div>

<div class="floating-improvement" id="improvementButtonContainer">
    <button type="button" class="floating-improvement__button" id="improvementBtn">
        <i class="fas fa-wrench"></i>
        <span>Доработка</span>
    </button>
</div>

<div class="modal improvement-modal" id="improvementModal" style="display:none;">
    <div class="modal-content improvement-modal__content">
        <span class="modal-close" id="improvementModalClose" aria-label="Закрыть">&times;</span>
        <h2>Запрос на доработку</h2>
        <form id="improvementForm" enctype="multipart/form-data">
            <div class="form-group">
                <label for="improvementTitle">Тема запроса<span class="required">*</span></label>
                <input type="text" id="improvementTitle" name="title" maxlength="200" required>
            </div>
            <div class="form-group">
                <label for="improvementDescription">Описание задачи<span class="required">*</span></label>
                <textarea id="improvementDescription" name="description" rows="4" required></textarea>
            </div>
            <div class="form-group">
                <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
                    <div style="display:flex;flex-direction:column;gap:6px;flex:1 1 260px;">
                        <label for="improvementSelectorDisplay" style="margin:0;">Выбранный элемент</label>
                        <input type="text" id="improvementSelectorDisplay" placeholder="Элемент не выбран" readonly>
                        <div id="improvementSelectorPreview" style="font-size:12px;color:#64748b;">Предпросмотр: нет данных</div>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <button type="button" class="confirm-btn" id="improvementSelectElement">Указать элемент</button>
                        <button type="button" class="reject-btn" id="improvementResetElement">Сбросить</button>
                    </div>
                </div>
            </div>
            <input type="hidden" id="improvementContact" name="contact" value="">
            <div class="form-group">
                <label for="improvementScreenshot">Скриншот (необязательно)</label>
                <input type="file" id="improvementScreenshot" name="screenshot" accept="image/*">
                <div id="improvementScreenshotPreview" style="font-size:12px;color:#64748b;">Файл не выбран</div>
            </div>
            <div class="form-group">
                <label for="improvementComment">Комментарий / детали (необязательно)</label>
                <textarea id="improvementComment" name="comment" rows="3" placeholder="Дополнительные детали"></textarea>
            </div>
            <input type="hidden" id="improvementUrl" name="current_url" value="">
            <input type="hidden" id="improvementSection" name="active_section" value="">
            <input type="hidden" id="improvementAdminId" name="admin_id" value="">
            <input type="hidden" id="improvementElementSelector" name="element_selector" value="">
            <input type="hidden" id="improvementElementLabel" name="element_label" value="">
            <div class="modal-actions">
                <button type="submit" class="confirm-btn">Отправить</button>
                <button type="button" class="reject-btn" id="improvementCancel">Отмена</button>
            </div>
            <p class="form-status" id="improvementStatus" role="status" aria-live="polite"></p>
        </form>
    </div>
</div>

<div class="modal" id="requestModal">
    <div class="modal-content">
        <div id="requestModalContent"></div>
    </div>
</div>


<!-- Модальное окно тарифов -->
<div id="tariffsModal" class="tariffs-modal">
  <div class="tariffs-modal-dialog">
   
    <!-- Список городов (кнопки) -->
    <div class="city-list"><!-- Кнопки городов вставляются скриптом --></div>
    <!-- Контейнер для таблицы тарифов -->
    <div id="tariffTableContainer"></div>
  </div>
</div>
 
<!-- ✅ Модальное окно: импорт расписания (CSV) -->
<div class="modal" id="importScheduleModal" style="display:none;">
  <div class="modal-content">
    <span class="modal-close" onclick="closeModal('importScheduleModal')">&times;</span>
    <h2>Импорт расписаний (.csv)</h2>
    <form id="importScheduleForm" enctype="multipart/form-data">
      <input type="file" name="excel_file" accept=".csv" required>
      <br><br>
      <button type="submit">Загрузить</button>
      <p id="importResult" style="color:green;"></p>
    </form>
  </div>
</div>

<div id="photoModal" class="modal">
  <span id="photoModalClose" class="close-button">&times;</span>
  <img id="photoModalImg" class="modal-image" src="" alt="Фото">
</div>

<div class="modal" id="importResultModal" style="display:none;">
  <div class="modal-content">
    <span class="modal-close" onclick="document.getElementById('importResultModal').style.display='none';">&times;</span>
    <div id="importResultModalContent" style="padding: 20px;"></div>
  </div>
</div>
<!-- ✅ Скрипты -->
<script src="lk.js?v=<?php echo $version; ?>"></script>
<script src="auto_ip_fill.js?v=<?php echo $version; ?>"></script>
<script src="auto_company_from_fio.js?v=<?php echo $version; ?>"></script>
<script src="processing.js?v=<?php echo $version; ?>"></script>
<script src="main.js?v=<?php echo $version; ?>"></script>
<script src="js/debts.js?v=<?php echo $version; ?>"></script>
<script src="table.js?v=<?php echo $version; ?>"></script>
<script src="table-new.js?v=<?php echo $version; ?>"></script>
<script src="form.js?v=<?php echo $version; ?>"></script>
<script src="clients.js?v=<?php echo $version; ?>"></script>
<script src="shipments_report_view.js?v=<?php echo $version; ?>"></script>
<script src="drivers.js?v=<?php echo $version; ?>"></script>
<script src="accountant/js/accountant-data.js?v=<?php echo $version; ?>"></script>
<script src="admin/js/system-health-widgets.js?v=<?php echo $version; ?>" id="systemHealthWidgetsScript"></script>
<script src="admin/js/dashboard.js?v=<?php echo $version; ?>"></script>
<script src="admin/js/improvements.js?v=<?php echo $version; ?>"></script>
<script src="admin/js/settings_hubs.js?v=<?php echo $version; ?>"></script>
<script src="tariffs/tariffs.js?v=<?php echo $version; ?>"></script>
<script src="autofill_user_fields.js?v=<?php echo $version; ?>"></script>
<script src="requestForm.js?v=<?php echo $version; ?>"></script>
<script type="module" src="schedule/index.js?v=<?php echo $version; ?>"></script>
<script src="photoPreview.js?v=<?php echo $version; ?>"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/vfs_fonts.js"></script>
<script src="import.js?v=<?php echo $version; ?>"></script>
<script>
function openDashboard() {
    if (typeof setActiveSection === 'function') {
        setActiveSection('dashboard');
    }
    if (userRole === 'admin' || userRole === 'manager') {
        if (typeof loadAdminDashboard === 'function') {
            loadAdminDashboard();
        }
        return;
    }
    if (typeof loadSchedule === 'function') {
        loadSchedule();
    }
}

function openDriversTab(tab, preserveSearch = false) {
    if (tab === 'shipments' && userRole !== 'admin') {
        tab = 'drivers';
    }
    if (typeof setActiveSection === 'function') {
        setActiveSection('drivers', tab);
    }
    if (typeof driverActiveTab !== 'undefined') {
        driverActiveTab = tab;
    } else {
        window.driverActiveTab = tab;
    }
    if (typeof loadDrivers === 'function') {
        loadDrivers(preserveSearch);
    }
}

function openDriversGroup(preserveSearch = false) {
    const driversGroup = document.getElementById('driversGroup');
    if (driversGroup) {
        const driversButton = driversGroup.querySelector('[data-driver-tab="drivers"]');
        if (driversButton && typeof driversButton.focus === 'function') {
            driversButton.focus();
        }
    }
    openDriversTab('drivers', preserveSearch);
}

function openDriverChats() {
    if (typeof loadNotifications === 'function') {
        loadNotifications();
    }
}

function toggleProfileMenu() {
    const dropdown = document.getElementById('profileDropdown');
    const isVisible = dropdown.style.display === 'block';
    dropdown.style.display = isVisible ? 'none' : 'block';
    document.removeEventListener('click', handleClickOutsideProfile);
    if (!isVisible) {
        setTimeout(() => {
            document.addEventListener('click', handleClickOutsideProfile);
        }, 0);
    }
}
function handleClickOutsideProfile(e) {
    const dropdown = document.getElementById('profileDropdown');
    const button = document.querySelector('.profile-button');
    if (!dropdown || !button) return;
    const clickedInside = e.target.closest('.profile-dropdown') || e.target.closest('.profile-button');
    if (!clickedInside) {
        dropdown.style.display = 'none';
        document.removeEventListener('click', handleClickOutsideProfile);
    }
}
function toggleMobileProfileMenu() {
    const menu = document.getElementById("mobileProfileMenu");
    if (!menu || window.innerWidth > 768) return;
    menu.classList.toggle("visible");
}
document.addEventListener('click', function (e) {
    const menu = document.getElementById("mobileProfileMenu");
    if (!menu) return;
    const isInside = e.target.closest('.mobile-profile-menu');
    const isFromButton = e.target.closest('.mobile-tab-bar');
    if (!isInside && !isFromButton) {
        menu.classList.remove("visible");
    }
});
window.addEventListener('resize', () => {
    const menu = document.getElementById("mobileProfileMenu");
    if (window.innerWidth > 768 && menu) {
        menu.classList.remove("visible");
    }
});
function updateNotificationBadge(count) {
    const badge = document.getElementById("notificationBadge");
    if (!badge) return;
    if (count > 0) {
        badge.textContent = count;
        badge.classList.remove("hidden");
    } else {
        badge.classList.add("hidden");
    }
}
function fetchLiveNotifications() {
    fetch('fetch_notifications.php')
        .then(r => r.json())
        .then(data => {
            if (!Array.isArray(data)) return;
            updateNotificationBadge(data.length);
        });
}
document.addEventListener('DOMContentLoaded', () => {
    const bell = document.getElementById('notificationsBtn');
    if (bell) {
        bell.addEventListener('click', loadNotifications);
    }

    const sidebarToggle = document.querySelector('[data-toggle-sidebar]');
    const sidebar = document.getElementById('sidebar');
    const workspace = document.getElementById('workspace');
    const appShell = document.querySelector('.app-shell');
    const closeSidebar = () => {
        document.body.classList.remove('sidebar-open');
        if (sidebarToggle) {
            sidebarToggle.classList.remove('sidebar-toggle--active');
            sidebarToggle.setAttribute('aria-expanded', 'false');
        }
    };

    if (sidebarToggle) {
        const isInitiallyOpen = document.body.classList.contains('sidebar-open');
        sidebarToggle.setAttribute('aria-expanded', isInitiallyOpen ? 'true' : 'false');

        sidebarToggle.addEventListener('click', (event) => {
            event.stopPropagation();
            const isOpen = document.body.classList.toggle('sidebar-open');
            sidebarToggle.classList.toggle('sidebar-toggle--active', isOpen);
            sidebarToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    const sidebarCloseTarget = appShell || document;
    if (sidebarCloseTarget) {
        sidebarCloseTarget.addEventListener('click', (event) => {
            if (!document.body.classList.contains('sidebar-open')) {
                return;
            }

            if (event.target.closest('.sidebar')) {
                return;
            }

            if (event.target.closest('[data-toggle-sidebar], .sidebar-toggle')) {
                return;
            }

            closeSidebar();
        });
    }

    if (sidebar) {
        sidebar.addEventListener('click', (event) => {
            if (event.target.closest('.sidebar__link')) {
                closeSidebar();
            }
        });
    }
});
setInterval(fetchLiveNotifications, 30000);
window.onload = function () {
    switch (userRole) {
        case 'admin': loadAdminUsers(); break;
        case 'manager': loadAdminDashboard(); break;
        default: loadSchedule(); break;
    }
};




document.addEventListener('DOMContentLoaded', function() {
    const btn = document.getElementById('tariffsBtn');
    if (btn && typeof loadTariffs === 'function') {
        btn.addEventListener('click', loadTariffs);
    } else if (!btn) {
        console.error('Кнопка #tariffsBtn не найдена');
    } else {
        console.error('Функция loadTariffs не определена');
    }
});



// Модальное окно с результатами импорта
function showImportResultModal(result) {
    let html = `<p>Всего строк: <strong>${result.rows}</strong></p>`;
    html += `<p>Добавлено: <strong>${result.inserted}</strong></p>`;
    html += `<p>Ошибок: <strong>${result.failed}</strong></p>`;
    if (result.failed > 0) {
        html += `<p>Детали ошибок:</p><ul style="padding-left:16px;">`;
        for (const entry of result.details) {
            if (!entry.success) {
                for (const err of entry.errors) {
                    // Формируем описание ошибки в формате [код, поле, сообщение, причина]
                    let errorText = `[${err.code}`;
                    if (err.field)   errorText += `, ${err.field}`;
                    if (err.message) errorText += `, ${err.message}`;
                    if (err.cause)   errorText += `, ${err.cause}`;
                    errorText += ']';
                    html += `<li>Строка ${entry.row}: ${errorText}</li>`;
                }
            }
        }
        html += `</ul>`;
    }
    document.getElementById("importResultModalContent").innerHTML = html;
    document.getElementById("importResultModal").style.display = "block";
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
        modal.style.display = 'none';
    }
}

</script>
<div id="modalContainer" class="modal"></div>
<!-- Модальное окно управления расписанием -->
<div id="scheduleManagementModal" class="modal" style="display:none;">
    <div class="modal-content">
        <span class="close" onclick="closeScheduleManagementModal()">&times;</span>
        <h2>Управление отправлениями</h2>

        <!-- Сюда JS подставит таблицу расписаний -->
        <div id="managementScheduleList" style="margin-top:20px;"></div>
        <div class="modal-actions" style="margin-top:20px;">
            <button id="btnMassDelete" class="action-button delete-btn" onclick="massManageSchedules('delete')">Удалить</button>
            <button id="btnMassArchive" class="action-button archive-btn" onclick="massManageSchedules('archive')">Отправить в архив</button>
        </div>
        <div id="massManageMessages" style="margin-top:10px;"></div>
    </div>
</div>
<!-- Модальное окно «Список отправлений» -->
<div class="modal" id="shipmentReportModal" style="display:none;">
  <div class="modal-content" style="max-width:1100px;">
    <span class="modal-close"
          onclick="closeShipmentReportModal()">&times;</span>
    <h2>Список отправлений</h2>
    <!-- сюда JS запишет таблицу -->
    <div id="shipmentReportText" style="padding:16px;overflow:auto;max-height:80vh;"></div>
  </div>
</div>

</body>
</html>