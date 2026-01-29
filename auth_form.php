<?php
// ----------------------------------------------------------
// Landing page before authentication (PHP + HTML)
// ----------------------------------------------------------
require_once 'session_init.php';
session_start();
require_once 'db_connection.php';

$cookieSecurity = ff_get_cookie_security_options();
$sessionLifetime = 60 * 24 * 60 * 60;

// Load content from the DB (if used)
$contentAbout    = '';
$contentServices = '';
if ($stmt = $conn->prepare("SELECT section, content FROM site_content WHERE section IN ('about','services')")) {
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        if ($row['section'] === 'about')    $contentAbout    = $row['content'];
        if ($row['section'] === 'services') $contentServices = $row['content'];
    }
    $stmt->close();
}

// Remember me attempt
if (!isset($_SESSION['role']) && isset($_COOKIE['remember_token'], $_COOKIE['remember_user'])) {
    $userId = (int)$_COOKIE['remember_user'];
    $token  = $_COOKIE['remember_token'];
    $stmt = $conn->prepare("SELECT id, role, remember_token, token_expiry FROM usersff WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            if ($res && ($u = $res->fetch_assoc())) {
                $ok = !empty($u['remember_token']) && !empty($u['token_expiry'])
                      && strtotime($u['token_expiry']) > time()
                      && password_verify($token, $u['remember_token']);
                if ($ok) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $u['id'];
                    $_SESSION['role']    = $u['role'];
                    // Preserve the previous semantics
                    $sessionRenewOptions = array_merge([
                        'expires' => time() + $sessionLifetime,
                        'path' => '/',
                    ], $cookieSecurity);
                    setcookie(session_name(), session_id(), $sessionRenewOptions);
                } else {
                    $expiredOptions = array_merge([
                        'expires' => time() - 3600,
                        'path' => '/',
                    ], $cookieSecurity);
                    setcookie('remember_token', '', $expiredOptions);
                    setcookie('remember_user', '', $expiredOptions);
                }
            } else {
                // User not found or invalid token - clear cookies
                $expiredOptions = array_merge([
                    'expires' => time() - 3600,
                    'path' => '/',
                ], $cookieSecurity);
                setcookie('remember_token', '', $expiredOptions);
                setcookie('remember_user', '', $expiredOptions);
            }
        } else {
            error_log('auth_form.php: Failed to execute remember_token check: ' . $stmt->error);
            // On error, clear cookies for security
            $expiredOptions = array_merge([
                'expires' => time() - 3600,
                'path' => '/',
            ], $cookieSecurity);
            setcookie('remember_token', '', $expiredOptions);
            setcookie('remember_user', '', $expiredOptions);
        }
        $stmt->close();
    } else {
        error_log('auth_form.php: Failed to prepare remember_token check: ' . $conn->error);
        // On error, clear cookies for security
        $expiredOptions = array_merge([
            'expires' => time() - 3600,
            'path' => '/',
        ], $cookieSecurity);
        setcookie('remember_token', '', $expiredOptions);
        setcookie('remember_user', '', $expiredOptions);
    }
}

// Redirect authenticated users to the home page
if (isset($_SESSION['role'])) {
    header('Location: index.php');
    exit();
}

$initialLoginMode = (isset($_GET['mode']) && $_GET['mode'] === 'code') ? 'code' : 'password';
?>
<!doctype html>
<html lang="ru" data-theme="auto">
<head>
<meta charset="utf-8">
<title>FF IDEAL TranSport — Вход в систему</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="styles/auth_form.css?v=<?php echo time(); ?>">
</head>

<body class="auth-page">
<header class="navbar" role="banner">
    <div class="nav-left">
        <a class="logo" href="#" aria-label="На главную">FF IDEAL</a>
        <nav class="nav-links" aria-label="Основная навигация">
            <a href="#about">О компании</a>
            <a href="#location">Наши офисы</a>
            <a href="#contact">Контакты</a>
            <a href="#services">Услуги</a>
            <a href="tariffs.php">Тарифы</a>
        </nav>
    </div>
    <div class="nav-buttons">
        <button class="btn ghost" onclick="openModal('authModal','login')">Вход</button>
        <button class="btn ghost" onclick="openModal('authModal','register')">Регистрация</button>
    </div>
</header>

<main class="info-container">
    <section id="about" class="info-section" aria-labelledby="aboutTitle">
        <div class="about-content">
            <h2>Ваш надёжный партнёр в мире логистики</h2>
            
            <!-- First section -->
            <div class="about-row">
                <div class="glass">
                    <div class="about-text">
                        <h3>🚚 Мы — FF IDEAL</h3>
                        <p>
                            Наша компания занимается перевозкой товаров на маркетплейсы и предоставляет полный цикл фулфилмента. Забираем продукцию у клиента, бережно упаковываем и доставляем на площадки Wildberries, Ozon, Yandex Market и другие.
                        </p>
                    </div>
                    <div class="about-image">
                        <img src="https://images.pexels.com/photos/4481259/pexels-photo-4481259.jpeg?auto=compress&cs=tinysrgb&w=800" alt="Логистика и доставка">
                    </div>
                </div>
            </div>
            
            <!-- Second section -->
            <div class="about-row reverse">
                <div class="glass">
                    <div class="about-text">
                        <h3>📦 Фулфилмент-услуги</h3>
                        <p>
                            Мы берём на себя хранение, упаковку, маркировку и отправку товаров. Вы освобождаетесь от забот о логистике и можете сосредоточиться на развитии бизнеса.
                        </p>
                    </div>
                    <div class="about-image">
                        <img src="https://images.pexels.com/photos/4481942/pexels-photo-4481942.jpeg?auto=compress&cs=tinysrgb&w=800" alt="Упаковка товаров">
                    </div>
                </div>
            </div>
            
            <!-- Third section -->
            <div class="about-row">
                <div class="glass">
                    <div class="about-text">
                        <h3>💼 Ведение кабинетов</h3>
                        <p>
                            Управляем вашими кабинетами на маркетплейсах, следим за остатками, оформляем документы и контролируем отгрузки.
                        </p>
                        <div class="summary">
                            На сегодняшний день мы работаем с Wildberries, Ozon, Yandex Market и постоянно расширяемся. Главный офис находится в Хасавюрте, филиалы — в Махачкале, Кизляре, Кизилюрте и Астрахани.
                        </div>
                    </div>
                    <div class="about-image">
                        <img src="https://images.pexels.com/photos/7688336/pexels-photo-7688336.jpeg?auto=compress&cs=tinysrgb&w=800" alt="Управление кабинетами">
                    </div>
                </div>
            </div>
        </div>
    </section>
    
    <section id="services" class="info-section" aria-labelledby="servicesTitle">
        <div class="glass">
            <h2 id="servicesTitle">Наши услуги</h2>
            <div class="services-grid">
                <div class="service-card">
                    <div class="service-icon">🚛</div>
                    <h3>Доставка</h3>
                    <p>Быстрая и надёжная доставка товаров на склады маркетплейсов</p>
                </div>
                <div class="service-card">
                    <div class="service-icon">📦</div>
                    <h3>Упаковка</h3>
                    <p>Профессиональная упаковка с соблюдением всех требований</p>
                </div>
                <div class="service-card">
                    <div class="service-icon">📊</div>
                    <h3>Аналитика</h3>
                    <p>Детальная отчётность и аналитика по всем операциям</p>
                </div>
                <div class="service-card">
                    <div class="service-icon">🏪</div>
                    <h3>Маркетплейсы</h3>
                    <p>Работаем со всеми популярными торговыми площадками</p>
                </div>
            </div>
        </div>
    </section>

    <section id="location" class="info-section" aria-labelledby="locationTitle">
        <div class="glass">
            <h2 id="locationTitle">Наши офисы</h2>
            <div class="location-info">
                <div class="office-card">
                    <h3>🏢 Главный офис</h3>
                    <p><strong>2-я Совхозная улица, Республика Дагестан, г. Хасавюрт</strong></p>
                    <p>Центр управления и координации всех операций</p>
                </div>
            </div>
            <div class="map-embed">
                <iframe
                    src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d993.893814413909!2d46.57073221736964!3d43.256824482677075!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x404e6d565f272eb9%3A0xa41e187a9062b1b5!2z0KTRg9C70YTQuNC70LzQtdC90YIgSURFQUw!5e0!3m2!1sru!2sru!4v1756068671610!5m2!1sru!2sru"
                    width="100%" height="320" frameborder="0" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                    aria-label="Карта расположения офиса"></iframe>
            </div>
        </div>
    </section>

    <section id="contact" class="info-section" aria-labelledby="contactTitle">
        <div class="glass">
            <h2 id="contactTitle">Контакты</h2>
            <div class="contact-grid">
                <div class="contact-card">
                    <div class="contact-icon">📞</div>
                    <h3>Телефон</h3>
                    <a class="link" href="tel:+71234567890">+7 (995) 222-80-22</a>
                </div>
                <div class="contact-card">
                    <div class="contact-icon">✉️</div>
                    <h3>Email</h3>
                    <a class="link" href="mailto:info@ffideal.ru">info@ffideal.ru</a>
                </div>
                <div class="contact-card">
                    <div class="contact-icon">💬</div>
                    <h3>Telegram</h3>
                    <a class="link" href="https://t.me/ffideal_support">@ffideal_support</a>
                </div>
                <div class="contact-card">
                    <div class="contact-icon">🕒</div>
                    <h3>Режим работы</h3>
                    <p>Пн-Сб: 9:00-18:00<br>Вс: Выходной</p>
                </div>
            </div>
        </div>
    </section>
</main>

<!-- Login/registration modal -->
<div id="authModal"
     class="auth-modal <?php if (isset($_GET['error']) || isset($_GET['reg_error']) || isset($_GET['success']) || isset($_GET['code_message']) || (isset($_GET['mode']) && $_GET['mode'] === 'code')) echo 'active'; ?>"
     role="dialog" aria-modal="true" aria-labelledby="authTitle" data-modal>
    <div class="auth-content" tabindex="-1">
        <button class="close" aria-label="Закрыть" onclick="closeModal('authModal')">
            <i class="fa fa-times" aria-hidden="true"></i>
        </button>
        
        <div class="auth-header">
            <div class="auth-header-icon">
                <i class="fa fa-user-circle" aria-hidden="true"></i>
            </div>
            <h2 id="authTitle">Добро пожаловать!</h2>
            <p>Войдите в систему или создайте новый аккаунт</p>
        </div>

        <div class="tabs" role="tablist" aria-label="Переключение форм">
            <button id="loginTab"
                    class="tab-button <?php echo isset($_GET['reg_error']) ? '' : 'active'; ?>"
                    role="tab" 
                    aria-selected="<?php echo isset($_GET['reg_error']) ? 'false' : 'true'; ?>"
                    onclick="showLogin()">
                <i class="fa fa-sign-in-alt" aria-hidden="true"></i>
                <span>Вход</span>
            </button>
            <button id="registerTab"
                    class="tab-button <?php echo isset($_GET['reg_error']) ? 'active' : ''; ?>"
                    role="tab" 
                    aria-selected="<?php echo isset($_GET['reg_error']) ? 'true' : 'false'; ?>"
                    onclick="showRegister()">
                <i class="fa fa-user-plus" aria-hidden="true"></i>
                <span>Регистрация</span>
            </button>
        </div>

        <form id="loginForm" class="auth-form <?php echo isset($_GET['reg_error']) ? '' : 'active'; ?>"
              action="auth.php" method="post" onsubmit="return prepareLoginSubmit()" aria-labelledby="loginTab" novalidate>
            
            <div class="form-messages">
                <?php if (isset($_GET['error'])): ?>
                    <div class="alert-message error-message" role="alert">
                        <i class="fa fa-exclamation-circle" aria-hidden="true"></i>
                        <span><?= htmlspecialchars($_GET['error'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!isset($_GET['error']) && isset($_GET['success'])): ?>
                    <div class="alert-message success-message" role="status">
                        <i class="fa fa-check-circle" aria-hidden="true"></i>
                        <span><?= htmlspecialchars(urldecode($_GET['success']), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>
                <?php if (isset($_GET['code_message'])): ?>
                    <div class="alert-message info-message" role="status">
                        <i class="fa fa-info-circle" aria-hidden="true"></i>
                        <span><?= htmlspecialchars(urldecode($_GET['code_message']), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="login-mode-toggle" role="tablist" aria-label="Способ входа">
                <button type="button" class="mode-option<?php echo $initialLoginMode === 'code' ? '' : ' active'; ?>"
                        data-login-mode="password" aria-pressed="<?php echo $initialLoginMode === 'code' ? 'false' : 'true'; ?>">
                    <i class="fa fa-lock" aria-hidden="true"></i>
                    <span>Пароль</span>
                </button>
                <button type="button" class="mode-option<?php echo $initialLoginMode === 'code' ? ' active' : ''; ?>"
                        data-login-mode="code" aria-pressed="<?php echo $initialLoginMode === 'code' ? 'true' : 'false'; ?>">
                    <i class="fa fa-envelope" aria-hidden="true"></i>
                    <span>Код из email</span>
                </button>
            </div>

            <input type="hidden" id="login_method" name="login_method"
                   value="<?php echo htmlspecialchars($initialLoginMode, ENT_QUOTES, 'UTF-8'); ?>">

            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-user" aria-hidden="true"></i>
                    </span>
                    <input id="login_identifier" 
                           name="identifier" 
                           type="text"
                           class="form-input"
                           placeholder="Логин, email или телефон"
                           value="<?php echo isset($_GET['identifier']) ? htmlspecialchars($_GET['identifier'], ENT_QUOTES, 'UTF-8') : ''; ?>"
                           required 
                           autocomplete="username" 
                           aria-label="Логин, email или телефон">
                </label>
            </div>

            <div class="form-field-group" id="loginPasswordField" <?php if ($initialLoginMode === 'code'): ?>style="display: none;" aria-hidden="true"<?php endif; ?>>
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-lock" aria-hidden="true"></i>
                    </span>
                    <input id="login_password" 
                           name="password" 
                           type="password" 
                           class="form-input"
                           placeholder="Пароль"
                           <?php if ($initialLoginMode !== 'code'): ?> required<?php endif; ?>
                           autocomplete="current-password" 
                           aria-label="Пароль">
                    <button type="button" class="field-toggle" onclick="togglePassword('login_password', this)" aria-label="Показать пароль">
                        <i class="fa fa-eye" aria-hidden="true"></i>
                    </button>
                </label>
            </div>

            <div class="form-field-group" id="loginCodeField" <?php if ($initialLoginMode !== 'code'): ?>style="display: none;" aria-hidden="true"<?php endif; ?>>
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-key" aria-hidden="true"></i>
                    </span>
                    <input id="login_code" 
                           name="login_code" 
                           type="text" 
                           class="form-input code-input"
                           inputmode="numeric" 
                           pattern="\d{6}"
                           placeholder="Введите 6-значный код"
                           maxlength="6"
                           <?php if ($initialLoginMode === 'code'): ?> required<?php endif; ?>
                           autocomplete="one-time-code" 
                           aria-label="Одноразовый код">
                </label>
                <div class="field-hint" <?php if (!isset($_GET['code_message'])): ?>style="display: none;"<?php endif; ?>>
                    <i class="fa fa-info-circle" aria-hidden="true"></i>
                    <span>Код отправлен на ваш email</span>
                </div>
                <div style="margin-top: 0.75rem;">
                    <button type="button" class="form-link" style="background: none; border: none; padding: 0; cursor: pointer; font-family: inherit; font-size: inherit;" onclick="requestLoginCode(event)">
                        <i class="fa fa-envelope-open" aria-hidden="true"></i>
                        <span>Получить код</span>
                    </button>
                </div>
            </div>

            <div class="form-options">
                <label class="checkbox-wrapper">
                    <input type="checkbox" id="remember" name="remember" checked>
                    <span class="checkbox-custom">
                        <i class="fa fa-check" aria-hidden="true"></i>
                    </span>
                    <span class="checkbox-label">Запомнить меня</span>
                </label>
            </div>

            <button type="submit" class="btn-submit">
                <span class="btn-text">Войти</span>
                <span class="btn-loader" style="display: none;" aria-hidden="true"></span>
            </button>

            <div class="form-footer">
                <div class="form-footer-links">
                    <a href="#" class="form-link" onclick="closeModal('authModal'); openModal('forgotModal'); return false;">
                        <i class="fa fa-question-circle" aria-hidden="true"></i>
                        <span>Забыли пароль?</span>
                    </a>
                    <a href="#" class="form-link" id="resendVerificationLink" style="display: none;">
                        <i class="fa fa-redo" aria-hidden="true"></i>
                        <span>Отправить письмо повторно</span>
                    </a>
                </div>
            </div>
        </form>

        <form id="registerForm" class="auth-form <?php echo isset($_GET['reg_error']) ? 'active' : ''; ?>"
              action="register_action.php" method="post" onsubmit="return handleRegisterSubmit();" aria-labelledby="registerTab" novalidate>
            
            <div class="form-messages">
                <?php if (isset($_GET['reg_error'])): ?>
                    <div class="alert-message error-message" role="alert">
                        <i class="fa fa-exclamation-circle" aria-hidden="true"></i>
                        <span><?= htmlspecialchars($_GET['reg_error'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="form-grid-two">
                <div class="form-field-group">
                    <label class="field-wrapper">
                        <span class="field-icon">
                            <i class="fa fa-user" aria-hidden="true"></i>
                        </span>
                        <input type="text" 
                               name="last_name" 
                               class="form-input"
                               placeholder="Фамилия" 
                               required 
                               autocomplete="family-name" 
                               maxlength="30">
                    </label>
                </div>
                <div class="form-field-group">
                    <label class="field-wrapper">
                        <span class="field-icon">
                            <i class="fa fa-user" aria-hidden="true"></i>
                        </span>
                        <input type="text" 
                               name="first_name" 
                               class="form-input"
                               placeholder="Имя" 
                               required 
                               autocomplete="given-name" 
                               maxlength="30">
                    </label>
                </div>
            </div>
            
            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-user" aria-hidden="true"></i>
                    </span>
                    <input type="text" 
                           name="middle_name" 
                           class="form-input"
                           placeholder="Отчество (необязательно)" 
                           autocomplete="additional-name" 
                           maxlength="30">
                </label>
            </div>

            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-envelope" aria-hidden="true"></i>
                    </span>
                    <input type="email" 
                           name="email" 
                           class="form-input"
                           placeholder="Email адрес" 
                           required 
                           autocomplete="email" 
                           maxlength="255">
                </label>
            </div>

            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-phone" aria-hidden="true"></i>
                    </span>
                    <input id="reg_phone" 
                           name="phone" 
                           type="tel" 
                           class="form-input"
                           value="+7" 
                           pattern="^\+79\d{9}$" 
                           required 
                           inputmode="numeric" 
                           autocomplete="tel" 
                           maxlength="12">
                </label>
            </div>

            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-building" aria-hidden="true"></i>
                    </span>
                    <input type="text" 
                           name="company_name" 
                           class="form-input"
                           placeholder="Название компании" 
                           required 
                           autocomplete="organization" 
                           maxlength="100">
                </label>
            </div>

            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-store" aria-hidden="true"></i>
                    </span>
                    <input type="text" 
                           name="store_name" 
                           class="form-input"
                           placeholder="Название магазина" 
                           required 
                           maxlength="100">
                </label>
            </div>

            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-lock" aria-hidden="true"></i>
                    </span>
                    <input id="reg_password" 
                           name="password" 
                           type="password" 
                           class="form-input"
                           placeholder="Пароль (минимум 8 символов)" 
                           required 
                           autocomplete="new-password"
                           minlength="8">
                    <button type="button" class="field-toggle" onclick="togglePassword('reg_password', this)" aria-label="Показать пароль">
                        <i class="fa fa-eye" aria-hidden="true"></i>
                    </button>
                </label>
                <div class="field-hint">
                    <i class="fa fa-shield-alt" aria-hidden="true"></i>
                    <span>Используйте буквы и цифры</span>
                </div>
            </div>

            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-lock" aria-hidden="true"></i>
                    </span>
                    <input id="reg_confirm_password" 
                           name="confirm_password" 
                           type="password" 
                           class="form-input"
                           placeholder="Подтверждение пароля" 
                           required 
                           autocomplete="new-password">
                    <button type="button" class="field-toggle" onclick="togglePassword('reg_confirm_password', this)" aria-label="Показать пароль">
                        <i class="fa fa-eye" aria-hidden="true"></i>
                    </button>
                </label>
            </div>

            <!-- Honeypot: hidden field to deter bots -->
            <input type="text" name="website" style="display:none;" tabindex="-1" autocomplete="off">
            
            <!-- Hidden field for form fill time -->
            <input type="hidden" name="form_fill_time" id="form_fill_time" value="0">

            <button type="submit" class="btn-submit">
                <span class="btn-text">Зарегистрироваться</span>
                <span class="btn-loader" style="display: none;" aria-hidden="true"></span>
            </button>
        </form>
    </div>
</div>

<!-- Password recovery modal -->
<div id="forgotModal" class="auth-modal" role="dialog" aria-modal="true" aria-labelledby="forgotTitle" data-modal>
    <div class="auth-content" tabindex="-1">
        <button class="close" aria-label="Закрыть" onclick="closeModal('forgotModal')">
            <i class="fa fa-times" aria-hidden="true"></i>
        </button>
        <div class="auth-header">
            <div class="auth-header-icon">
                <i class="fa fa-key" aria-hidden="true"></i>
            </div>
            <h2 id="forgotTitle">Восстановление пароля</h2>
            <p>Введите email или телефон для получения кода</p>
        </div>
        <form class="auth-form active" action="forgot_password.php" method="post" onsubmit="return handleForgotPasswordSubmit(this)">
            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-envelope" aria-hidden="true"></i>
                    </span>
                    <input type="text" 
                           name="email_or_phone" 
                           class="form-input"
                           placeholder="Email или телефон" 
                           required 
                           aria-label="Email или телефон">
                </label>
            </div>
            <button type="submit" class="btn-submit">
                <span class="btn-text">Отправить код</span>
                <span class="btn-loader" style="display: none;" aria-hidden="true"></span>
            </button>
        </form>
    </div>
</div>

<!-- Login code request modal -->
<div id="codeRequestModal" class="auth-modal" role="dialog" aria-modal="true" aria-labelledby="codeRequestTitle" data-modal>
    <div class="auth-content" tabindex="-1">
        <button class="close" aria-label="Закрыть" onclick="closeModal('codeRequestModal')">
            <i class="fa fa-times" aria-hidden="true"></i>
        </button>
        <div class="auth-header">
            <div class="auth-header-icon">
                <i class="fa fa-envelope-open" aria-hidden="true"></i>
            </div>
            <h2 id="codeRequestTitle">Получить код для входа</h2>
            <p>Мы отправим одноразовый код, если такой пользователь существует</p>
        </div>
        <form class="auth-form active" action="send_login_code.php" method="post" onsubmit="return handleCodeRequestSubmit(this)">
            <div class="form-field-group">
                <label class="field-wrapper">
                    <span class="field-icon">
                        <i class="fa fa-user" aria-hidden="true"></i>
                    </span>
                    <input type="text" 
                           name="identifier" 
                           class="form-input"
                           placeholder="Логин, email или телефон" 
                           required 
                           autocomplete="username"
                           aria-label="Логин, email или телефон">
                </label>
            </div>
            <div class="field-hint" style="margin-bottom: 1.5rem;">
                <i class="fa fa-info-circle" aria-hidden="true"></i>
                <span>Код действителен ограниченное время. Используйте его для входа на вкладке «Код из email».</span>
            </div>
            <button type="submit" class="btn-submit">
                <span class="btn-text">Отправить код</span>
                <span class="btn-loader" style="display: none;" aria-hidden="true"></span>
            </button>
        </form>
    </div>
</div>
<footer class="site-footer">
    <div class="footer-content">
        <div class="footer-col">
            <h4>FF IDEAL</h4>
            <p>Логистика, приёмка, доставка и обработка грузов.</p>
        </div>

        <div class="footer-col">
            <h4>Документы</h4>
            <a href="/oferta.php">Публичная оферта</a>
            <a href="/privacy.php">Политика конфиденциальности</a>
        </div>

        <div class="footer-col">
            <h4>Контакты</h4>
            <p>+7 (922) 704-83-04</p>
            <p>info@ffideal.ru</p>
        </div>
    </div>

    <div class="footer-bottom">
        © 2025 FF IDEAL. Все права защищены.
    </div>
</footer>


<script>
// ---------- Modals ----------
function handleModalOpen(m){
  if (!m) return;

  // Сохраняем текущую позицию скролла для iOS Safari
  const scrollY = window.scrollY;
  document.body.style.top = `-${scrollY}px`;
  document.body.classList.add('modal-open');
  document.documentElement.classList.add('modal-open');

  m.classList.add('active');

  // Автофокус на первое видимое поле ввода (как в Google/Facebook)
  // Задержка для корректной работы анимации открытия
  setTimeout(() => {
    // Находим активную форму
    const activeForm = m.querySelector('.auth-form.active');
    if (activeForm) {
      // Ищем первое видимое и не disabled поле ввода
      const firstInput = activeForm.querySelector('input:not([type="hidden"]):not([disabled]):not([aria-hidden="true"])');
      if (firstInput && window.innerWidth > 768) {
        // Автофокус только на десктопе, на мобильных это может вызвать открытие клавиатуры
        firstInput.focus();
      }
    }
  }, 100);

  trapFocus(m);
}
function handleModalClose(m){
  if (!m) return;
  m.classList.remove('active');

  // Восстанавливаем позицию скролла для iOS Safari
  const scrollY = document.body.style.top;
  document.body.classList.remove('modal-open');
  document.documentElement.classList.remove('modal-open');
  document.body.style.top = '';
  if (scrollY) {
    window.scrollTo(0, parseInt(scrollY || '0') * -1);
  }

  releaseTrapFocus();
}

function openModal(id, tab, mode){
  const m = document.getElementById(id);
  if (!m) return;
  if (id === 'authModal') {
    if (mode === 'code') {
      currentLoginMode = 'code';
    } else if (mode === 'password') {
      currentLoginMode = 'password';
    }
    if (tab === 'register') {
      showRegister();
    } else {
      showLogin();
    }
  }
  handleModalOpen(m);
  if (id === 'authModal' && currentLoginMode === 'code') {
    const codeInput = document.getElementById('login_code');
    if (codeInput) setTimeout(() => codeInput.focus(), 0);
  }
}
function closeModal(id){
  const m = document.getElementById(id);
  handleModalClose(m);
}
window.addEventListener('click', (e)=>{
  if (e.target.classList && e.target.classList.contains('auth-modal')) {
    handleModalClose(e.target);
  }
});
window.addEventListener('keydown', (e)=>{
  if (e.key === 'Escape'){
    document.querySelectorAll('.auth-modal.active').forEach(m => handleModalClose(m));
    closeMobileMenu();
  }
});

// ---------- Tab switching ----------
function showLogin(){
  document.getElementById('loginForm').classList.add('active');
  document.getElementById('registerForm').classList.remove('active');
  document.getElementById('loginTab').classList.add('active');
  document.getElementById('registerTab').classList.remove('active');
  setLoginMode(currentLoginMode);
}
// Track registration form fill time
let formStartTime = null;

function showRegister(){
  document.getElementById('loginForm').classList.remove('active');
  document.getElementById('registerForm').classList.add('active');
  document.getElementById('loginTab').classList.remove('active');
  document.getElementById('registerTab').classList.add('active');
  setLoginMode('password');
  
  // Record registration form open time
  formStartTime = Date.now();
}

// Registration form submit handler
function handleRegisterSubmit() {
  const form = document.getElementById('registerForm');
  const submitBtn = form ? form.querySelector('.btn-submit') : null;
  if (submitBtn) {
    submitBtn.classList.add('loading');
    submitBtn.disabled = true;
  }
  
  // Normalize phone before submit
  normalizePhoneField('reg_phone');
  
  // Calculate form fill time
  if (formStartTime !== null) {
    const formFillTime = Math.floor((Date.now() - formStartTime) / 1000);
    const formFillTimeInput = document.getElementById('form_fill_time');
    if (formFillTimeInput) {
      formFillTimeInput.value = formFillTime;
    }
  }
  
  return true; // Allow form submission
}

// Forgot password form submit handler
function handleForgotPasswordSubmit(form) {
  const submitBtn = form ? form.querySelector('.btn-submit') : null;
  if (submitBtn) {
    submitBtn.classList.add('loading');
    submitBtn.disabled = true;
  }
  return true;
}

// Code request form submit handler
function handleCodeRequestSubmit(form) {
  const submitBtn = form ? form.querySelector('.btn-submit') : null;
  if (submitBtn) {
    submitBtn.classList.add('loading');
    submitBtn.disabled = true;
  }
  return true;
}

// Request login code directly using identifier from login_identifier field
function requestLoginCode(event) {
  if (event) {
    event.preventDefault();
  }
  
  const identifierInput = document.getElementById('login_identifier');
  if (!identifierInput) {
    return;
  }
  
  let identifier = identifierInput.value.trim();
  if (!identifier) {
    alert('Введите email, телефон или логин');
    identifierInput.focus();
    return;
  }
  
  // Normalize phone number if it's a phone
  if (!/[A-Za-zА-Яа-яЁё@]/.test(identifier)) {
    const normalized = normalizePhoneFlexible(identifier);
    if (normalized) {
      identifier = normalized;
      identifierInput.value = normalized;
    }
  }
  
  // Create and submit form
  const form = document.createElement('form');
  form.method = 'POST';
  form.action = 'send_login_code.php';
  form.style.display = 'none';
  
  const identifierField = document.createElement('input');
  identifierField.type = 'hidden';
  identifierField.name = 'identifier';
  identifierField.value = identifier;
  
  form.appendChild(identifierField);
  document.body.appendChild(form);
  form.submit();
}

// ---------- Show/hide password ----------
function togglePassword(inputId, button){
  const input = document.getElementById(inputId);
  if (!input) return;
  const isPass = input.type === 'password';
  input.type = isPass ? 'text' : 'password';
  if (button){
    const icon = button.querySelector('i');
    if (icon){
      icon.classList.toggle('fa-eye');
      icon.classList.toggle('fa-eye-slash');
    }
  }
}

// ---------- Phone formatting and masks ----------
// Мягкое форматирование для ввода (работает с частичными номерами)
function formatPhoneInput(value) {
  if (typeof value !== 'string') return value;
  const trimmed = value.trim();
  if (trimmed === '') return '';
  if (/[A-Za-zА-Яа-яЁё@]/.test(trimmed)) return trimmed; // email/логин - не трогаем
  
  const digits = trimmed.replace(/\D/g, '');
  if (digits.length === 0) return trimmed; // Если нет цифр - оставляем как есть
  
  // Если уже начинается с +7, работаем только с цифрами после +7
  if (trimmed.startsWith('+7')) {
    const afterPrefix = trimmed.substring(2);
    const afterDigits = afterPrefix.replace(/\D/g, '');
    
    // Если пользователь ввел что-то после +7, но первая цифра не 9 - оставляем как есть
    if (afterDigits.length > 0 && afterDigits[0] !== '9') {
      return trimmed; // Позволяем пользователю вводить, валидация будет при blur
    }
    
    // Если первая цифра 9 или еще ничего не введено - форматируем
    return '+7' + afterDigits.substring(0, 10);
  }
  
  // Обработка номеров без +7
  // Если 11 цифр, начинается с 7 или 8
  if (digits.length === 11 && (digits[0] === '7' || digits[0] === '8')) {
    if (digits[1] === '9') { // Проверяем, что вторая цифра - 9
      return '+7' + digits.slice(1);
    }
    return trimmed; // Если не 9 - оставляем как есть
  }
  
  // Если 10 или меньше цифр, начинается с 9
  if (digits.length <= 10 && digits[0] === '9') {
    return '+7' + digits;
  }
  
  // Если формат не распознан - оставляем исходное значение (НЕ очищаем!)
  return trimmed;
}

// Строгая нормализация (для blur/submit)
function formatPhoneStrict(value){
  let digits = value.replace(/\D/g, '');
  if (digits.length === 11 && (digits.charAt(0) === '7' || digits.charAt(0) === '8')) {
    digits = digits.slice(1);
  }
  digits = digits.slice(0, 10);
  // Проверяем, что номер начинается с 9 (российские мобильные номера)
  if (digits.length === 10 && digits.charAt(0) === '9') {
    return '+7' + digits;
  }
  // Если формат неправильный - возвращаем пустую строку
  return '';
}

function normalizePhoneFlexible(value){
  if (typeof value !== 'string') return '';
  const trimmed = value.trim();
  if (trimmed === '') return '';
  if (/[A-Za-zА-Яа-яЁё@]/.test(trimmed)) return trimmed;

  const digits = trimmed.replace(/\D/g, '');
  if (digits.length === 0) return '';

  return formatPhoneStrict(trimmed);
}

function normalizePhoneField(id, alwaysPrefix = true){
  const input = document.getElementById(id);
  if (!input) return;
  const value = input.value;
  if (!value) {
    if (alwaysPrefix) input.value = '+7';
    return;
  }
  if (alwaysPrefix) {
    input.value = formatPhoneStrict(value);
  } else {
    const normalized = normalizePhoneFlexible(value);
    if (normalized) {
      input.value = normalized;
    } else {
      input.value = value.trim();
    }
  }
}

function attachStrictPhoneMask(input){
  if (!input) return;
  if (!input.value || input.value === '') input.value = '+7';
  
  // Set max length: +7 + 10 digits = 12 characters
  input.setAttribute('maxlength', '12');
  
  input.addEventListener('focus', ()=>{
    if (input.value === '' || !input.value.startsWith('+7')) {
      input.value = '+7';
    }
    // Place the cursor after +7
    const cursorPos = input.value.length > 2 ? input.value.length : 2;
    setTimeout(()=> input.setSelectionRange(cursorPos, cursorPos), 0);
  });
  
  input.addEventListener('input', (e)=>{
    let value = input.value;
    
    // Prevent deleting +7
    if (!value.startsWith('+7')) {
      input.value = '+7';
      input.setSelectionRange(2, 2);
      return;
    }
    
    // Extract only digits AFTER +7 (not including the 7 from +7)
    let afterPrefix = value.substring(2); // Everything after '+7'
    let digits = afterPrefix.replace(/[^0-9]/g, ''); // Only digits after +7
    
    // Remove leading 7 or 8 if user pasted full number like 79289500400
    if (digits.length >= 11 && (digits[0] === '7' || digits[0] === '8')) {
      digits = digits.substring(1);
    }
    
    // First digit after +7 must be 9.
    if (digits.length > 0 && digits[0] !== '9') {
      digits = '';
    }
    
    // Limit to 10 digits (after +7)
    digits = digits.substring(0, 10);
    
    // Build the final value
    input.value = '+7' + digits;
    
    // Move cursor to the end
    const cursorPos = input.value.length;
    setTimeout(()=> input.setSelectionRange(cursorPos, cursorPos), 0);
  });
  
  input.addEventListener('click', ()=>{
    // If click is before +7, move cursor after +7
    if (input.selectionStart < 2) {
      input.setSelectionRange(2, 2);
    }
  });
  
  input.addEventListener('keydown', (e)=>{
    // Disallow deletion of +7
    if (input.selectionStart <= 2 && (e.key === 'Backspace' || e.key === 'Delete')) {
      e.preventDefault();
      input.setSelectionRange(2, 2);
    }
  });
  
  // On blur, ensure 10 digits were entered
  input.addEventListener('blur', ()=>{
    // Extract only digits AFTER +7 (not including the 7 from +7)
    const afterPrefix = input.value.substring(2); // Everything after '+7'
    let digits = afterPrefix.replace(/[^0-9]/g, ''); // Only digits after +7
    let phoneDigits = digits;
    if (digits.length === 11 && (digits[0] === '7' || digits[0] === '8')) {
      phoneDigits = digits.substring(1);
    }
    if (phoneDigits.length === 10 && phoneDigits[0] === '9') {
      input.value = '+7' + phoneDigits;
    } else if (phoneDigits.length > 0) {
      input.value = '+7';
    }
  });
}

function attachFlexiblePhoneMask(input){
  if (!input) return;
  input.addEventListener('input', ()=>{
    const value = input.value;
    if (/[A-Za-zА-Яа-яЁё@]/.test(value)) return; // email/логин - не трогаем
    
    // Во время ввода - только форматируем, НЕ очищаем поле
    const formatted = formatPhoneInput(value);
    if (formatted !== value) {
      input.value = formatted;
    }
  });
  input.addEventListener('blur', ()=>{
    // При blur - строгая нормализация (валидация)
    const normalized = normalizePhoneFlexible(input.value);
    if (normalized) {
      input.value = normalized;
    }
    // Если не удалось нормализовать - оставляем как есть (может быть email/логин)
  });
}

function prepareLoginSubmit(){
  const form = document.getElementById('loginForm');
  const submitBtn = form ? form.querySelector('.btn-submit') : null;
  if (submitBtn) {
    submitBtn.classList.add('loading');
    submitBtn.disabled = true;
  }
  
  const identifier = document.getElementById('login_identifier');
  if (identifier) {
    const value = identifier.value.trim();
    if (!/[A-Za-zА-Яа-яЁё@]/.test(value)) {
      const normalized = normalizePhoneFlexible(value);
      if (normalized) {
        identifier.value = normalized;
      } else {
        identifier.value = value;
      }
    } else {
      identifier.value = value;
    }
  }
  const codeInput = document.getElementById('login_code');
  if (codeInput) codeInput.value = codeInput.value.trim();
  const methodInput = document.getElementById('login_method');
  const loginForm = document.getElementById('loginForm');
  if (loginForm && methodInput) {
    loginForm.action = methodInput.value === 'code' ? 'verify_login_code.php' : 'auth.php';
  }
  return true;
}

let currentLoginMode = 'password';

function setLoginMode(mode){
  currentLoginMode = (mode === 'code') ? 'code' : 'password';
  const passwordField = document.getElementById('loginPasswordField');
  const passwordInput = document.getElementById('login_password');
  const codeField = document.getElementById('loginCodeField');
  const codeInput = document.getElementById('login_code');
  const methodInput = document.getElementById('login_method');
  const loginForm = document.getElementById('loginForm');

  document.querySelectorAll('.login-mode-toggle .mode-option').forEach(btn => {
    const isActive = btn.dataset.loginMode === currentLoginMode;
    btn.classList.toggle('active', isActive);
    btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
  });

  if (methodInput) methodInput.value = currentLoginMode;

  if (passwordField) {
    const hidePassword = currentLoginMode === 'code';
    passwordField.style.display = hidePassword ? 'none' : 'block';
    if (hidePassword) {
      passwordField.setAttribute('aria-hidden', 'true');
    } else {
      passwordField.removeAttribute('aria-hidden');
    }
    if (passwordInput) {
      passwordInput.required = !hidePassword;
      passwordInput.disabled = hidePassword;
    }
  }

  if (codeField) {
    const showCode = currentLoginMode === 'code';
    codeField.style.display = showCode ? 'block' : 'none';
    if (!showCode) {
      codeField.setAttribute('aria-hidden', 'true');
    } else {
      codeField.removeAttribute('aria-hidden');
    }
    if (codeInput) {
      codeInput.disabled = !showCode;
      codeInput.required = showCode;
    }
  }

  if (loginForm) {
    loginForm.action = currentLoginMode === 'code' ? 'verify_login_code.php' : 'auth.php';
  }

  if (loginForm && loginForm.classList.contains('active')) {
    if (currentLoginMode === 'code' && codeInput && !codeInput.disabled) {
      setTimeout(() => codeInput.focus(), 0);
    } else if (passwordInput && !passwordInput.disabled) {
      setTimeout(() => passwordInput.focus(), 0);
    }
  }
}

document.addEventListener('DOMContentLoaded', ()=>{
  attachStrictPhoneMask(document.getElementById('reg_phone'));
  attachFlexiblePhoneMask(document.getElementById('login_identifier'));

  const registerForm = document.getElementById('registerForm');
  if (registerForm && registerForm.classList.contains('active')) {
    formStartTime = Date.now();
  }

  document.querySelectorAll('.login-mode-toggle .mode-option').forEach(btn => {
    btn.addEventListener('click', ()=> setLoginMode(btn.dataset.loginMode));
  });

  const methodInput = document.getElementById('login_method');
  if (methodInput) {
    currentLoginMode = methodInput.value === 'code' ? 'code' : 'password';
  }
  setLoginMode(currentLoginMode);

  const resendLink = document.getElementById('resendVerificationLink');
  if (resendLink) {
    resendLink.addEventListener('click', (event) => {
      event.preventDefault();
      const identifierInput = document.getElementById('login_identifier');
      if (!identifierInput) {
        window.location.href = 'resend_verification.php';
        return;
      }
      const value = identifierInput.value.trim();
      if (value === '') {
        identifierInput.focus();
        return;
      }
      const targetUrl = 'resend_verification.php?identifier=' + encodeURIComponent(value);
      window.location.href = targetUrl;
    });
  }

  // If modal is active via GET params, open it properly
  const preActive = document.querySelector('#authModal.active');
  if (preActive) handleModalOpen(preActive);

  // Свайп-жест для закрытия модального окна на мобильных
  initModalSwipeToClose();
});

// Swipe down to close modal on mobile
function initModalSwipeToClose() {
  let startY = 0;
  let currentY = 0;
  let isDragging = false;

  document.querySelectorAll('.auth-modal').forEach(modal => {
    const content = modal.querySelector('.auth-content');
    if (!content) return;

    const header = content.querySelector('.auth-header');
    if (!header) return;

    header.addEventListener('touchstart', (e) => {
      // Только на мобильных устройствах
      if (window.innerWidth > 768) return;

      startY = e.touches[0].clientY;
      isDragging = true;
      content.style.transition = 'none';
    }, { passive: true });

    header.addEventListener('touchmove', (e) => {
      if (!isDragging || window.innerWidth > 768) return;

      currentY = e.touches[0].clientY;
      const diff = currentY - startY;

      // Только свайп вниз
      if (diff > 0) {
        content.style.transform = `translateY(${diff}px)`;
        modal.style.background = `rgba(0, 0, 0, ${0.4 - (diff / 1000)})`;
      }
    }, { passive: true });

    header.addEventListener('touchend', (e) => {
      if (!isDragging || window.innerWidth > 768) return;

      const diff = currentY - startY;
      content.style.transition = 'transform 0.3s cubic-bezier(0.4, 0, 0.2, 1)';

      // Если свайпнули больше 100px - закрываем
      if (diff > 100) {
        content.style.transform = 'translateY(100%)';
        setTimeout(() => {
          handleModalClose(modal);
          content.style.transform = '';
          modal.style.background = '';
        }, 300);
      } else {
        // Возвращаем на место
        content.style.transform = '';
        modal.style.background = '';
      }

      isDragging = false;
      startY = 0;
      currentY = 0;
    }, { passive: true });
  });
}

// ---------- Modal focus trap ----------
let trapHandler = null;
function trapFocus(container){
  releaseTrapFocus();
  const selectors = [
    'a[href]', 'button:not([disabled])', 'input:not([disabled])',
    'textarea:not([disabled])', 'select:not([disabled])',
    '[tabindex]:not([tabindex="-1"])'
  ].join(',');
  const focusables = Array.from(container.querySelectorAll(selectors)).filter(el=>el.offsetParent !== null);
  if (focusables.length === 0) return;
  const first = focusables[0], last = focusables[focusables.length-1];
  trapHandler = function(e){
    if (e.key !== 'Tab') return;
    if (e.shiftKey && document.activeElement === first){
      e.preventDefault(); last.focus();
    } else if (!e.shiftKey && document.activeElement === last){
      e.preventDefault(); first.focus();
    }
  };
  container.addEventListener('keydown', trapHandler);
}
function releaseTrapFocus(){
  document.querySelectorAll('[data-modal]').forEach(m=>{
    if (trapHandler) m.removeEventListener('keydown', trapHandler);
  });
  trapHandler = null;
}
</script>

</body>
</html>
