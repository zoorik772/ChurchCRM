# Отличия форка от ChurchCRM 7.8.8

База: релиз **7.8.8**, боевая ветка `release/prod-1`, образ
`churchcrm-fork:7.8.8-prod1` (тег выкладки `prod-20261214`).

Языки: оставлены только en_US и ru_RU; список в src/locale/locales.json; значение по умолчанию sLanguage = ru_RU (SystemConfig.php); в миграции src/mysql/upgrade/7.8.3-member-sign-in.sql список языков сокращён до 'en_US', 'ru_RU'; удалены каталоги переводов других языков (src/locale/i18n, src/locale/textdomain).

Известные следствия: тест cypress/e2e/ui-admin/admin.localization.spec.js ждёт больше двух групп языков и не пройдёт; тесты Cypress не запускаются и не обновлялись; src/locale/locale-stats.json не пересобирался, в нём остались записи других языков.

Как вернуть языки: `git checkout 7.8.8 -- src/locale`.

## Что добавлено в боевой сборке

- **Поля соцсетей** у людей и семей: `per_Telegram`, `per_Max`, `per_VK`,
  `fam_Facebook`, `fam_Telegram`, `fam_Max`, `fam_VK`. Схема — `orm/schema.xml`,
  чистая установка — `src/mysql/install/Install.sql`, для работающей базы —
  `src/mysql/upgrade/7.8.8-fork-social-networks.sql` (идемпотентный, только
  `ADD COLUMN`). Файл зарегистрирован в блоке `current` файла
  `src/mysql/upgrade.json`, поэтому применяется автоматически при первом запросе
  к новой сборке.
- **Поля апстрима X и LinkedIn** (`per_Twitter`, `per_LinkedIn`) сохранены и
  снова редактируются и показываются рядом с полями форка — в карточке человека
  они были перекрыты правкой форка, при слиянии 7.8.8 восстановлены.
- **Плагин iCal Feeds** (`src/plugins/core/ical-feeds`): календари только для чтения
  из закрытых iCal-ссылок; кэш обязан лежать вне docroot
  (`CHURCHCRM_ICAL_CACHE_DIR`), иначе плагин выключается и пишет причину на своей
  странице. Зависимости: sabre/vobject 4.6.1, sabre/uri 3.1.0, sabre/xml 4.1.0
  (`src/composer.json`, поэтому `src/composer.lock` — свой, не апстрима).
- **Плагин messenger** (`src/plugins/core/messenger`): отправка сообщений в Telegram,
  MAX и VK людям из корзины. Токены ботов хранятся в настройках плагина. Доступ к
  отправке — право Email (`bEmailMailto`, как у обычных писем) или администратор;
  это изменение доступа в `release/prod-1`, в образ `7.8.8-prod1` не входит — ждёт
  следующей сборки.
- **Community-плагин telegram-client** (MTProto) устанавливается через интерфейс и
  живёт в `plugins-community` на хосте, чтобы не исчезать при пересоздании контейнера.
- **Название семьи во множественном числе** (в `release/prod-1`, в образ
  `7.8.8-prod1` не входит — ждёт следующей сборки): когда семья создаётся из
  фамилии человека автоматически (`PersonEditor.php` — «Создать новую семью»,
  `FamilyService::convertPersonToFamily`, импорт CSV — `admin/routes/api/import.php`),
  она получает множественную форму фамилии: Иванов/Иванова → Ивановы,
  Погребняк → Погребняки. Правила — `src/ChurchCRM/Utils/SurnameUtils.php`;
  фамилии не на кириллице, на -ых/-их, -ко/-енко и т. п. не меняются; названия,
  введённые вручную, не трогаются. Тест —
  `tests/php/unit/Utils/SurnameUtilsTest.php`.

- **Порядок ФИО в карточке человека** (в `release/prod-1`, в образ
  `7.8.8-prod1` не входит — ждёт следующей сборки): в `PersonEditor.php` поля
  имени идут «Фамилия → Имя → Отчество» (было «Имя → Отчество → Фамилия»).
  Правка только в разметке формы; формат телефона `+7 (999) 999 99-99` — это
  значение в `config_cfg` (`sPhoneFormat`, `sPhoneFormatCell`,
  `sPhoneFormatWithExt`), а не код, и настраивается в каждом инстансе отдельно.

- **Подсказка в пустой вкладке «Служение» карточки человека** (в `release/prod-1`,
  в образ `7.8.8-prod1` не входит — ждёт следующей сборки): в
  `src/people/views/person-view.php` добавлен текст, что квалификацию присваивают
  на странице служения во вкладке «Волонтеры», и кнопка «Служения»
  (`/ministries/dashboard`) — её видит только тот, кому открыт раздел служений
  (`isVolunteerCoordinatorEnabled()`). Новая строка перевода — в
  `src/locale/i18n/ru_RU.json`, `locale/messages.po` и
  `src/locale/textdomain/ru_RU/LC_MESSAGES/messages.po`/`.mo`.

Всё остальное — код релиза 7.8.8, включая подсистему ролей и прав, новый раздел
настроек и модуль финансов QuickBooks.

Номер версии приложения всегда равен номеру релиза апстрима, а номер сборки форка
живёт в теге образа (`churchcrm-fork:7.8.8-prod1`). Как принимать обновления
апстрима, где регистрировать схему форка и почему суффикса в версии быть не должно
— `docs/development/fork-upstream-upgrades.md`. Выкат, монтирования и откат —
`docs/church/PROD-DEPLOY.md`.
