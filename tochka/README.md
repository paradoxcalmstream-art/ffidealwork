# Интеграция Точка Банк СБП - Документация

## 📋 Обзор

Система автоматической синхронизации статусов оплаты между Точка Банк и таблицей `orders`.

## 🔄 Как это работает

### 1. Создание платежной ссылки

При создании заказа через `log_data.php`:
- Генерируется платежная ссылка через API Точка Банк
- **ID заказа передается в параметре `paymentLinkId`**
- Клиент получает ссылку на оплату через СБП

```php
$sbpResult = generate_acquiring_payment_with_receipt(
    $payment,        // сумма
    $externalId,     // назначение платежа (например "sbp_xxx")
    $successUrl,     // URL успеха
    $failUrl,        // URL ошибки
    (string)$orderId // paymentLinkId - ID заказа!
);
```

### 2. Оплата клиентом

- Клиент сканирует QR-код или переходит по ссылке
- Оплачивает через СБП в своем банке
- Точка Банк получает оплату и меняет статус операции на `APPROVED`

### 3. Синхронизация статуса

Запуск синхронизации (вручную или через cron):
- Получаем список операций со статусом `APPROVED` за период
- Для каждой операции извлекаем `paymentLinkId` (ID заказа)
- Обновляем `payment_status = 'оплачен'` в таблице `orders`

## 📁 Файлы

### Основные файлы

1. **`tochka_api.php`** - API-клиент для работы с Точка Банк
   - `generate_acquiring_payment_with_receipt()` - создание платежной ссылки с чеком
   - `tochka_get_payment_operation_list()` - получение списка операций

2. **`tochka/sync_tochka_payments_to_orders.php`** - Скрипт синхронизации
   - Получает список успешных оплат
   - Обновляет статусы в БД
   - Возвращает детальный отчет

3. **`admin/sync_payments.php`** - Админская страница
   - UI для запуска синхронизации
   - Выбор периода
   - Просмотр результатов

4. **`sql/add_payment_status_to_orders.sql`** - Миграция БД
   - Добавляет колонку `payment_status` в таблицу `orders`

### Тестовые файлы

5. **`tochka/test_api_response.php`** - Тест структуры ответа API
   - Проверяет, какие поля возвращает API Точка
   - Показывает структуру операций

## 🚀 Установка

### Шаг 1: Выполните миграцию БД

```sql
-- Запустите sql/add_payment_status_to_orders.sql
ALTER TABLE `orders`
ADD COLUMN `payment_status` VARCHAR(50) DEFAULT 'не оплачен'
COMMENT 'Статус оплаты заказа' AFTER `status`;
```

### Шаг 2: Проверьте тестовым скриптом (опционально)

Запустите тест для проверки структуры ответа API:
```
https://ffideal.ru/tochka/test_api_response.php
```

Это покажет:
- Какие поля возвращает API
- Есть ли `paymentLinkId` в ответе
- Структуру операций

### Шаг 3: Настройте синхронизацию

**Вариант А: Ручная синхронизация**

Перейдите на страницу:
```
https://ffideal.ru/admin/sync_payments.php
```

**Вариант Б: Автоматическая (cron)**

Добавьте в crontab (каждые 30 минут):
```bash
*/30 * * * * curl "https://ffideal.ru/tochka/sync_tochka_payments_to_orders.php?fromDate=$(date -d '3 days ago' +\%Y-\%m-\%d)&toDate=$(date +\%Y-\%m-\%d)"
```

## ⚠️ Важная информация о paymentLinkId

### Что говорит документация Точка Банк:

Из официальной документации ([developers.tochka.com](https://developers.tochka.com/docs/tochka-api/opisanie-metodov/platyozhnye-ssylki)):

- `paymentLinkId` - **уникальный идентификатор заказа**
- Покупатель увидит его после перехода по платёжной ссылке
- Если не передать, система подставит порядковый номер созданной ссылки
- Параметр **не обязательный**, но рекомендуется для отслеживания

### Потенциальная проблема

⚠️ **ВНИМАНИЕ**: Документация API не показывает явно, возвращается ли `paymentLinkId` в методе `GET /uapi/acquiring/v1.0/payments`.

### Наше решение - Fallback механизм

Код реализован с **двойной защитой**:

1. **Сначала** пытаемся получить `paymentLinkId` из ответа API:
   ```php
   $paymentLinkId = $op['paymentLinkId'] ?? $op['PaymentLinkId'] ?? $op['payment_link_id'] ?? null;
   ```

2. **Если не найден** - извлекаем из поля `purpose` (назначение платежа):
   ```php
   if (empty($paymentLinkId) && !empty($op['purpose'])) {
       // Ищем "№123", "#123", "Заказ 123"
       if (preg_match('/[№#]\s*(\d+)/u', $op['purpose'], $m)) {
           $paymentLinkId = $m[1];
       }
   }
   ```

### Что проверить после первого запуска

После создания первого заказа с оплатой:

1. Запустите `test_api_response.php`
2. Проверьте в выводе:
   - Есть ли поле `paymentLinkId` в операциях?
   - Какое значение оно содержит?
3. Если поле **есть** - всё ОК ✅
4. Если поля **нет** - fallback через `purpose` сработает автоматически

## 📊 Структура ответа синхронизации

```json
{
  "success": true,
  "updated_orders": 5,
  "updated_order_ids": [123, 124, 125, 126, 127],
  "total_operations": 10,
  "skipped": [
    {
      "operationId": "xxx",
      "status": "APPROVED",
      "purpose": "sbp_abc123",
      "paymentLinkId": null,
      "reason": "paymentLinkId не найден ни в поле, ни в purpose",
      "available_keys": ["operationId", "status", "amount", "purpose"]
    }
  ],
  "skipped_count": 5,
  "fromDate": "2025-12-01",
  "toDate": "2025-12-04",
  "message": "Обновлено заказов: 5 из 10 операций"
}
```

## 🔍 Отладка

### Если синхронизация не работает

1. **Проверьте поле `available_keys` в пропущенных операциях**
   - Это покажет, какие поля реально возвращает API

2. **Проверьте формат `purpose`**
   - Должен содержать номер заказа: "№123" или "#123"

3. **Запустите тест API**
   ```
   https://ffideal.ru/tochka/test_api_response.php
   ```

4. **Проверьте логи**
   ```
   logs/payments_debug.log
   ```

## 📝 Источники

- [Платёжные ссылки | Точка.API](https://developers.tochka.com/docs/tochka-api/opisanie-metodov/platyozhnye-ssylki)
- [Get Payment Operation List | Точка.API](https://developers.tochka.com/docs/tochka-api/api/get-payment-operation-list-acquiring-api-version-payments-get)
- [Работа с платёжными ссылками | Точка.API](https://developers.tochka.com/docs/tochka-api/api/rabota-s-platyozhnymi-ssylkami)

## ✅ Чек-лист проверки

- [ ] Миграция БД выполнена
- [ ] Колонка `payment_status` существует в таблице `orders`
- [ ] Настройки Точка API корректны в БД (таблица `settings`)
- [ ] Тестовый заказ создан и оплачен
- [ ] Запущен `test_api_response.php` для проверки структуры
- [ ] Запущена синхронизация вручную через админку
- [ ] Проверено обновление `payment_status` в БД
- [ ] (Опционально) Настроен cron для автоматической синхронизации
