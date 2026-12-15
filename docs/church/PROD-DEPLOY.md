# Боевая эксплуатация: сборка, включение, откат

Боевая установка — форк ChurchCRM **7.8.8** в `~/churchcrm-prod`. Версия приложения
и версия базы совпадают: `version_ver` в базе и `src/composer.json` в образе —
одно и то же число. При смене образа на новую версию первый же запрос сам доводит
базу до версии кода (по одному скрипту `src/mysql/upgrade.json` на запрос),
поэтому ручной запуск SQL не нужен. Исключение — новая миграция форка,
добавленная в блок `current` без смены версии: её накатывают вручную один раз
до переключения образа, см. раздел «Миграция форка без смены версии».

## Что где лежит

| Путь | Что это |
| --- | --- |
| `~/churchcrm-prod/compose.yaml` | боевой стек (веб + база), образ `churchcrm-fork:7.8.8-prod1`; следующая сборка — `churchcrm-fork:7.8.8-prod2` |
| `~/churchcrm-prod/config/Config.php` | настройки подключения к базе (монтируется только для чтения) |
| `~/churchcrm-prod/config/uploads.ini` | лимиты загрузки PHP |
| `~/churchcrm-prod/plugins-community/` | плагины, установленные через интерфейс (telegram-client) |
| `~/churchcrm-prod/church-logo.png` | логотип церкви, монтируется одним файлом |
| `~/churchcrm-prod/ical-cache/` | скачанные календари (вне docroot, uid 33, права 700) |
| `~/churchcrm-prod/logs/` | логи приложения; `.htaccess` с `deny from all` обязателен |
| `~/churchcrm-backups/` | ночные бэкапы (отдельный диск), ротация 14 дней |
| `~/ChurchCRM/` | репозиторий, ветка `release/prod-1`, тег выкладки `prod-<дата>` |

## Сборка образа

Только из чистой выгрузки ветки, не из рабочего каталога. Каждая новая сборка
получает следующий тег (`7.8.8-prod2`, затем `7.8.8-prod3`); прежний тег не
перезаписывать — он нужен для отката:

```bash
NEXT_TAG=7.8.8-prod2
mkdir -p /tmp/churchcrm-build-788
git archive --format=tar release/prod-1 | tar -x -C /tmp/churchcrm-build-788
docker build -f /tmp/churchcrm-build-788/docker/prod/Dockerfile \
  -t churchcrm-fork:$NEXT_TAG /tmp/churchcrm-build-788
```

Что проверять у готового образа:

```bash
docker run --rm --entrypoint php churchcrm-fork:$NEXT_TAG -r \
  'require "/var/www/html/vendor/autoload.php"; echo Composer\InstalledVersions::getPrettyVersion("churchcrm/crm"), PHP_EOL;'
# → 7.8.8

docker run --rm --entrypoint sh churchcrm-fork:$NEXT_TAG -c \
  'ls /var/www/html/mysql/upgrade/7.8.8-fork-*.sql; grep -o 7.8.8-fork-social-networks.sql /var/www/html/mysql/upgrade.json; grep -o 7.8.8-fork-group-address.sql /var/www/html/mysql/upgrade.json'
```

## Миграция форка без смены версии (7.8.8 → 7.8.8)

Блок `current` в `upgrade.json` срабатывает только для версий базы из
`versions` (сейчас 7.8.7). Если база уже 7.8.8, а в образ добавлена новая
колонка форка (например, `7.8.8-fork-group-address.sql` — адрес и координаты
группы), её накатывают один раз вручную **до переключения образа**: старый код
лишние колонки не замечает, а новый код сразу обращается к ним на первом же
запросе.

1. Бэкап: `~/churchcrm-prod/backup.sh`, проверить `gzip -t`.
2. Накатить скрипт на работающей базе (идемпотентный, повтор безопасен):

```bash
docker exec -i churchcrm-db-1 sh -c \
  'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' \
  < ~/ChurchCRM/src/mysql/upgrade/7.8.8-fork-group-address.sql
```

3. Проверить, что колонки появились (ожидается `5`):

```bash
docker exec -i churchcrm-db-1 sh -c \
  'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" -N -B' <<'SQL'
SELECT COUNT(*) FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'group_grp'
  AND COLUMN_NAME IN ('grp_Address1','grp_City','grp_Latitude','grp_Longitude','grp_GeocodeTriedAt');
SQL
```

4. Только после этого переключить образ (раздел «Включение новой версии»).

Скрипт только добавляет пустые колонки, данные не меняет. Откат на прежний образ
(например, `7.8.8-prod1`) возможен без восстановления базы: версия базы та же,
лишние колонки старый код не использует. Если колонки нужно убрать, это делают
по явному решению через `DROP COLUMN`.

## Включение новой версии

1. Бэкап и «паспорт»:

```bash
~/churchcrm-prod/backup.sh
docker exec -i churchcrm-db-1 sh -c \
  'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" -N -B' <<'SQL'
SELECT (SELECT COUNT(*) FROM person_per) AS people, (SELECT COUNT(*) FROM family_fam) AS families,
       (SELECT COUNT(*) FROM user_usr) AS users, (SELECT ver_version FROM version_ver ORDER BY ver_ID DESC LIMIT 1) AS db_version;
SQL
```

2. Копия compose-файла: `cp compose.yaml compose.yaml.bak-<дата>` и
   `compose.yaml.prev-<дата>`, затем поправить в `compose.yaml` тег образа.

3. Пересоздать только веб: `docker compose up -d --no-deps web`.
   База и тома не трогаются, простой — меньше минуты.

4. Довести базу. Обновление идёт по одному скрипту на запрос, с сессией:

```bash
rm -f /tmp/pj.txt
for i in 1 2 3 4 5 6; do curl -s -o /tmp/up.html -c /tmp/pj.txt -b /tmp/pj.txt \
  -w '%{http_code}\n' -L http://192.168.1.4:8080/; sleep 2; done
```

Признак готовности — `version_ver` получил новую строку с текущим временем и в
`logs/<дата>-app.log` есть `Database auto-upgrade completed successfully`.

5. Проверки после старта:

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.1.4:8080/          # 302
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.1.4:8080/session/begin  # 200
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.1.4:8080/logs/<дата>-app.log  # 403
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.1.4:8080/Include/Config.php   # 403
```

Проверка подписей файлов (в образе ничего не подменено):

```bash
docker exec churchcrm-web-1 php -r 'require "/var/www/html/vendor/autoload.php";
  echo json_encode(ChurchCRM\Service\AppIntegrityService::verifyApplicationIntegrity());'
```

## Откат

Смена образа на прежний тег **и восстановление базы из бэкапа** — обе части
обязательны. Старый образ увидит базу новее себя, закроет вход и покажет
«обновите программу»; сама по себе смена образа прод не вернёт.

```bash
cp ~/churchcrm-prod/compose.yaml.bak-<дата> ~/churchcrm-prod/compose.yaml
cd ~/churchcrm-prod && docker compose up -d --no-deps web
# затем восстановить дамп, снятый перед выкладкой (по явному решению)
```

Данные теряются только те, что появились между бэкапом и откатом. Поэтому бэкап
снимается непосредственно перед сменой образа.

## Ловушки, которые уже проверены

- **Логотип.** Смонтирован одним файлом только для чтения. Загрузка нового логотипа
  через интерфейс не сработает (атомарная замена файла поверх точки монтирования
  невозможна). Менять так: положить новый файл в `~/churchcrm-prod/church-logo.png`
  и выполнить `docker compose restart web`.
- **Логи.** Каталог смонтирован, поэтому `.htaccess` внутри него обязателен:
  без него файл лога скачивается по адресу `/logs/<дата>-app.log` (проверено: было
  200, стало 403).
- **Плагины.** Всё, что установлено через Admin → Плагины, живёт в
  `plugins-community` на хосте; без этого монтирования плагины исчезают при
  пересоздании контейнера.
- **Кэш календарей.** Только вне docroot (`CHURCHCRM_ICAL_CACHE_DIR`), каталог 700 у
  uid 33. В бэкап не входит и не должен.
- **Мессенджер.** Кнопка «Мессенджеры» в корзине и страница отправки доступны
  пользователям с правом Email (`bEmailMailto`) и администратору. Отправка требует
  токенов ботов; без них каналы «не готовы» и отправка отклоняется. С сервера
  `api.telegram.org` недоступен (проверено таймаутом) — нужен прокси или
  разрешённый исходящий доступ.
- **Плагин Telegram (MTProto).** Требует отдельный приватный worker; установлен, но
  выключен.
- **Встроенный апдейтер.** Раздел «Обновление системы» в проде не использовать:
  он ставит код апстрима поверх кода форка. Подробности —
  `docs/development/fork-upstream-upgrades.md`, раздел 7.

## Обновление до новой версии апстрима

Порядок — `docs/development/fork-upstream-upgrades.md` (разделы 5–6: слияние и
конфликты, 8: проверки). Коротко: бэкап → слияние тега в `release/prod-1` →
локали и регистрация схемы форка в `current` → сборка образа с базой
`churchcrm/crm:<версия>-php8-apache` → выкладка по этому документу. Версии кода и
базы выравниваются сами: миграции применяются штатным механизмом `upgrade.json`,
ручной запуск SQL не нужен (кроме миграций форка, добавленных без смены версии —
их накатывают до переключения образа, см. раздел «Миграция форка без смены
версии»).
