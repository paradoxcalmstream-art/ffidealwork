<?php
// tochka_api.php
// Вспомогательная функция для генерации QR-кода и ссылки оплаты через API банка Точка (СБП).

function tochka_log(string $msg, array $ctx = []): void
{
    $logFile = __DIR__ . '/logs/payments_debug.log';
    $time = date('Y-m-d H:i:s');
    $encoded = json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    file_put_contents($logFile, "[$time] $msg | $encoded\n", FILE_APPEND);
}

require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/payment_methods.php';

if (!function_exists('getSettingValue')) {
    /**
     * Получить значение настройки по ключу.
     */
    function getSettingValue(mysqli $conn, string $name): string
    {
        $value = '';
        $query = 'SELECT `value` FROM `settings` WHERE `name` = ? LIMIT 1';

        if ($stmt = $conn->prepare($query)) {
            $stmt->bind_param('s', $name);

            if ($stmt->execute()) {
                $stmt->bind_result($value);

                if (!$stmt->fetch()) {
                    $value = '';
                }
            }

            $stmt->close();
        }

        return $value;
    }
}

/**
 * Генерирует оплату через СБП в банке Точка.
 *
 * @param float|int  $amount      Сумма в рублях.
 * @param string     $externalId  Уникальный идентификатор платежа/счета.
 * @param int|null   $cityId      ID города для проверки разрешения СБП.
 *
 * @return array{qr_base64:string,pay_url:string,transaction_id:string}
 *
 * @throws Exception
 */
function generate_sbp_payment($amount, $externalId, ?int $cityId = null)
{
    global $conn;

    if (!$conn) {
        throw new Exception('Нет подключения к базе данных');
    }

    if (!payment_methods_is_sbp_allowed_for_city($conn, $cityId) || !payment_methods_is_sbp_globally_enabled($conn)) {
        throw new Exception('Оплата через СБП недоступна для выбранного города');
    }

    $requiredSettings = [
        'tochka_api_key',
        'tochka_sbp_enabled',
        'tochka_merchant_id',
        'tochka_account_id',
    ];

    $placeholders = implode(',', array_fill(0, count($requiredSettings), '?'));
    $types = str_repeat('s', count($requiredSettings));

    $stmt = $conn->prepare("SELECT name, value FROM settings WHERE name IN ($placeholders)");
    if (!$stmt) {
        throw new Exception('Не удалось подготовить запрос настроек: ' . $conn->error);
    }

    $stmt->bind_param($types, ...$requiredSettings);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new Exception('Не удалось загрузить настройки: ' . $stmt->error);
    }

    $result = $stmt->get_result();
    $settings = [];
    while ($row = $result->fetch_assoc()) {
        $settings[$row['name']] = $row['value'];
    }
    $stmt->close();

    if (empty($settings['tochka_sbp_enabled'])) {
        throw new Exception('Оплата через СБП отключена в настройках');
    }

    $apiKey = trim($settings['tochka_api_key'] ?? '');
    $merchantId = trim($settings['tochka_merchant_id'] ?? '');
    $accountId = trim($settings['tochka_account_id'] ?? '');

    if ($apiKey === '' || $merchantId === '' || $accountId === '') {
        throw new Exception('Отсутствуют параметры API Точка (ключ, merchantId или accountId)');
    }

    $amountKopecks = (int)round(floatval($amount) * 100);
    if ($amountKopecks <= 0) {
        throw new Exception('Сумма платежа должна быть больше 0');
    }

    $payload = json_encode([
        'Data' => [
            'amount'         => $amountKopecks,
            'currency'       => 'RUB',
            'paymentPurpose' => $externalId,
            'qrcType'        => '02',
            'imageParams'    => [
                'width'     => 300,
                'height'    => 300,
                'mediaType' => 'image/png',
            ],
        ],
    ], JSON_UNESCAPED_UNICODE);

    if (strpos($accountId, '/') === false) {
        $accountId .= '/044525104';
    }

    $endpoint = sprintf(
        'https://enter.tochka.com/uapi/sbp/v1.0/qr-code/merchant/%s/%s',
        rawurlencode($merchantId),
        rawurlencode($accountId)
    );

    $curl = curl_init($endpoint);
    if ($curl === false) {
        throw new Exception('Не удалось инициализировать запрос к Tochka API');
    }

    $headers = [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
        'Accept: application/json',
    ];

    curl_setopt_array($curl, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_TIMEOUT        => 20,
    ]);

    $responseBody = curl_exec($curl);
    if ($responseBody === false) {
        $error = curl_error($curl);
        curl_close($curl);
        throw new Exception('Ошибка запроса к Tochka API: ' . $error);
    }

    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    $responseData = json_decode($responseBody, true);
    if (!is_array($responseData)) {
        throw new Exception('Некорректный ответ Tochka API: не удалось разобрать JSON');
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        $errorMessage = $responseData['message'] ?? $responseData['error_description'] ?? 'Неизвестная ошибка';
        throw new Exception('Tochka API вернул ошибку: ' . $errorMessage);
    }

    $qrBase64 = (string)($responseData['image']['payload'] ?? $responseData['qr_base64'] ?? '');
    $payUrl = (string)($responseData['payload'] ?? $responseData['pay_url'] ?? '');
    $transactionId = (string)($responseData['transactionId'] ?? $responseData['transaction_id'] ?? '');

    if ($qrBase64 === '' || $payUrl === '') {
        throw new Exception('В ответе Tochka API отсутствуют данные QR или ссылки оплаты');
    }

    return [
        'qr_base64'      => $qrBase64,
        'pay_url'        => $payUrl,
        'transaction_id' => $transactionId,
    ];
}

/**
 * Создать платёжную ссылку с чеком через интернет‑эквайринг банка Точка.
 *
 * @param float       $amount        Сумма в рублях (с точкой в виде строки, например "1234.00").
 * @param string      $purpose       Назначение платежа (например, номер заказа).
 * @param string      $successUrl    URL, куда перенаправить клиента при успешной оплате.
 * @param string      $failUrl       URL, куда перенаправить клиента при неуспешной оплате.
 * @param string|null $paymentLinkId ID заказа для отслеживания статуса оплаты (опционально).
 * @param int|null    $cityId        ID города для проверки разрешения СБП.
 *
 * @return array{payment_link:string}
 *
 * @throws Exception
 */
function generate_acquiring_payment_with_receipt(float $amount, string $purpose, string $successUrl, string $failUrl, ?string $paymentLinkId = null, ?int $cityId = null): array
{
    global $conn;

    if (!$conn) {
        throw new Exception('Нет подключения к базе данных');
    }

    $enabled = getSettingValue($conn, 'tochka_sbp_enabled');
    $apiKey = getSettingValue($conn, 'tochka_api_key');
    $customerCode = getSettingValue($conn, 'tochka_customer_code');
    $acquiringMerchantId = getSettingValue($conn, 'tochka_acquiring_merchant_id');
    $taxSystemCode = getSettingValue($conn, 'tochka_tax_system_code');
    $clientName = getSettingValue($conn, 'tochka_receipt_client_name');
    $clientEmail = getSettingValue($conn, 'tochka_receipt_client_email');
    $clientPhone = getSettingValue($conn, 'tochka_receipt_client_phone');

    if ((int)$enabled !== 1) {
        throw new Exception('Интернет-эквайринг Точки отключён');
    }

    if (!payment_methods_is_sbp_allowed_for_city($conn, $cityId)) {
        throw new Exception('Оплата через СБП недоступна для выбранного города');
    }

    if ($apiKey === '' || $customerCode === '' || $acquiringMerchantId === '') {
        throw new Exception('Не настроены параметры эквайринга (API ключ, customerCode, acquiring merchantId)');
    }

    if (!ctype_digit($acquiringMerchantId) || strlen($acquiringMerchantId) !== 15) {
        $msg = 'merchantId должен содержать 15 цифр (эквайринговый ID из Get Retailers)';
        tochka_log('Tochka payments_with_receipt: неверный merchantId', ['merchantId' => $acquiringMerchantId]);
        throw new Exception($msg);
    }

    $normalizedAmount = round(floatval($amount), 2);
    $itemName = $purpose !== '' ? $purpose : 'Оплата заказа';
    $taxSystemValue = $taxSystemCode !== '' ? $taxSystemCode : 'osn';
    $clientPhoneValue = $clientPhone !== '' ? $clientPhone : '79000000000';
    $clientNameValue = $clientName !== '' ? $clientName : 'Клиент';
    $clientEmailValue = $clientEmail !== '' ? $clientEmail : 'client@ffideal.ru';

    $requestData = [
        'Data' => [
            'customerCode'     => $customerCode,
            'amount'           => $normalizedAmount,
            'currency'         => 'RUB',
            'paymentMode'      => ['sbp'],
            'purpose'          => $itemName,
            'merchantId'       => $acquiringMerchantId,
            'redirectUrl'      => $successUrl,
            'failRedirectUrl'  => $failUrl,
            'preAuthorization' => false,
            'ttl'              => 600,
            'taxSystemCode'    => $taxSystemValue,
            'Client'           => [
                'name'  => $clientNameValue,
                'email' => $clientEmailValue,
                'phone' => $clientPhoneValue,
            ],
            'Items' => [[
                'vatType'       => 'none',
                'name'          => $itemName,
                'amount'        => $normalizedAmount,
                'quantity'      => 1,
                'paymentMethod' => 'full_payment',
                'paymentObject' => 'service',
                'measure'       => 'шт.',
            ]],
        ],
    ];

    // Добавляем paymentLinkId, если передан (для отслеживания статуса оплаты)
    if ($paymentLinkId !== null && $paymentLinkId !== '') {
        $requestData['Data']['paymentLinkId'] = (string)$paymentLinkId;
    }

    $endpoint = 'https://enter.tochka.com/uapi/acquiring/v1.0/payments_with_receipt';
    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey,
        'Accept: application/json',
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($requestData));

    $response = curl_exec($ch);
    $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $result = json_decode((string)$response, true);
    $paymentLink = is_array($result)
        ? ($result['Data']['paymentLink'] ?? $result['Data']['payUrl'] ?? $result['Data']['redirectUrl'] ?? '')
        : '';

    $logPayload = [
        'endpoint' => $endpoint,
        'http_code' => $statusCode,
        'curl_error' => $curlError,
        'request' => $requestData,
        'response' => $result ?: $response,
    ];

    if ($statusCode < 200 || $statusCode >= 300 || $paymentLink === '') {
        $msg = $result['error_description'] ?? ($result['message'] ?? 'Неизвестная ошибка');
        tochka_log('Tochka payments_with_receipt: ошибка', $logPayload);
        throw new Exception('Ошибка Точка API: ' . $msg);
    }

    $logPayload['payment_link'] = $paymentLink;
    tochka_log('Tochka payments_with_receipt: успех', $logPayload);

    return ['payment_link' => $paymentLink];
}

/**
 * Получить список операций по платёжным ссылкам (интернет‑эквайринг Точка).
 *
 * Обёртка над методом:
 *   GET https://enter.tochka.com/uapi/acquiring/v1.0/payments
 *
 * @param string|null $fromDate Начало периода (YYYY-MM-DD)
 * @param string|null $toDate   Конец периода (YYYY-MM-DD)
 * @param string|null $status   Статус операции (CREATED, APPROVED, ON-REFUND, REFUNDED, EXPIRED)
 * @param int|null    $page     Номер страницы (>=1)
 * @param int|null    $perPage  Кол-во записей на странице (по умолчанию у Точки 1000)
 *
 * @return array Декодированный JSON-ответ Точки
 *
 * @throws Exception
 */
function tochka_get_payment_operation_list(
    ?string $fromDate = null,
    ?string $toDate = null,
    ?string $status = null,
    ?int $page = null,
    ?int $perPage = null
): array {
    global $conn;

    if (!$conn) {
        throw new Exception('Нет подключения к базе данных');
    }

    $apiKey       = trim(getSettingValue($conn, 'tochka_api_key'));
    $customerCode = trim(getSettingValue($conn, 'tochka_customer_code'));

    if ($apiKey === '' || $customerCode === '') {
        throw new Exception('Не настроены параметры Точка API (API‑ключ или customerCode)');
    }

    $params = [
        'customerCode' => $customerCode,
    ];

    if ($fromDate !== null && $fromDate !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $fromDate);
        if (!$d || $d->format('Y-m-d') !== $fromDate) {
            throw new Exception('fromDate должен быть в формате YYYY-MM-DD');
        }
        $params['fromDate'] = $fromDate;
    }

    if ($toDate !== null && $toDate !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $toDate);
        if (!$d || $d->format('Y-m-d') !== $toDate) {
            throw new Exception('toDate должен быть в формате YYYY-MM-DD');
        }
        $params['toDate'] = $toDate;
    }

    if ($status !== null && $status !== '') {
        $allowedStatuses = ['CREATED', 'APPROVED', 'ON-REFUND', 'REFUNDED', 'EXPIRED'];
        if (!in_array($status, $allowedStatuses, true)) {
            throw new Exception('Неверный статус операции: ' . $status);
        }
        $params['status'] = $status;
    }

    if ($page !== null && $page > 0) {
        $params['page'] = $page;
    }

    if ($perPage !== null && $perPage > 0) {
        $params['perPage'] = $perPage;
    }

    $endpoint = 'https://enter.tochka.com/uapi/acquiring/v1.0/payments';
    $url      = $endpoint . '?' . http_build_query($params);

    $headers = [
        'Accept: application/json',
        'Authorization: Bearer ' . $apiKey,
    ];

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 20,
    ]);

    $responseBody = curl_exec($curl);
    $curlError    = curl_error($curl);
    $statusCode   = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($responseBody === false) {
        tochka_log('Tochka get_payment_operation_list: curl error', [
            'endpoint' => $url,
            'error'    => $curlError,
        ]);
        throw new Exception('Ошибка запроса к Точка API: ' . $curlError);
    }

    $decoded = json_decode($responseBody, true);
    if (!is_array($decoded)) {
        tochka_log('Tochka get_payment_operation_list: bad JSON', [
            'endpoint'  => $url,
            'http_code' => $statusCode,
            'raw'       => $responseBody,
        ]);
        throw new Exception('Некорректный JSON‑ответ Точка API');
    }

    if ($statusCode < 200 || $statusCode >= 300) {
        $msg = $decoded['message'] ?? ('HTTP ' . $statusCode);
        tochka_log('Tochka get_payment_operation_list: api error', [
            'endpoint'  => $url,
            'http_code' => $statusCode,
            'response'  => $decoded,
        ]);
        throw new Exception('Ошибка Точка API: ' . $msg);
    }

    tochka_log('Tochka get_payment_operation_list: success', [
        'endpoint'  => $url,
        'http_code' => $statusCode,
    ]);

    return $decoded;
}
