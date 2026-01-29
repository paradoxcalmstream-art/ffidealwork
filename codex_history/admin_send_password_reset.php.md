# История файла admin_send_password_reset.php

- 2025-12-31 — Обновлен для использования новой таблицы password_reset_codes с обратной совместимостью (fallback на старый метод usersff.reset_code). Исправлена ошибка с file_get_contents: заменено чтение SQL файла на прямое создание таблицы в коде с проверкой существования. Обновлен SQL запрос на правильный вариант (без UNSIGNED, с NOT NULL для attempts и method).
