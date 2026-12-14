# Почта и Mailchimp: настройка и что видно в интерфейсе

Коротко: ChurchCRM отправляет письма только через SMTP (библиотека PHPMailer), адрес отправителя всегда берётся из `sChurchEmail`. Mailchimp писем не отправляет — это отдельный плагин синхронизации аудиторий, по умолчанию выключенный. Прежде чем включать почту, нужен рабочий SMTP: в тестовой базе прописан `mailserver:1025` (ловушка Mailpit), наружу письма не уходят.

Проверено на ChurchCRM 7.8.7, ветка `church-main`: код, страницы администратора, сеть до `smtp.yandex.ru` из контейнера приложения. Письма при этом не отправлялись, авторизация на SMTP не проверялась (нет тестового ящика).

## 1. Как устроена отправка

- Транспорт один — SMTP через `phpmailer/phpmailer ^7.0.2` (`src/composer.json:50`), настройка в `src/ChurchCRM/Emails/BaseEmail.php:60-75`.
- Аутентификация только логин/пароль SMTP (`BaseEmail.php:66-70`). OAuth2/XOAUTH2 не настраивается, OAuth-клиента в зависимостях нет: ящик должен отдавать SMTP по паролю (у Яндекса это пароль приложения).
- Отправитель всегда `sChurchEmail` + `sChurchName` (`ChurchMetaData::getChurchEmail()`, `src/ChurchCRM/dto/ChurchMetaData.php:87-89`). Отдельного поля «От кого» на странице почты нет, менять на Admin → Информация о церкви (`/admin/system/church-info`).
- Признак «почта работает» = `bEnabledEmail` + заполнен `sSMTPHost` (+ логин и пароль, если `bSMTPAuth`): `SystemConfig::isEmailEnabled()` (`src/ChurchCRM/dto/SystemConfig.php:681-684`) через `hasValidMailServerSettings()` (`661-673`). Если условия не выполнены, `BaseEmail::send()` не пытается отправить и пишет в журнал статус `skipped` (`BaseEmail.php:120-126`).

## 2. Настройки почты

Страница: Admin → Email Settings, `/admin/email` (пункт меню `Menu.php:237`). Все значения лежат в таблице `config_cfg`; в System Settings этих полей нет (`SystemConfig::buildCategories()`, `SystemConfig.php:383-391`).

| Ключ в config_cfg | Поле в форме | Тип / умолчание | Смысл |
|---|---|---|---|
| `bEnabledEmail` | Enable Email | boolean, `1` | Общий выключатель отправки; в тестовой базе выключен (см. `SETUP-CHECKLIST.md`) |
| `sSMTPHost` | SMTP Host | text, `''` | `хост:порт`, например `smtp.yandex.ru:465` |
| `iSMTPTimeout` | SMTP Timeout | number, `10` | Таймаут соединения, сек |
| `sPHPMailerSMTPSecure` | Encryption | choice, `' '` | Пусто (None), `tls`, `ssl` (`SystemConfig.php:329`, `getSmtpEncryptionChoices()` `49-52`) |
| `bPHPMailerAutoTLS` | Auto TLS | boolean, `0` | Поднимать шифрование, если сервер его предлагает |
| `bSMTPAuth` | Authentication | boolean, `0` | Включить логин/пароль |
| `sSMTPUser` | SMTP Username | text, `''` | Логин на SMTP |
| `sSMTPPass` | SMTP Password | password, `''` | Пароль; поле типа `password` только скрывает ввод, в базе лежит открытым текстом (см. §7) |
| `sToEmailAddress` | Copy Church Email | text, `''` | Адрес, который подставляется съёмным получателем в композере |
| `sEmailPreheader` | Default Inbox Preview Text | text, `''` | Текст-прехедер по умолчанию для писем |

Связанные, но не на этой странице:

- `sChurchEmail`, `sChurchName` — Admin → Информация о церкви; из них собирается From.
- `iDoNotEmailPropertyId` — свойство «не писать письма»; люди с ним исключаются из рассылок.
- `iTimerJobsStaleHours` = `26`, `iTimerJobsMinIntervalMinutes` = `15` — Admin → System Settings → Scheduled Tasks (`SystemConfig.php:356-357`), влияют на отправку очереди (см. §8).

Готовых пресетов только два: Gmail и Outlook/Microsoft 365 (`src/admin/views/email.php:115-123`). Яндекса среди них нет, значения вводятся вручную.

## 3. Яндекс: что вписать

Значения протокола по справке Яндекса (проверено на yandex.com/support/mail/mail-clients/others.html):

| Поле формы | Значение |
|---|---|
| SMTP Host | `smtp.yandex.ru:465` (в справке — `smtp.yandex.com`, оба имени рабочие) |
| Encryption | `SSL` |
| Auto TLS | выключено (при SSL не нужно) |
| Authentication | включено |
| SMTP Username | адрес ящика; для `@yandex.com` в справке указана часть до `@` |
| SMTP Password | пароль приложения, не основной пароль |
| Church Email (`sChurchEmail`) | тот же адрес, что в SMTP Username |

Альтернатива без SSL-обёртки: `smtp.yandex.ru:587`, Encryption = `TLS`, Auto TLS включено.

Порядок на стороне Яндекса:

1. Почта → Все настройки → Почтовые программы: включить «С сервера imap.yandex.com по протоколу IMAP» и «Пароли приложений и OAuth-токены».
2. Яндекс ID → Безопасность → Пароли приложений → создать пароль типа «Почта». Он показывается один раз; в ChurchCRM вставляется в SMTP Password.

Почему From должен совпадать с ящиком: ChurchCRM подставляет `sChurchEmail` в заголовок From, а Яндекс отправляет письмо от владельца ящика и не любит чужой From — письма уйдут в спам или будут переписаны. Для домена церкви правильнее отдельный ящик (например `crm@домен`) и он же в `sChurchEmail`.

Ограничения: у личного ящика есть суточные лимиты получателей и антиспам-фильтры, для регулярных рассылок на всю общину нужен провайдер рассылок (это и есть задача Mailchimp), SMTP личного ящика — только для писем системы: сброс пароля, уведомления, одиночные письма из композера.


## 4. Проверка

### 4.1 Сеть до Яндекса (проверено 2026-12-04)

| Проверка | Откуда | Результат |
|---|---|---|
| `openssl s_client -connect smtp.yandex.ru:465` | хост | TLSv1.3, `TLS_AES_256_GCM_SHA384`, сертификат `CN = smtp.yandex.ru, O = YANDEX LLC`, `Verify return code: 0 (ok)` |
| `openssl s_client -starttls smtp -connect smtp.yandex.ru:587` | хост | STARTTLS поднимается, TLSv1.3, `Verify return code: 0 (ok)` |
| PHP `ssl://smtp.yandex.ru:465` | контейнер `docker-webserver-1` | соединение за 0.25 с, баннер `220 mail-nwsmtp-smtp-production-main-16` |
| PHP `tcp://smtp.yandex.ru:587` | контейнер `docker-webserver-1` | 0.08 с, баннер `220 mail-nwsmtp-...` |
| PHP `tcp://smtp.yandex.ru:25` | контейнер `docker-webserver-1` | 0.07 с, баннер `220 mail-nwsmtp-...` |

Вывод: исходящие соединения на 465/587/25 из контейнера открыты, TLS проходит, сертификат валиден. Сетевых блокировок нет — остаётся только авторизация ящика.

### 4.2 Тестовое письмо

1. Admin → Email Settings (`/admin/email`): заполнить SMTP, включить Authentication, ввести логин и пароль приложения, включить Enable Email, сохранить.
2. Admin → Email Debug (`/admin/email/debug`). Перед отправкой страница проверяет настройки и при ошибке показывает её и ссылку на нужную страницу (`src/admin/routes/email.php:180-191`):
   - «Email is disabled. Enable it in Email Settings before testing.»
   - «SMTP Host is not configured.»
   - «Church Email address is not set — the test email has nowhere to go.»
3. Кнопка отправки шлёт письмо на `sChurchEmail` с включённым SMTP-логом (`SMTPDebug = 3`, `src/ChurchCRM/Emails/TestEmail.php:26-27`). В логе виден диалог с сервером: приветствие, ответ на авторизацию, финальный `250 2.0.0 Ok: queued as ...`.
4. Успех в логе значит «сервер принял письмо», а не «письмо доставлено»: дальше решает антиспам получателя.

### 4.3 Журнал

Admin → Email Log (`/admin/email/log`) — строка на каждого получателя со статусом `sent`, `failed` или `skipped` (`BaseEmail.php:120-137`). Если после настройки там `skipped`, не выполнены условия §1 (выключен `bEnabledEmail` или неполный SMTP).

### 4.4 В разработке

В dev-стеке письма не уходят наружу: в тестовой базе `sSMTPHost = mailserver:1025`, это Mailpit (`docker/docker-compose.yaml:18-30`), веб-интерфейс — `http://127.0.0.1:8025`. Настоящий SMTP проверяется на боевой базе или временным переключением dev на `smtp.yandex.ru`.

## 5. Когда почта выключена (`bEnabledEmail = 0`)

Два разных выключателя, не путать:

- Меню Communication → Email/Text зависит от права пользователя `bEmailMailto`, а не от системного флага: `Menu.php:229-233`, `User::isEmailEnabled()` (`src/ChurchCRM/model/ChurchCRM/User.php:182-188`); администратору доступно всегда.
- Кнопка «Мессенджеры» в корзине и страница `/plugins/messenger/send` открываются по тому же праву `bEmailMailto` (`src/people/views/cart/cartview.php:40`, `src/plugins/core/messenger/routes/routes.php` — `EmailRoleAuthMiddleware`), но от `bEnabledEmail` и SMTP не зависят: нужны только токены ботов в настройках плагина messenger.
- Фактическая отправка требует `bEnabledEmail` и валидного SMTP: письма не уходят (в журнале `skipped`), кнопки «Отправить письмо» на карточках людей, списке людей и галерее фото не подключаются (`src/people/views/person-view.php:40`, `person-list.php:43`, `photo-gallery.php:28`), ссылка «Forgot password?» скрыта, и маршруты сброса пароля не регистрируются (`src/session/templates/begin-session.php:84`, `src/session/routes/password-reset.php:20`).
- Админский подраздел Communication → Admin → Email Settings / Email Log / Email Debug виден администратору всегда (`Menu.php:235-240`): настройка и диагностика остаются доступными при выключенной почте.

## 6. Mailchimp

### 6.1 Что это и чего оно не делает

- Плагин `src/plugins/core/mailchimp/` (`plugin.json`: core, версия 1.0.0). Умеет читать аудитории Mailchimp по API-ключу и показывать, кто из общины в какой список попал.
- Писем не отправляет: транспорт в системе один — SMTP (§1). Mailchimp здесь только просмотр списков; аудитории ведутся на стороне Mailchimp.
- По умолчанию выключен: строк `plugin.mailchimp.*` в `src/mysql/install/Install.sql` нет, поэтому `PluginManager::isPluginActive('mailchimp')` = false до включения в интерфейсе.
- Обещанное в описании плагина «Automatically subscribe and unsubscribe members based on group membership» (`plugin.json:4`) не работает: `getGroupMailChimpListId()` всегда возвращает `null` (`MailChimpPlugin.php:342-353`), поэтому добавление в группу и удаление из группы ничего не меняют в Mailchimp. Реально срабатывают только смена email человека и его удаление — и только при включённом и настроенном плагине (`MailChimpPlugin.php:250-298`).
- Кнопок синхронизации нет: все маршруты плагина читающие (GET), дашборд и списки «missing/unsubscribed» только показывают данные.

### 6.2 Как включить

1. `/plugins/management` → карточка «MailChimp Integration» → кнопка **Enable** (`src/plugins/views/management.php:126-130`). Флаг хранится в `config_cfg` как `plugin.mailchimp.enabled`.
2. В той же карточке два поля (`management.php:236-256`): **MailChimp API Key** (тип password, обязательный) и **Default List ID**. Кнопка теста есть (`plugin.json:47`, `testWithSettings()` `MailChimpPlugin.php:199-244`).
3. Сохранённый ключ в поле обратно не выводится: `value=""`, подсказка «Value is set - leave blank to keep current» (`management.php:238-250`).
4. После сохранения ключа плагин считается настроенным (`isConfigured()`, `MailChimpPlugin.php:82-88`) — только тогда появляются пункт меню и вкладки.

### 6.3 Что видно в интерфейсе и что исчезает при выключенном плагине

| Элемент | Где смотреть | Код | При выключенном плагине |
|---|---|---|---|
| Карточка плагина с полями и кнопкой Enable/Disable | `/plugins/management` | `src/plugins/views/management.php:118-132`, `225-256` | Видна всегда — это и есть точка включения |
| Пункт меню «MailChimp Dashboard» (Communication → Email) | меню | `plugin.json:30-38`, `PluginManager::getPluginMenuItems()` `PluginManager.php:954`, `Menu.php:263` | Исчезает: пункт строится только для активных плагинов и только при заданном ключе (`MailChimpPlugin.php:155-169`) |
| Плашка «Mailchimp Connected / Not Configured» и кнопка «Plugin Settings» | Admin → Email Settings, `/admin/email` | `src/admin/views/email.php:39-51` | Остаётся, в состоянии «Mailchimp Not Configured» |
| Вкладка «Mailchimp» на карточке человека | `/person/{id}` | разметка `src/people/views/person-view.php:549-553`, `786-787`; показ `webpack/people/person-page.js:120-127` | Скрыта (`d-none`): JS проверяет `GET /plugins/status/mailchimp` и требует `isActive` + `isConfigured`. Разметка есть только если у человека заполнен email |
| Строка «Mailchimp: …» в шапке семьи | `/family/{id}` | `src/people/views/family-view.php:243-247`, `src/skin/js/FamilyView.js:368-382` | Скрыта (`d-none`), по тому же статусу плагина |
| Бейдж MailChimp на «С чего начать» | `/admin/get-started` | `src/admin/views/get-started.php:98-116` | Остаётся, но в виде «MailChimp · Enable» со ссылкой на `/plugins/management` |
| Чек-лист «Enable Plugins» и карточка плагинов | `/admin` (дашборд) | `src/admin/routes/dashboard.php:125`, `src/admin/views/dashboard.php:370` | Остаются: текст общий — «MailChimp, backups, and more» |
| Маршруты `/plugins/mailchimp/*` (дашборд, `list/{id}/missing`, `list/{id}/unsubscribed`, `api/...`) | `/plugins/mailchimp/dashboard` | `src/plugins/core/mailchimp/routes/routes.php`; активные регистрируются в `src/plugins/index.php:71` | Недоступны (404 / редирект на главную) |
| Хуки `person.updated`, `person.deleted`, `group.member.added`, `group.member.removed` | — | `plugin.json:39-46`, `MailChimpPlugin.php:250-259` | Не выполняются |
| Значения `plugin.mailchimp.apiKey`, `plugin.mailchimp.defaultListId` | `config_cfg` | `AbstractPlugin::getConfigPrefix()` `AbstractPlugin.php:81-84` | Остаются в базе; ключ в UI обратно не отдаётся |

Вывод: если Mailchimp не нужен, оставляем плагин выключенным — так он и настроен в чек-листе (см. `SETUP-CHECKLIST.md`). Тогда на глаза попадаются только карточка плагина в `/plugins/management` и плашка в Email Settings; всё, что показывает списки Mailchimp в интерфейсе, скрыто.


## 7. Пароли, бэкапы, журналы

- `sSMTPPass` объявлен как `password` (`SystemConfig.php:161`), но это только тип поля формы: в `config_cfg.cfg_value` пароль лежит открытым текстом. То же с ключом Mailchimp (`plugin.mailchimp.apiKey`).
- Пароль не показывается обратно: поле пустое, подсказка «Leave blank to keep existing password» (`src/admin/views/email.php:189-193`). Пустое поле при сохранении пароль не затирает; при выключении Authentication логин и пароль очищаются (`src/admin/routes/email.php:118-128`, `webpack/email-settings.js:12-24`).
- В журналы пароль не попадает: обычная отправка идёт с выключенным SMTP-отладчиком (`BaseEmail.php:60-75`), подробный диалог включается только для тестового письма на странице Email Debug (`TestEmail.php:26-27`) и выводится на экран.
- Бэкап: `BackupJob` делает полный дамп базы с `add-drop-table` (`src/ChurchCRM/Backup/BackupJob.php:111-126`), то есть архив содержит `config_cfg` вместе со SMTP-паролем и ключами плагинов. Архивы храним как секреты: не в публичных каталогах и не в общих облачных папках.
- Пароль приложения Яндекса отзывается в Яндекс ID отдельно, без смены основного пароля ящика.

## 8. Фоновые задания

Очередь писем и часть рассылок (дни рождения, напоминания волонтёрам) отправляет планировщик `src/cli/timerjobs.php`:

- cron раз в час (`0 * * * *`) или каждые 15 минут; готовая строка команды показана на Admin → Dashboard (`src/admin/views/dashboard.php:150`).
- для контейнера боевого стека: `docker exec churchcrm-web-1 php /var/www/html/cli/timerjobs.php` (файл в образе есть; имя контейнера подставляется по вашему стеку).
- без cron работает резервный запуск при загрузке страницы: `POST /api/background/timerjobs`, не чаще `iTimerJobsMinIntervalMinutes` = 15 минут, до 15 секунд на отправку (`src/api/routes/background.php:16-20`).
- предупреждение на дашборде появляется, если задания не запускались `iTimerJobsStaleHours` = 26 часов (`SystemConfig.php:356`).

## 9. Что не проверено

- Авторизация на `smtp.yandex.ru` из приложения и фактическая отправка: тестового ящика и пароля приложения нет, письма не отправлялись.
- Доставка писем и попадание в спам у получателей.
- Включение плагина Mailchimp и работа с настоящим API-ключом: ключа нет, POST-запросы к приложению не выполнялись.
- Суточные лимиты и антиспам-политика Яндекса для рассылок — только по документации провайдера, не проверялись.

