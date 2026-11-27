# Отличия форка от ChurchCRM 7.8.7

База: релиз 7.8.7, ветка church-main.

Языки: оставлены только en_US и ru_RU; список в src/locale/locales.json; значение по умолчанию sLanguage = ru_RU (SystemConfig.php); в миграции src/mysql/upgrade/7.8.3-member-sign-in.sql список языков сокращён до 'en_US', 'ru_RU'; удалены каталоги переводов других языков (src/locale/i18n, src/locale/textdomain).

Известные следствия: тест cypress/e2e/ui-admin/admin.localization.spec.js ждёт больше двух групп языков и не пройдёт; тесты Cypress не запускаются и не обновлялись; src/locale/locale-stats.json не пересобирался, в нём остались записи других языков.

Как вернуть языки: git checkout 7.8.7 -- src/locale.
