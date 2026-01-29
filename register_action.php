<?php
require_once 'session_init.php';
session_start();
require_once 'db_connection.php';
require_once 'email_templates.php';
require_once 'rate_limiter.php';
require_once 'auth_common.php';
require_once 'lib/attacker_tracker.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Initialize attacker tracker for logging registration attempts
    $attackerTracker = new AttackerTracker($conn);

    // HONEYPOT: If bot filled hidden field - block
    $honeypot = trim($_POST['website'] ?? '');
    if ($honeypot !== '') {
        error_log("BOT DETECTED (honeypot filled): " . ($_POST['email'] ?? 'no email'));
        
        // Log blocked attempt to attacker tracker
        $attackerTracker->logAttempt([
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'first_name' => trim($_POST['first_name'] ?? ''),
            'last_name' => trim($_POST['last_name'] ?? ''),
            'fingerprint_data' => $_POST['fingerprint_data'] ?? null,
            'form_fill_time' => isset($_POST['form_fill_time']) ? (int)$_POST['form_fill_time'] : null,
            'is_blocked' => 1,
            'block_reason' => 'Honeypot field filled (bot detected)'
        ]);
        
        // Redirect to form with success message (to prevent bot from knowing it was detected)
        header('Location: auth_form.php?success=' . urlencode('Вы успешно зарегистрированы. Проверьте почту для подтверждения.'));
        exit();
    }
    
    // Helper function to log blocked attempts to attacker tracker (только для реальных атак)
    $logBlockedAttempt = function($reason, $additionalData = []) use ($attackerTracker) {
        $logData = [
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'first_name' => trim($_POST['first_name'] ?? ''),
            'last_name' => trim($_POST['last_name'] ?? ''),
            'fingerprint_data' => $_POST['fingerprint_data'] ?? null,
            'form_fill_time' => isset($_POST['form_fill_time']) ? (int)$_POST['form_fill_time'] : null,
            'is_blocked' => 1,
            'block_reason' => $reason
        ];
        $logData = array_merge($logData, $additionalData);
        $attackerTracker->logAttempt($logData);
    };

    // Rate Limiting - protection against brute force attacks
    $rateLimiter = new RateLimiter($conn);
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    
    // Rate Limiting - protection against brute force attacks
    $rateCheck = $rateLimiter->check($clientIp, 'register', 5, 15, 15);
    
    if (!$rateCheck['allowed']) {
        error_log("REGISTRATION BLOCKED (rate limit IP): IP=$clientIp, Email=" . ($_POST['email'] ?? 'no email'));
        
        // Log blocked attempt to attacker tracker
        $attackerTracker->logAttempt([
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'first_name' => trim($_POST['first_name'] ?? ''),
            'last_name' => trim($_POST['last_name'] ?? ''),
            'fingerprint_data' => $_POST['fingerprint_data'] ?? null,
            'form_fill_time' => $_POST['form_fill_time'] ?? null,
            'is_blocked' => 1,
            'block_reason' => 'Rate limit exceeded (IP)'
        ]);
        
        header('Location: auth_form.php?reg_error=' . urlencode('Неверный логин или пароль. Пожалуйста, заполните форму заново.'));
        exit();
    }

    $email        = trim($_POST['email'] ?? '');
    $phone        = trim($_POST['phone'] ?? '');
    $password     = trim($_POST['password'] ?? '');
    $confirm      = trim($_POST['confirm_password'] ?? '');

    $first_name   = trim($_POST['first_name'] ?? '');
    $last_name    = trim($_POST['last_name'] ?? '');
    $middle_name  = trim($_POST['middle_name'] ?? '');
    $company_name = trim($_POST['company_name'] ?? '');
    $store_name   = trim($_POST['store_name'] ?? '');
    
    // Нормализуем телефон для определения легитимности пользователя
    // Если номер нормализован до +7 - это легитимный пользователь, ошибки валидации не блокируют
    // Если номер НЕ нормализуется - это бот, логируем как блокировку
    $normalizedPhone = normalizePhone($phone);
    $isLegitimateUser = (!empty($normalizedPhone) && preg_match('/^\+79\d{9}$/', $normalizedPhone));

    // Helper function to log validation errors (NOT as blocked - для легитимных пользователей с +7)
    // Для легитимных пользователей ошибки валидации не блокируют и не логируются как is_blocked=1
    $logValidationError = function($reason, $additionalData = []) use ($attackerTracker, &$isLegitimateUser) {
        // Для легитимных пользователей (с нормализованным номером +7) не логируем как блокировку
        if ($isLegitimateUser) {
            // Только в error_log для отладки
            error_log("VALIDATION ERROR (legitimate user): " . $reason . " - Email=" . ($_POST['email'] ?? 'no email') . ", Phone=" . ($_POST['phone'] ?? 'no phone'));
            return; // Не логируем в registration_attempts
        }
        
        // Для ботов (без +7) - логируем как блокировку
        $logData = [
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'first_name' => trim($_POST['first_name'] ?? ''),
            'last_name' => trim($_POST['last_name'] ?? ''),
            'fingerprint_data' => $_POST['fingerprint_data'] ?? null,
            'form_fill_time' => isset($_POST['form_fill_time']) ? (int)$_POST['form_fill_time'] : null,
            'is_blocked' => 1,
            'block_reason' => $reason
        ];
        $logData = array_merge($logData, $additionalData);
        $attackerTracker->logAttempt($logData);
    };
    
    // Prepare log data for tracking (including fingerprint data)
    $logData = [
        'email' => $email,
        'phone' => $phone,
        'first_name' => $first_name,
        'last_name' => $last_name,
        'middle_name' => $middle_name,
        'fingerprint_data' => $_POST['fingerprint_data'] ?? null,
        'form_fill_time' => isset($_POST['form_fill_time']) ? (int)$_POST['form_fill_time'] : null,
        'is_blocked' => 0
    ];

    // If formFillTime = null - do not block (old browsers or JS disabled)
    $formFillTime = isset($_POST['form_fill_time']) ? (int)$_POST['form_fill_time'] : null;
    if ($formFillTime !== null && $formFillTime > 0 && $formFillTime < 3) {
        error_log("REGISTRATION BLOCKED (form filled too quickly): IP=$clientIp, Time=$formFillTime seconds, Email=$email");
        $logBlockedAttempt('Form filled too quickly (' . $formFillTime . ' seconds)');
        header('Location: auth_form.php?reg_error=' . urlencode('Форма заполнена слишком быстро. Пожалуйста, заполните форму внимательно.'));
        exit();
    }
    // If formFillTime = null - do not block (old browsers or JS disabled)

    // УБРАНО: Rate limiting by phone - вызывал ложное сообщение "уже зарегистрирован" при превышении лимита попыток
    // УБРАНО: Rate limiting by email - вызывал ложное сообщение "уже зарегистрирован" при превышении лимита попыток
    // Проверка существования телефона и email в БД выполняется ниже (после валидации формата)

    // Validate email format
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $logValidationError('Invalid email format');
        header('Location: auth_form.php?reg_error=' . urlencode('Неверный формат email'));
        exit();
    }

    if (strlen($email) > 255) {
        $logValidationError('Email too long');
        header('Location: auth_form.php?reg_error=' . urlencode('Email слишком длинный'));
        exit();
    }

    // Check email domain DNS MX records (invalid domains are blocked)
    $emailDomain = substr(strrchr($email, "@"), 1);
    if (!checkdnsrr($emailDomain, 'MX') && !checkdnsrr($emailDomain, 'A')) {
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        error_log("SPAM DETECTED (invalid email domain DNS): IP=$clientIp, Email='$email', Domain='$emailDomain'");
        $logBlockedAttempt('Invalid email domain (DNS MX/A not found)');
        header('Location: auth_form.php?reg_error=' . urlencode('Неверный формат email'));
        exit();
    }

    // Block disposable/temporary email domains
    $disposableEmailDomains = [
        'tempmail.com', 'guerrillamail.com', 'mailinator.com', '10minutemail.com',
        'throwaway.email', 'temp-mail.org', 'fakeinbox.com', 'mohmal.com',
        'trashmail.com', 'getnada.com', 'maildrop.cc', 'sharklasers.com',
        'getairmail.com', 'tempmailo.com', 'tmpmail.org', 'tempail.com',
        'yopmail.com', 'emailondeck.com', 'inboxkitten.com', 'dispostable.com'
    ];
    $emailDomainLower = strtolower($emailDomain);
    foreach ($disposableEmailDomains as $disposableDomain) {
        if ($emailDomainLower === $disposableDomain || str_ends_with($emailDomainLower, '.' . $disposableDomain)) {
            $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            error_log("SPAM DETECTED (disposable email): IP=$clientIp, Email='$email', Domain='$emailDomain'");
            $logBlockedAttempt('Disposable/temporary email domain blocked');
        header('Location: auth_form.php?reg_error=' . urlencode('Временный email адрес запрещен. Используйте постоянный email.'));
            exit();
        }
    }

    // Name fields validation array (first name, last name, middle name)
    $nameFields = [
        'Имя' => ['value' => $first_name, 'max' => 30, 'min' => 2],
        'Фамилия' => ['value' => $last_name, 'max' => 30, 'min' => 2],
        'Отчество' => ['value' => $middle_name, 'max' => 30, 'min' => 0] // Middle name is optional
    ];

    foreach ($nameFields as $fieldLabel => $fieldData) {
        $value = $fieldData['value'];
        $minLen = $fieldData['min'];
        $maxLen = $fieldData['max'];
        
        // Skip validation for empty optional field (middle name)
        if ($fieldLabel === 'Отчество' && $value === '') {
            continue; // Skip validation for empty optional field
        }
        
        // Check name length (use mb_strlen for proper character count)
        if ($minLen > 0 && mb_strlen($value, 'UTF-8') < $minLen) {
            $logValidationError('Name too short: ' . $fieldLabel);
            header('Location: auth_form.php?reg_error=' . urlencode('Поле ' . $fieldLabel . ' слишком короткое (минимум ' . $minLen . ' символов)'));
            exit();
        }
        
        if (mb_strlen($value, 'UTF-8') > $maxLen) {
            $logValidationError('Name too long: ' . $fieldLabel);
            header('Location: auth_form.php?reg_error=' . urlencode('Поле ' . $fieldLabel . ' слишком длинное (максимум ' . $maxLen . ' символов)'));
            exit();
        }
        
        // Block digits in name (only Cyrillic letters allowed)
        if ($value !== '' && preg_match('/\d/', $value)) {
            $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            error_log("SPAM DETECTED (digits in name): IP=$clientIp, Field='$fieldLabel', Value='$value', Email='$email'");
            $logBlockedAttempt('Digits in name not allowed: ' . $fieldLabel);
            header('Location: auth_form.php?reg_error=' . urlencode('Поле ' . $fieldLabel . ' не должно содержать цифры'));
            exit();
        }
        
        // Block Latin letters in name (only Cyrillic allowed)
        if ($value !== '' && preg_match('/[A-Za-z]/', $value)) {
            $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            error_log("SPAM DETECTED (latin letters in name): IP=$clientIp, Field='$fieldLabel', Value='$value', Email='$email'");
            $logBlockedAttempt('Latin letters in name not allowed: ' . $fieldLabel);
            header('Location: auth_form.php?reg_error=' . urlencode('Поле ' . $fieldLabel . ' должно содержать только кириллические буквы'));
            exit();
        }
        
        // Block special characters in name (except hyphen)
        if ($value !== '' && preg_match('/[^\p{L}-]/u', $value)) {
            $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            error_log("SPAM DETECTED (special chars in name): IP=$clientIp, Field='$fieldLabel', Value='$value', Email='$email'");
            $logBlockedAttempt('Special characters in name not allowed (except hyphen): ' . $fieldLabel);
            header('Location: auth_form.php?reg_error=' . urlencode('Поле ' . $fieldLabel . ' содержит недопустимые символы (разрешены только буквы и дефис)'));
            exit();
        }
        
        // Validate name field
        if ($value !== '' && !preg_match('/^[А-Яа-яЁё-]+$/u', $value)) {
            $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            error_log("SPAM DETECTED (invalid name chars - only Cyrillic and hyphen allowed): IP=$clientIp, Field='$fieldLabel', Value='$value', Email='$email'");
            $logBlockedAttempt('Invalid characters in name (only Cyrillic and hyphen allowed): ' . $fieldLabel);
            header('Location: auth_form.php?reg_error=' . urlencode('Поле ' . $fieldLabel . ' должно содержать только кириллические буквы и дефис (без цифр и специальных символов)'));
            exit();
        }
        
        // Validate name field
        if (mb_strlen($value, 'UTF-8') >= 4 && preg_match('/[бвгджзйклмнпрстфхцчшщъыьэюяБВГДЖЗЙКЛМНПРСТФХЦЧШЩЪЫЬЭЮЯ]{4,}/u', $value)) {
            // Validate name field
            if (!preg_match('/[аеёиоуыэюяАЕЁИОУЫЭЮЯ]/u', $value)) {
                $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                error_log("SPAM DETECTED (suspicious name pattern - no vowels): IP=$clientIp, Field='$fieldLabel', Value='$value', Email='$email'");
                $logBlockedAttempt('Suspicious name pattern (no vowels): ' . $fieldLabel);
            header('Location: auth_form.php?reg_error=' . urlencode('Подозрительное имя обнаружено в поле ' . $fieldLabel));
                exit();
            }
        }
    }

    // Name fields validation array (first name, last name, middle name)
    $nameFieldsForSpecialChars = [$first_name, $last_name, $middle_name];
    foreach ($nameFieldsForSpecialChars as $nameField) {
        if (empty($nameField)) continue;
        
        // Block asterisks/stars in name
        if (strpos($nameField, '*') !== false || strpos($nameField, '***') !== false) {
            $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            error_log("SPAM DETECTED (asterisks in name): IP=$clientIp, Name='$nameField', Email='$email'");
            $logBlockedAttempt('Asterisks/stars in name not allowed');
            header('Location: auth_form.php?reg_error=' . urlencode('Недопустимые символы в имени. Используйте только буквы.'));
            exit();
        }
        
        // Validate name field
        if (preg_match('/[\x{1F300}-\x{1F9FF}]/u', $nameField) || // Emoticons
            preg_match('/[\x{2600}-\x{26FF}]/u', $nameField) || // Miscellaneous symbols (including trophy)
            preg_match('/[\x{2700}-\x{27BF}]/u', $nameField)) {  // Dingbats
            $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            error_log("SPAM DETECTED (emoji in name): IP=$clientIp, Name='$nameField', Email='$email'");
            $logBlockedAttempt('Emoji in name not allowed');
            header('Location: auth_form.php?reg_error=' . urlencode('Эмодзи и специальные символы в имени запрещены. Используйте только буквы.'));
            exit();
        }
    }

    // Spam keywords list (advertising text patterns)
    $spamKeywords = [
        'поздравляем', 'акция', 'бесплатные', 'попытки', 'выбраны', 'участие',
        'грандиозной', 'уникальной', 'крупнейшей', 'конкурс', 'приз', 'выиграть',
        'подарок', 'скидка', 'распродажа', 'специальное', 'предложение',
        'телефон', 'звонок', 'тариф', 'связь', 'услуги', 'акция', 'бесплатно', 'скидка', 'выгодно', 'реклама', 'заказ', 'купить', 'продать', 'обмен', 'заработок', 'деньги',
        'дисконт', 'дисконтная', 'карта', 'бонус', 'начисление', 'кэшбек', 'возврат'
    ];

    $nameTexts = [$first_name, $last_name, $middle_name, $company_name, $store_name];
    foreach ($nameTexts as $nameText) {
        if (empty($nameText)) continue;
        $lowerName = mb_strtolower($nameText, 'UTF-8');
        foreach ($spamKeywords as $keyword) {
            if (mb_strpos($lowerName, $keyword, 0, 'UTF-8') !== false) {
                $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                error_log("SPAM DETECTED (advertising text): IP=$clientIp, Keyword='$keyword', Text='$nameText', Email='$email'");
                $logBlockedAttempt('Advertising/spam text detected: ' . $keyword);
                header('Location: auth_form.php?reg_error=' . urlencode('Обнаружен рекламный текст в поле. Пожалуйста, используйте только реальные данные.'));
                exit();
            }
        }
    }

    // Name fields validation array (first name, last name, middle name)
    if (preg_match('/!{2,}/u', $first_name . $last_name . $middle_name)) {
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        error_log("SPAM DETECTED (multiple exclamation marks): IP=$clientIp, Email='$email'");
        $logBlockedAttempt('Multiple exclamation marks detected');
        header('Location: auth_form.php?reg_error=' . urlencode('Недопустимые символы в имени. Используйте только буквы.'));
        exit();
    }

    // Check fingerprint duplicates (max 5 successful registrations in 24 hours)
    if (!empty($_POST['fingerprint_data'])) {
        $fingerprintHash = $attackerTracker->getFingerprintHash($_POST['fingerprint_data']);
        if ($fingerprintHash !== null) {
            // Log blocked attempt to attacker tracker
            $fingerprintCount = $attackerTracker->checkFingerprintDuplicates($fingerprintHash, 24, true);
            if ($fingerprintCount >= 5) {
                error_log("REGISTRATION BLOCKED (fingerprint duplicates): FingerprintHash=$fingerprintHash, Count=$fingerprintCount, Email=$email");
                $logBlockedAttempt('Too many registrations from same fingerprint (5+ successful in 24 hours)', ['fingerprint_hash' => $fingerprintHash]);
                header('Location: auth_form.php?reg_error=' . urlencode('Слишком много регистраций с одного устройства. Пожалуйста, используйте другое устройство или свяжитесь с поддержкой.'));
                exit();
            }
        }
    }

    // Log blocked attempt to attacker tracker
    $patternCheck = $attackerTracker->isSuspiciousPattern($logData);
    if ($patternCheck['is_suspicious']) {
        error_log("REGISTRATION BLOCKED (suspicious pattern): IP=$clientIp, Reasons=" . implode(', ', $patternCheck['reasons']));
        $logBlockedAttempt('Suspicious pattern detected: ' . implode(', ', $patternCheck['reasons']));
        header('Location: auth_form.php?reg_error=' . urlencode('Обнаружен подозрительный паттерн в данных. Пожалуйста, проверьте правильность введенных данных и попробуйте снова.'));
        exit();
    }

    // Validate name field
    if (mb_strlen($company_name, 'UTF-8') > 100) {
        $logValidationError('Company name too long');
        header('Location: auth_form.php?reg_error=' . urlencode('Название компании слишком длинное (максимум 100 символов)'));
        exit();
    }

    if (mb_strlen($store_name, 'UTF-8') > 100) {
        $logValidationError('Store name too long');
        header('Location: auth_form.php?reg_error=' . urlencode('Название магазина слишком длинное (максимум 100 символов)'));
        exit();
    }

    // Validate phone number format (нормализация уже выполнена выше, но проверяем снова на основе финального значения)
    // Формат E.164 для России: +79XXXXXXXXX (код страны +7, затем обязательно цифра 9, затем 9 цифр)
    if (empty($normalizedPhone) || !preg_match('/^\+79\d{9}$/', $normalizedPhone)) {
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        error_log("REGISTRATION BLOCKED (invalid phone): IP=$clientIp, Phone='$phone', Email='$email'");
        $logValidationError('Invalid phone format');
        header('Location: auth_form.php?reg_error=' . urlencode('Неверный формат телефона. Используйте формат +7XXXXXXXXXX (например, +79289500400)'));
        exit();
    }
    
    // Номер уже проверен на формат +79... выше, поэтому здесь просто присваиваем нормализованное значение
    $phone = $normalizedPhone;

    // Check phone/email history for blocked attempts (реальных атак, не ошибок валидации)
    // Проверка работает для всех, но учитывает только реальные атаки (is_blocked=1)
    // Для легитимных пользователей ошибки валидации не логируются как is_blocked=1,
    // поэтому в истории для них не будет записей о блокировках из-за ошибок валидации
    if ($normalizedPhone !== '' || $email !== '') {
        $historyCheck = $attackerTracker->checkPhoneEmailHistory($normalizedPhone, $email, 24);
        if ($historyCheck['has_blocked_history'] && $historyCheck['blocked_attempts'] >= 3) {
            error_log("REGISTRATION BLOCKED (blocked history): Phone=$normalizedPhone, Email=$email, BlockedAttempts=" . $historyCheck['blocked_attempts']);
            $logBlockedAttempt('Phone/email has blocked registration history (3+ blocked attempts)', [
                'phone_attempts' => $historyCheck['phone_attempts'],
                'email_attempts' => $historyCheck['email_attempts'],
                'blocked_attempts' => $historyCheck['blocked_attempts']
            ]);
            header('Location: auth_form.php?reg_error=' . urlencode('Этот email или телефон уже использовались для регистрации. Пожалуйста, используйте другой email или телефон.'));
            exit();
        }
    }

    // Validate password length
    if (empty($password) || strlen($password) < 8) {
        $logValidationError('Password too short');
        header('Location: auth_form.php?reg_error=' . urlencode('Пароль должен быть не менее 8 символов'));
        exit();
    }

    // Validate password complexity (must contain letters and numbers)
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $logValidationError('Password complexity insufficient');
        header('Location: auth_form.php?reg_error=' . urlencode('Пароль должен содержать буквы и цифры'));
        exit();
    }

    // Check password confirmation match
    if ($password !== $confirm) {
        $logValidationError('Passwords do not match');
        header('Location: auth_form.php?reg_error=' . urlencode('Пароли не совпадают'));
        exit();
    }

    // Payment amount patterns ($1000)
    $suspiciousPatterns = [
        // HTML/XSS
        '/<[^>]*>/',           // HTML tags
        '/https?:\/\//',       // HTTP/HTTPS URLs
        '/href=/i',
        '/<a\s/i',
        '/<script/i',
        '/javascript:/i',
        
        // SQL injection patterns
        '/(\b(UNION|SELECT|INSERT|UPDATE|DELETE|DROP|CREATE|ALTER|EXEC|EXECUTE)\b)/i',
        '/[\'";]/',            // SQL quotes and semicolons
        '/--/',                // SQL comment
        '/\/\*.*\*\//',        // SQL injection patterns
        '/\bor\b.*=.*=/i',     // OR 1=1
        '/\band\b.*=.*=/i',    // AND 1=1
        
        // Payment patterns
        '/\$\d+/',             // Payment amount patterns ($1000)
        '/payment.*available/i',
        '/click.*here/i',
        '/\[url\]/i'
    ];

    $fieldsToCheck = [
        'Email' => $email,
        'Телефон' => $phone,
        'Имя' => $first_name,
        'Фамилия' => $last_name,
        'Отчество' => $middle_name,
        'Название компании' => $company_name,
        'Название магазина' => $store_name
    ];

    foreach ($fieldsToCheck as $fieldName => $value) {
        foreach ($suspiciousPatterns as $pattern) {
            if (preg_match($pattern, $value)) {
                $clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                error_log("SPAM DETECTED: IP=$clientIp, Field='$fieldName', Value='$value', Email='$email'");
                $logBlockedAttempt('Suspicious pattern detected in field: ' . $fieldName);
                header('Location: auth_form.php?reg_error=' . urlencode('Обнаружен подозрительный паттерн в поле ' . $fieldName));
                exit();
            }
        }
    }

    // Check if email already registered
    $q1 = $conn->prepare("SELECT id FROM usersff WHERE email = ? LIMIT 1");
    if (!$q1) {
        error_log('register_action.php: Failed to prepare email check: ' . $conn->error);
        $logBlockedAttempt('Database error during email check');
        header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
        exit();
    }
    
    $q1->bind_param("s", $email);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $q1->close();
            $q1 = $conn->prepare("SELECT id FROM usersff WHERE email = ? LIMIT 1");
            if (!$q1) {
                error_log('register_action.php: Failed to prepare email check: ' . $conn->error);
                $logBlockedAttempt('Database error during email check');
                header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
                exit();
            }
            $q1->bind_param("s", $email);
        }
        $executeSuccess = $q1->execute();
        if ($executeSuccess) break;
        if ($q1->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        error_log('register_action.php: Failed to execute email check: ' . $q1->error);
        $q1->close();
        $logBlockedAttempt('Database error during email check execution');
        header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
        exit();
    }
    
    $result1 = $q1->get_result();
    if ($result1 && $result1->num_rows > 0) {
        $q1->close();
        $logBlockedAttempt('Email already registered');
        header('Location: auth_form.php?reg_error=' . urlencode('Этот Email уже зарегистрирован. Пожалуйста, используйте другой email или войдите в систему.'));
        exit();
    }
    $q1->close();

    // Check if phone already registered
    $q2 = $conn->prepare("SELECT id FROM usersff WHERE phone = ? LIMIT 1");
    if (!$q2) {
        error_log('register_action.php: Failed to prepare phone check: ' . $conn->error);
        $logBlockedAttempt('Database error during phone check');
        header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
        exit();
    }
    
    $q2->bind_param("s", $phone);
    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $q2->close();
            $q2 = $conn->prepare("SELECT id FROM usersff WHERE phone = ? LIMIT 1");
            if (!$q2) {
                error_log('register_action.php: Failed to prepare phone check: ' . $conn->error);
                $logBlockedAttempt('Database error during phone check');
                header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
                exit();
            }
            $q2->bind_param("s", $phone);
        }
        $executeSuccess = $q2->execute();
        if ($executeSuccess) break;
        if ($q2->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        error_log('register_action.php: Failed to execute phone check: ' . $q2->error);
        $q2->close();
        $logBlockedAttempt('Database error during phone check execution');
        header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
        exit();
    }
    
    $result2 = $q2->get_result();
    if ($result2 && $result2->num_rows > 0) {
        $q2->close();
        $logBlockedAttempt('Phone already registered');
        header('Location: auth_form.php?reg_error=' . urlencode('Этот телефон уже зарегистрирован. Пожалуйста, используйте другой номер или войдите в систему.'));
        exit();
    }
    $q2->close();

    // Hash password for storage
    $hashed = password_hash($password, PASSWORD_DEFAULT);

    // Generate verification token for email
    $token    = bin2hex(random_bytes(16));
    $verified = 0;

    // Insert new user into database (with verification token)
    $ins = $conn->prepare("INSERT INTO usersff 
        (email, phone, password, role, first_name, last_name, middle_name, company_name, store_name, verify_token, is_verified) 
        VALUES (?, ?, ?, 'client', ?, ?, ?, ?, ?, ?, ?)");
    if (!$ins) {
        error_log('register_action.php: Failed to prepare INSERT: ' . $conn->error);
        $logBlockedAttempt('Database error during user creation');
        header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
        exit();
    }
    
    $ins->bind_param("sssssssssi", 
        $email, $phone, $hashed, 
        $first_name, $last_name, $middle_name, $company_name, $store_name, 
        $token, $verified
    );

    // Обработка ошибки 1615
    $maxAttempts = 3;
    $executeSuccess = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            $ins->close();
            $ins = $conn->prepare("INSERT INTO usersff 
                (email, phone, password, role, first_name, last_name, middle_name, company_name, store_name, verify_token, is_verified) 
                VALUES (?, ?, ?, 'client', ?, ?, ?, ?, ?, ?, ?)");
            if (!$ins) {
                error_log('register_action.php: Failed to prepare INSERT: ' . $conn->error);
                $logBlockedAttempt('Database error during user creation');
                header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
                exit();
            }
            $ins->bind_param("sssssssssi", 
                $email, $phone, $hashed, 
                $first_name, $last_name, $middle_name, $company_name, $store_name, 
                $token, $verified
            );
        }
        $executeSuccess = $ins->execute();
        if ($executeSuccess) break;
        if ($ins->errno == 1615 && $attempt < $maxAttempts - 1) continue;
        // Другая ошибка или последняя попытка
        error_log('register_action.php: Failed to execute INSERT: ' . $ins->error);
        $ins->close();
        $logBlockedAttempt('Database error during user creation execution');
        header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
        exit();
    }

    if ($executeSuccess) {
        $userId = $ins->insert_id;
        
        // Log successful registration to attacker tracker
        error_log("REGISTRATION SUCCESS: IP=$clientIp, Email=$email, Phone=$phone, UserID=$userId");
        
        // Log successful registration to attacker tracker
        $logData['is_blocked'] = 0;
        $attackerTracker->logAttempt($logData);
        
        // Send verification email to user
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'];
        $link   = $scheme . '://' . $host . '/verify_email.php?token=' . urlencode($token);
        $to        = $email;
        $subject   = 'FFIDEAL.RU - Подтверждение регистрации';
        $fullName  = trim($first_name . ' ' . $last_name);
        $greeting  = $fullName !== '' ? "Здравствуйте, $fullName!" : 'Здравствуйте!';
        $message   = ff_render_email_template(
            $subject,
            [
                $greeting,
                'Для завершения регистрации перейдите по ссылке ниже и подтвердите свой аккаунт.',
                'Если вы не регистрировались на FFIDEAL.RU, просто проигнорируйте это письмо.'
            ],
            $link,
            'Подтвердить регистрацию'
        );
        $headers  = "From: FFIDEAL Авторизация <verify@ffideal.ru>\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        mail($to, $subject, $message, $headers);

        // Redirect to form with success message (to prevent bot from knowing it was detected)
        $ins->close();
        header('Location: auth_form.php?success=' . urlencode('Вы успешно зарегистрированы. Проверьте почту для подтверждения.'));
        exit();
    } else {
        // Log registration error to attacker tracker
        error_log("REGISTRATION ERROR: IP=$clientIp, Email=$email, Error: " . $ins->error);
        
        // Log registration error to attacker tracker
        $logData['is_blocked'] = 1;
        $logData['block_reason'] = 'Database error: ' . $ins->error;
        $attackerTracker->logAttempt($logData);
        
        $ins->close();
        header('Location: auth_form.php?reg_error=' . urlencode('Ошибка регистрации. Пожалуйста, попробуйте снова.'));
        exit();
    }
} else {
    header('Location: auth_form.php');
    exit();
}
?>
