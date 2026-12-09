# Боевая эксплуатация: сборка, включение, откат

Боевая установка — форк ChurchCRM 7.8.7 в `~/churchcrm-prod`. Версия приложения и
версия базы всегда 7.8.7: `version_ver` в базе и `src/composer.json` в образе должны
совпадать, иначе встроенный механизм обновления запустится сам и запишет в базу
новую версию. Поэтому номер 7.8.8 мы не занимаем — он принадлежит апстриму.

## Что где лежит

| Путь | Что это |
| --- | --- |
| `~/churchcrm-prod/compose.yaml` | боевой стек (веб + база) |
| `~/churchcrm-prod/config/Config.php` | настройки подключения к базе (монтируется только для чтения) |
| `~/churchcrm-prod/config/uploads.ini` | лимиты загрузки PHP |
| `~/churchcrm-prod/plugins-community/` | плагины, установленные через интерфейс (telegram-client) |
| `~/churchcrm-prod/church-logo.png` | логотип церкви, монтируется одним файлом |
| `~/churchcrm-prod/ical-cache/` | скачанные календари (вне docroot, uid 33, права 700) |
| `~/churchcrm-prod/logs/` | логи приложения; `.htaccess` с `deny from all` обязателен |
| `~/churchcrm-backups/` | ночные бэкапы (отдельный диск), ротация 14 дней |
| `~/ChurchCRM/` | репозиторий, ветка `release/prod-1` |

## Сборка образа

Только из чистой выгрузки ветки, не из рабочего каталога:

```bash
git archive --format=tar release/prod-1 | tar -x -C /tmp/churchcrm-build
docker build -f /tmp/churchcrm-build/docker/prod/Dockerfile \
  -t churchcrm-fork:7.8.7-prod1 /tmp/churchcrm-build
```

Что проверять у готового образа:

```bash
docker run --rm --entrypoint php churchcrm-fork:7.8.7-prod1 -r \
  'require "/var/www/html/vendor/autoload.php"; echo Composer\InstalledVersions::getPrettyVersion("churchcrm/crm"), PHP_EOL;'
# → 7.8.7
```

## Включение новой версии

1. Бэкап и паспорт:

```bash
~/churchcrm-prod/backup.sh
docker exec -i churchcrm-db-1 sh -c \
  'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" -N -B' <<'SQL'
SELECT (SELECT COUNT(*) FROM person_per) AS people, (SELECT COUNT(*) FROM family_fam) AS families,
       (SELECT COUNT(*) FROM user_usr) AS users;
SQL
```

2. Копия compose-файла: `cp compose.yaml compose.yaml.bak-<дата>`.

3. Миграция соцсетей — явным шагом, до смены образа (файл идемпотентный, можно повторять):

```bash
docker exec -i churchcrm-db-1 sh -c \
  'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' \
  < ~/ChurchCRM/src/mysql/upgrade/7.8.7-fork-social-networks.sql
```

Проверка: 6 новых колонок (`per_Telegram`, `per_Max`, `per_VK`, `fam_Telegram`,
`fam_Max`, `fam_VK`), `version_ver` = 7.8.7, число строк не изменилось.

4. Пересоздать только веб: `docker compose up -d --no-deps web`.
   База и тома не трогаются, простой — меньше минуты.

5. Проверки после старта:

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.1.4:8080/          # 302
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.1.4:8080/session/begin  # 200
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.1.4:8080/logs/2026-12-09-app.log  # 403
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.1.4:8080/Include/Config.php       # 403
```

## Откат

```bash
cp ~/churchcrm-prod/compose.yaml.bak-<дата> ~/churchcrm-prod/compose.yaml
cd ~/churchcrm-prod && docker compose up -d --no-deps web
```

Восстанавливать базу из дампа при откате не нужно: миграция только добавляет колонки
с `DEFAULT NULL`, и образ 7.8.7 проверен на мигрированной базе. Дамп — только для
случая повреждения данных и только по явному решению.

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
- **Мессенджер.** Отправка требует токенов ботов; без них каналы «не готовы» и
  отправка отклоняется. С сервера `api.telegram.org` недоступен (проверено
  таймаутом) — нужен прокси или разрешённый исходящий доступ.
- **Плагин Telegram (MTProto).** Требует отдельный приватный worker; установлен, но
  выключен.

## Обновление до новой версии апстрима

1. `git fetch upstream --tags` и выбрать стабильный тег.
2. Проверить, что в нём изменилось в файлах форка: `src/PersonEditor.php`,
   `src/people/views/*`, `orm/schema.xml`, `src/mysql/install/Install.sql`,
   `src/mysql/upgrade.json`, локали.
3. Слить тег в ветку `release/<версия>-prod<N>`, разрешить конфликты, прогнать
   `npm run lint`, `npm run build:php:validate`, `php -l`.
4. Собрать образ под новым тегом и провести репетицию на копии боевой базы
   (отдельный compose-проект, свой порт), затем включать по этому же документу.
5. Версии кода и базы выравнивать одновременно: если апстрим вводит новую версию,
   её миграции должны примениться штатным механизмом (`upgrade.json`), а не вручную.
