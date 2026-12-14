# Отличия форка от ChurchCRM 7.8.7

База: релиз 7.8.7, ветка church-main; боевая сборка — ветка release/prod-1 и образ
`churchcrm-fork:7.8.7-prod1`.

Языки: оставлены только en_US и ru_RU; список в src/locale/locales.json; значение по умолчанию sLanguage = ru_RU (SystemConfig.php); в миграции src/mysql/upgrade/7.8.3-member-sign-in.sql список языков сокращён до 'en_US', 'ru_RU'; удалены каталоги переводов других языков (src/locale/i18n, src/locale/textdomain).

Известные следствия: тест cypress/e2e/ui-admin/admin.localization.spec.js ждёт больше двух групп языков и не пройдёт; тесты Cypress не запускаются и не обновлялись; src/locale/locale-stats.json не пересобирался, в нём остались записи других языков.

Как вернуть языки: git checkout 7.8.7 -- src/locale.

## Что добавлено в боевой сборке

- **Поля соцсетей** у людей и семей: `per_Telegram`, `per_Max`, `per_VK`,
  `fam_Facebook`, `fam_Telegram`, `fam_Max`, `fam_VK`. Схема — `orm/schema.xml`,
  чистая установка — `src/mysql/install/Install.sql`, для уже работающей базы —
  `src/mysql/upgrade/7.8.7-fork-social-networks.sql` (идемпотентный, только
  `ADD COLUMN`, применяется явной командой перед сменой образа).
- **Плагин iCal Feeds** (`src/plugins/core/ical-feeds`): календари только для чтения
  из закрытых iCal-ссылок; кэш обязан лежать вне docroot
  (`CHURCHCRM_ICAL_CACHE_DIR`), иначе плагин выключается и пишет причину на своей
  странице. Зависимости: sabre/vobject 4.6.1, sabre/uri 3.1.0, sabre/xml 4.1.0.
- **Плагин messenger** (`src/plugins/core/messenger`): отправка сообщений в Telegram,
  MAX и VK из карточки. Токены ботов хранятся в настройках плагина.
- **Community-плагин telegram-client** (MTProto) устанавливается через интерфейс и
  живёт в `plugins-community` на хосте, чтобы не исчезать при пересоздании контейнера.

Версия приложения остаётся 7.8.7 намеренно: `version_ver` в базе — 7.8.7, и при
расхождении встроенный механизм обновления запустился бы сам. Номер 7.8.8 оставлен
апстриму. Подробности выката, монтирований и откат — `docs/church/PROD-DEPLOY.md`.

Номер версии приложения всегда равен номеру релиза апстрима, а номер сборки форка
живёт в теге образа (`churchcrm-fork:7.8.7-prod1`). Как принимать обновления
апстрима, где регистрировать схему форка и почему суффикса в версии быть не должно
— `docs/development/fork-upstream-upgrades.md`.

