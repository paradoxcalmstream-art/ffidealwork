# Инструкция по установке интеграции Точка Банк СБП

## ✅ Статус реализации

Все файлы созданы и готовы к работе!

## 📋 Что было сделано

### 1. ✅ Обновлен `tochka_api.php`
- Добавлен параметр `$paymentLinkId` в функцию `generate_acquiring_payment_with_receipt()`
- ID заказа передается в API Точка Банк при создании платежной ссылки

### 2. ✅ Обновлен `log_data.php`
- При создании платежной ссылки для СБП передается ID заказа
- Строка 758: `generate_acquiring_payment_with_receipt($payment, $externalId, $successUrl, $failUrl, (string)$orderId)`

### 3. ✅ Создан скрипт синхронизации `tochka/sync_tochka_payments_to_orders.php`
- Получает список операций со статусом `APPROVED` из API Точка
- Обновляет `payment_status = 'оплачен'` в таблице `orders`
- Поддерживает fallback: если `paymentLinkId` не найден, извлекает ID из поля `purpose`

### 4. ✅ Создана SQL миграция `sql/add_payment_status_to_orders.sql`
- Добавляет колонку `payment_status` в таблицу `orders`
- Значение по умолчанию: `'не оплачен'`

### 5. ✅ Создана админская страница `admin/sync_payments.php`
- Удобный UI для запуска синхронизации
- Выбор периода для проверки платежей
- Отображение результатов синхронизации

## 🚀 Установка (3 шага)

### Шаг 1: Выполните миграцию БД

Зайдите в phpMyAdmin или консоль MySQL и выполните:

```sql
ALTER TABLE `orders`
ADD COLUMN `payment_status` VARCHAR(50) DEFAULT 'не оплачен'
COMMENT 'Статус оплаты заказа' AFTER `status`;
```

Или запустите файл:
```bash
mysql -u ваш_пользователь -p ваша_база_данных < sql/add_payment_status_to_orders.sql
```

### Шаг 2: Проверьте настройки Точка API

Убедитесь, что в таблице `settings` заполнены параметры:
- `tochka_api_key`
- `tochka_customer_code`
- `tochka_acquiring_merchant_id`
- `tochka_sbp_enabled` = `1`

### Шаг 3: Запустите тестовую синхронизацию

Перейдите на страницу:
```
https://ffideal.ru/admin/sync_payments.php
```

Выберите период и нажмите "Синхронизировать".

## 🔄 Как это работает

### 1. Создание заказа
```
Клиент создает заказ → log_data.php создает платежную ссылку →
Передает order_id в поле paymentLinkId → Точка Банк получает ID заказа
```

### 2. Оплата
```
Клиент оплачивает через СБП → Точка Банк меняет статус на APPROVED
```

### 3. Синхронизация
```
Админ запускает синхронизацию → Скрипт получает список APPROVED операций →
Находит paymentLinkId (ID заказа) → Обновляет payment_status = 'оплачен'
```

## 📊 Пример ответа синхронизации

```json
{
  "success": true,
  "updated_orders": 3,
  "updated_order_ids": [123, 124, 125],
  "total_operations": 5,
  "skipped": [
    {
      "operationId": "xxx",
      "reason": "paymentLinkId не найден"
    }
  ],
  "message": "Обновлено заказов: 3 из 5 операций"
}
```

## 🔧 Автоматизация (опционально)

### Вариант А: Cron (каждые 30 минут)

Добавьте в crontab:
```bash
*/30 * * * * curl "https://ffideal.ru/tochka/sync_tochka_payments_to_orders.php?fromDate=$(date -d '3 days ago' +\%Y-\%m-\%d)&toDate=$(date +\%Y-\%m-\%d)"
```

### Вариант Б: Webhook (рекомендуется)

Настройте webhook в личном кабинете Точка Банк на событие `acquiringInternetPayment`.
При получении уведомления о статусе `APPROVED` вызывайте скрипт синхронизации.

## 🐛 Отладка

### Если синхронизация не работает:

1. **Проверьте логи Точка API**:
   ```
   logs/payments_debug.log
   ```

2. **Проверьте структуру ответа API** (тестовый скрипт):
   ```
   https://ffideal.ru/tochka/test_api_response.php
   ```

3. **Проверьте, что колонка существует**:
   ```sql
   SHOW COLUMNS FROM orders LIKE 'payment_status';
   ```

4. **Проверьте права доступа**:
   - Убедитесь, что у вас роль `admin`

## 📁 Измененные файлы

1. `tochka_api.php` - добавлен параметр `paymentLinkId`
2. `log_data.php` - передача ID заказа при создании ссылки
3. `sql/add_payment_status_to_orders.sql` - миграция БД (новый)
4. `tochka/sync_tochka_payments_to_orders.php` - скрипт синхронизации (новый)
5. `admin/sync_payments.php` - админская страница (новая)

## ✅ Чек-лист установки

- [ ] Миграция БД выполнена
- [ ] Колонка `payment_status` существует
- [ ] Настройки Точка API проверены
- [ ] Создан тестовый заказ с оплатой СБП
- [ ] Запущена синхронизация через админку
- [ ] Статус в БД обновился на "оплачен"
- [ ] (Опционально) Настроен cron или webhook

## 🎯 Готово!

После выполнения этих шагов система будет автоматически синхронизировать статусы оплаты из Точка Банк в вашу БД.
