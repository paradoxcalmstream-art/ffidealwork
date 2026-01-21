# Полный обзор таблиц MySQL

Документ описывает все используемые таблицы, их ключевые поля, индексы и бизнес-процессы. Разделы сгруппированы по доменам: пользователи, водители, расписания и маршруты, заказы, справочники, логирование.

## Пользователи и аутентификация

### `usersff`
- Содержит учетные записи клиентов, администраторов, менеджеров и водителей.
- Минимальный набор полей: `id`, `email`, `phone`, `first_name`, `last_name`, `role`, отметки входов (`last_login`), опциональные `password`/`password_hash`, `remember_token`, `token_expiry`, коды подтверждения регистрации и восстановления пароля. Дата регистрации определяется по первой найденной колонке из набора `created_at`/`registration_date`/`reg_date`/`created`/`dt_create`.
- Аккаунты водителей связываются с таблицей `drivers` по `telegram_id` или по совпадению ФИО/телефона и используют ту же нормализацию, что и карточки водителей.
- Запросы менеджеров и администраторов используют `SHOW COLUMNS`, чтобы безопасно обращаться к разным версиям схемы и не упасть, если часть столбцов отсутствует.

### `login_codes`
- Одноразовые коды входа: `user_id`, `code_hash`, `expires_at`, `used_at`, `request_ip`, `created_at`.
- Индексы ускоряют проверку активных кодов (`idx_login_codes_user_active`, `idx_login_codes_expires_at` и др.).
- Процесс: запрос `request_login_code.php` создаёт код, `verify_login_code.php` проверяет срок действия и помечает `used_at`, при необходимости записывает `remember_token` в `usersff`.

### `user_logins`
- Необязательная таблица с историей входов (`user_id`, `login_time`). Используется, если существует, для вывода последних авторизаций.

## Водители и их источники

### `drivers`
- Основной каталог водителей с полями `id`, `name`, `phone`, `car_number`, `car_brand`, `telegram_id`/`chat_id`, служебные даты создания/обновления.
- Индексируется по телефону, номеру авто и Telegram-идентификатору для устранения дубликатов.
- Используется админкой для отображения профилей и назначения рейсов.

### `telegram_drivers`
- Анкеты, собранные через Telegram-бота: `chat_id`, `driver_name`, `driver_phone`, `car_number`, `car_brand`, метаданные времени.
- Данные дополняют карточки `drivers`, если основной профиль неполон.

### `driver_registration`
- Черновики регистраций с шагом процесса (`step`) и теми же полями, что в анкете, плюс статус модерации.

### `driver_route_sequence`
- Таблица последовательностей уведомлений/команд для Telegram-бота; первичный ключ включает `chat_id`, который мигрирован в `BIGINT` для поддержки 64-битных ID.

### Привязка к рейсам
- Активные рейсы подбираются из `schedules` по `driver_name`/`driver_phone`. Для каждого водителя строится список `current_routes`, чтобы показать закреплённые отправления.

## Расписания, города и маршруты

### `schedules`
- Основные поля: `id`, `city`, `warehouses` (CSV-список), даты `accept_date`/`acceptance_end`/`delivery_date`, `timeslot`, `marketplace`, `car_number`, `car_brand`, `driver_name`, `driver_phone`, `status`, `route_id`, `archived`, технические даты.
- Индексы: по датам, статусам и `route_id` (`idx_schedules_route_id`).
- Статусы включают «Приём заявок», «Товар отправлен», «Завершено» и другие активные значения, используемые для фильтрации.
- Сценарии: чтение в `get_schedules.php`, импорт через `import_schedule_csv.php` + `import_schedule_confirm.php`, автопривязка к маршрутам (`driver_route_assignment_calculate`).

### `cities` и `city_aliases`
- `cities` — справочник городов (`id`, `name`).
- `city_aliases` — алиасы (`city_id`, `alias`) для подстановки при импорте расписаний.

### `routes`
- Агрегация расписаний по хабу: `id`, `hub_id`, `departure_date`, `status`, `driver_id`, `warehouse_signature`, `warehouse_label`, `total_schedules`, `created_at`, `updated_at`.
- Уникальность по (`hub_id`, `departure_date`, `warehouse_signature`). Индексы для статуса и водителя. FK на `drivers.id`.

### `route_segments`
- Дочерние записи для расписаний в маршруте: `id`, `route_id`, `schedule_id`, `offset_days`, `planned_date`, `position`, `status`, метки времени. Уникальный ключ по `schedule_id`, FK на `routes` и `schedules`.

### `hub_city_relations`
- Связывает города-хабы с городами-фидерами: `hub_city_id`, `feeder_city_id`, `offset_days` плюс уникальный ключ на пару городов. Используется при расчёте маршрутов и смещений дат.

## Заказы и приёмка

### `orders`
- Основные поля: `order_id`, `order_date`, `company_name`, `store_name`, `user_id`, `shipment_type`, `status`, `comment`, `packaging_type`, `marketplace_wildberries`, `marketplace_ozon`, `schedule_id`, `route_id`, флаг `is_deleted` и дата/время логистических событий.
- Индексы по пользователю, статусу и маршруту (через `idx_orders_route_id`).
- Процессы: создание (`log_data.php`, `create_order.php`), выборки с детализированными связями (`get_orders.php`), каскадное удаление дополнительной информации в `delete_order.php`.

### `order_boxes`
- Нестандартные коробки при типе упаковки `Box`: `order_id`, размеры `box_length`/`box_width`/`box_height`, количество `box_count`.

### `order_reception_details`
- Итоги приёмки: `order_id`, `boxes`, `payment`, `discount_per_box`, `payment_type`, `packaging_type`, `warehouses`, размеры коробки (`box_length`, `box_width`, `box_height`), `pallet_data`, `photo_path`. Заполняется при создании заявки и в `confirm_reception.php`, обновляется бухгалтерией.

### `order_processing_details`
- Сведения о сортировке/упаковке: `order_id`, `manager_id`, `started_at`, `finished_at`, `is_completed`, `comment`, `photo_path`. Создаётся для заказов с типом `processing`, обновляется в процессе обработки.

### `shipments`
- Отправки/приёмка склада: `order_id`, `city`, `sender`, `direction`, `date_of_delivery`, `shipment_type`, `boxes`, `payment`, `discount_per_box`, `payment_type`, `accept_time`, `submission_date`, `comment`, `warehouses`, размеры коробки, `photo_path`.

### `order_reception_confirmations`
- QR-подтверждения выдачи: `order_id`, `qr_code`, `payment_amount`, даты генерации и использования. Создаётся вместе с заказом и проверяется при сканировании.

### `order_history`
- История статусов: `order_id`, `status_change`, `changed_by`, временные метки. Каждое ключевое действие добавляет строку.

### `pickups`
- Заявки на забор груза у клиента: `order_id`, координаты (`pickup_lat`, `pickup_lng`), контакт (`pickup_phone`, `pickup_name`), адрес и список товаров, отметки времени и статусы принятия.

### `order_photos`
- Файлы фотографий заказов: `id`, `order_id`, `file_path`, `uploaded_at`. Каскадно удаляются вместе с заказом.

## Справочники маркетплейсов и складов

### `warehouses`
- Список складов с привязкой к маркетплейсам; поле `marketplace_id` добавляется миграцией `marketplace_warehouse_migration.sql`. Используется в расписаниях (`schedules.warehouses`) и отгрузках.

### `marketplaces`
- Заполняется уникальными значениями из `schedules.marketplace`. Может использоваться для связи со складами и аналитики.

## Логирование и аудит

### `system_logs`
- Журнал системных событий и ошибок: `id`, `event`, `context`, `level`, `created_at`, `resolved_at`, `user_id` (опционально). Используется в административных разделах и в скриптах уведомлений.

### `system_log_details`
- Расширенные сведения по ошибкам: `system_log_id` (уникальный FK на `system_logs`), `error_source`, `error_context`, `remediation_hint`, `created_at`, `updated_at`, индексы по дате и источнику.

### `log_system_event.php`
- Сервисная точка для записи системных событий и рассылки админам; работает поверх таблиц логов.

