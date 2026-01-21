# Обновлённые процедуры тестирования

## Логистические хабы

1. `php tests/HubCityRelationsSchemaTest.php` — проверяет структуру миграции `sql/create_hub_city_relations_table.sql`, включая уникальный индекс и внешние ключи.
2. `php tests/SyncHubCityRelationsScriptTest.php` — валидирует загрузку данных из `config/logistics_hubs.php`, очистку само-ссылок и обновление таблицы `hub_city_relations`.
3. `php tests/HubCityRelationsEndpointTest.php` — эмулирует POST-запрос к `api/hub_city_relations.php` и подтверждает, что API отклоняет попытку добавить хаб как собственный фидер.
4. `php tests/RouteHubServiceSelfRelationFilterTest.php` — убеждается, что сервис маршрутизации подхватывает данные из таблицы и поддерживает fallback для хаба, даже если в БД временно нет записей.

Перед запуском убедитесь, что локальная среда использует тестовый драйвер базы данных или что переменные окружения перенаправляют обращения к БД в безопасный стенд.
