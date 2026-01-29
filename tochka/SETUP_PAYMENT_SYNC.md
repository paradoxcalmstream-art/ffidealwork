# Настройка автоматической синхронизации статусов оплаты Точка Банк

Эта инструкция описывает, как настроить автоматическое обновление статуса `payment_status` в таблице `orders` на основе реальных платежей через СБП Точка Банка.

## 📋 Что уже реализовано

1. ✅ **Передача ID заказа в Точка API** - при создании платёжной ссылки ID заказа передаётся в поле `paymentLinkId`
2. ✅ **Получение списка операций** - функция `tochka_get_payment_operation_list()` в `tochka_api.php`
3. ✅ **Ручная синхронизация** - админ может вручную синхронизировать через `admin/sync_payments.php`
4. ✅ **Столбец payment_status** - добавлен в таблицу `orders` (значения: "не оплачен", "оплачен")

## 🚀 Новые компоненты

### 1. Webhook endpoint (`tochka/webhook.php`)

**Назначение**: Получает уведомления от Точка Банка об изменении статуса платежа и автоматически обновляет `payment_status`.

**URL для настройки в личном кабинете Точка Банка**:
```
https://ваш-домен.ru/tochka/webhook.php
```

**Лог файл**: `logs/tochka_webhook.log`

### 2. Cron скрипт (`tochka/cron_sync_payments.php`)

**Назначение**: Периодическая синхронизация статусов оплаты (на случай, если webhook не сработал или был недоступен).

**Рекомендуемая частота**: каждые 10-15 минут

**Пример настройки cron**:
```bash
# Каждые 10 минут
*/10 * * * * php /var/www/html/tochka/cron_sync_payments.php >> /var/www/html/logs/cron_sync.log 2>&1

# Каждые 15 минут
*/15 * * * * php /var/www/html/tochka/cron_sync_payments.php

# Для Windows Task Scheduler:
# Запускать каждые 10 минут
# Действие: Запустить программу
# Программа: C:\php\php.exe
# Аргументы: C:\WorkVerse\git\FFIDEAL\tochka\cron_sync_payments.php
```

**Лог файл**: `logs/tochka_cron.log`

### 3. API проверки статуса (`api/check_order_payment_status.php`)

**Назначение**: Позволяет клиенту проверить актуальный статус оплаты своего заказа.

**Использование**:
```javascript
// Проверка статуса из базы
fetch('/api/check_order_payment_status.php?order_id=123')
  .then(r => r.json())
  .then(data => {
    console.log('Статус оплаты:', data.payment_status);
  });

// Принудительная проверка через Точка API
fetch('/api/check_order_payment_status.php?order_id=123&refresh=1')
  .then(r => r.json())
  .then(data => {
    console.log('Актуальный статус:', data.payment_status);
  });
```

## 📝 Инструкция по настройке

### Шаг 1: Проверка базы данных

Убедитесь, что миграция выполнена:
```sql
-- Проверка наличия столбца payment_status
SHOW COLUMNS FROM orders LIKE 'payment_status';

-- Если столбец отсутствует, выполните:
-- source sql/add_payment_status_to_orders.sql
```

### Шаг 2: Создание директории для логов

```bash
mkdir -p logs
chmod 755 logs
touch logs/tochka_webhook.log
touch logs/tochka_cron.log
chmod 644 logs/tochka_webhook.log
chmod 644 logs/tochka_cron.log
```

### Шаг 3: Настройка webhook в личном кабинете Точка Банка

1. Войдите в личный кабинет Точка Банка
2. Перейдите в раздел "API" или "Настройки интеграции"
3. Найдите раздел "Webhook URL" или "URL для уведомлений"
4. Укажите URL: `https://ваш-домен.ru/tochka/webhook.php`
5. Сохраните настройки

**⚠️ Важно**:
- URL должен быть доступен через HTTPS
- Проверьте, что файл доступен извне (можно протестировать через Postman)
- Точка Банк может потребовать белый IP-адрес для webhook

### Шаг 4: Настройка cron задачи

**Для Linux/Unix серверов**:
```bash
# Редактируем crontab
crontab -e

# Добавляем строку (замените путь на свой):
*/10 * * * * /usr/bin/php /var/www/html/tochka/cron_sync_payments.php >> /var/www/html/logs/cron_sync.log 2>&1
```

**Для Windows серверов**:
1. Откройте "Планировщик заданий" (Task Scheduler)
2. Создайте новое задание
3. Триггер: Повторять каждые 10 минут
4. Действие: Запустить программу
   - Программа: `C:\php\php.exe`
   - Аргументы: `C:\путь\к\проекту\tochka\cron_sync_payments.php`

### Шаг 5: Тестирование

#### 5.1 Тестирование webhook

```bash
# Отправьте тестовый запрос
curl -X POST https://ваш-домен.ru/tochka/webhook.php \
  -H "Content-Type: application/json" \
  -d '{
    "Data": {
      "paymentLinkId": "123",
      "status": "APPROVED",
      "operationId": "test-operation-001"
    }
  }'

# Проверьте лог
tail -f logs/tochka_webhook.log
```

#### 5.2 Тестирование cron

```bash
# Запустите вручную
php tochka/cron_sync_payments.php

# Проверьте вывод и логи
cat logs/tochka_cron.log
```

#### 5.3 Тестирование API проверки

```bash
# Проверка статуса заказа
curl "https://ваш-домен.ru/api/check_order_payment_status.php?order_id=123" \
  -H "Cookie: PHPSESSID=ваш-session-id"
```

### Шаг 6: Интеграция в клиентскую часть

Добавьте в интерфейс клиента кнопку проверки статуса оплаты:

```javascript
// Пример кода для добавления в клиентский интерфейс
function checkPaymentStatus(orderId) {
  fetch(`/api/check_order_payment_status.php?order_id=${orderId}&refresh=1`)
    .then(response => response.json())
    .then(data => {
      if (data.success && data.payment_status === 'оплачен') {
        // Обновите UI, покажите что заказ оплачен
        alert('Заказ успешно оплачен!');
        location.reload(); // Или обновите статус на странице
      } else {
        alert('Платёж ещё не поступил. Пожалуйста, попробуйте позже.');
      }
    });
}
```

## 🔍 Мониторинг и отладка

### Просмотр логов

```bash
# Логи webhook
tail -f logs/tochka_webhook.log

# Логи cron
tail -f logs/tochka_cron.log

# Логи основного API
tail -f logs/payments_debug.log
```

### Проверка последних синхронизаций

```sql
-- Заказы со статусом "оплачен" за последние 24 часа
SELECT order_id, payment_status, order_date
FROM orders
WHERE payment_status = 'оплачен'
  AND order_date >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
ORDER BY order_date DESC;

-- Статистика по статусам оплаты
SELECT payment_status, COUNT(*) as count
FROM orders
GROUP BY payment_status;
```

### Ручная синхронизация через админку

Используйте страницу `admin/sync_payments.php` для ручного запуска синхронизации:
```
https://ваш-домен.ru/admin/sync_payments.php
```

## 🛡️ Безопасность

### Для webhook endpoint

Рекомендуется добавить проверку IP-адреса отправителя:

```php
// В начале tochka/webhook.php
$allowedIPs = [
    '185.xxx.xxx.xxx', // IP адрес Точка Банка
    // Добавьте все IP адреса из документации Точки
];

$clientIP = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($clientIP, $allowedIPs)) {
    webhook_log('Отклонён запрос с неизвестного IP', ['ip' => $clientIP]);
    http_response_code(403);
    exit;
}
```

### Для cron скрипта

Убедитесь, что файл недоступен через веб:
```apache
# В .htaccess
<Files "cron_sync_payments.php">
    Require all denied
</Files>
```

## 📊 Статусы платежей Точка Банка

- **CREATED** - платёж создан, ожидает оплаты
- **APPROVED** - платёж успешно оплачен ✅
- **EXPIRED** - истёк срок действия платёжной ссылки
- **ON-REFUND** - в процессе возврата
- **REFUNDED** - возврат выполнен

Только статус **APPROVED** меняет `payment_status` на "оплачен".

## ❓ Часто задаваемые вопросы

**Q: Как часто должна запускаться cron задача?**
A: Рекомендуется каждые 10-15 минут. Чаще не имеет смысла, так как webhook обрабатывает платежи мгновенно.

**Q: Что делать, если webhook не работает?**
A: Cron задача - это резервный механизм. Она синхронизирует все платежи за последние 24 часа, даже если webhook не сработал.

**Q: Можно ли проверять статус чаще через API?**
A: Да, но это создаст дополнительную нагрузку на API Точки. Рекомендуется использовать параметр `refresh=1` только по требованию пользователя.

**Q: Как узнать, работает ли webhook?**
A: Проверьте лог файл `logs/tochka_webhook.log`. После каждого платежа там должна быть запись.

## 📞 Поддержка

При возникновении проблем:
1. Проверьте логи (`logs/tochka_webhook.log`, `logs/tochka_cron.log`)
2. Убедитесь, что API ключ и настройки Точки корректны
3. Протестируйте ручную синхронизацию через `admin/sync_payments.php`
4. Проверьте, что paymentLinkId корректно передаётся при создании платежа
