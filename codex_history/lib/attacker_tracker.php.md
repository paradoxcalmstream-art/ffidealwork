# История файла lib/attacker_tracker.php

- 2025-12-31 - Список spamKeywords заменен на англоязычные ключевые слова, удалены кракозябры.
- 2025-12-31 — Улучшен метод checkFingerprintDuplicates(): добавлен параметр countSuccessfulOnly для подсчета только успешных регистраций (is_blocked = 0) вместо всех попыток (строки 365-388, добавлена условная логика для двух типов подсчета).
- 2025-12-31 — Добавлены методы checkFingerprintDuplicates(), checkPhoneEmailHistory(), isSuspiciousPattern() для анализа подозрительных паттернов регистрации.
