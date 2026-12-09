# Production image: `churchcrm-fork:7.8.7-prod1`

The church CRM runs this image instead of `churchcrm/crm:7.8.7-php8-apache`. It
carries the fork's localisation (English + Russian, Russian by default), the
messenger plugin, the person/family social-network fields and the read-only iCal
Feeds plugin. Everything else is the released 7.8.7 code, unchanged.

## Version policy: the image stays 7.8.7

`version_ver` in the production database says 7.8.7, and ChurchCRM refuses to
guess across versions: the application version from `src/composer.json` and the
database version must be equal, otherwise the built-in upgrader runs and writes a
new version into the database. The fork therefore keeps 7.8.7 in `composer.json`
and `package.json`, and the social-profile columns are added by an explicit SQL
step before the image switch:

```bash
docker exec -i churchcrm-db-1 sh -c \
  'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' \
  < src/mysql/upgrade/7.8.7-fork-social-networks.sql
```

The file is idempotent (every `ADD COLUMN` is guarded by `information_schema`),
so running it twice is safe, and 7.8.8 stays free for the upstream release it
belongs to. Rolling back to the old image needs no database restore.

## Build

Build from a clean export of the release branch, never from a working copy:

```bash
git archive --format=tar release/prod-1 | tar -x -C /tmp/churchcrm-build
docker build -f /tmp/churchcrm-build/docker/prod/Dockerfile \
  -t churchcrm-fork:7.8.7-prod1 /tmp/churchcrm-build
```

Three stages run inside the build:

* **assets** (`node:24-bookworm-slim`) runs `npm install` and webpack, because
  `src/skin/v2/` is a build artifact and is not in git (`npm ci` is not usable:
  the released lock file, byte-identical to upstream 7.8.7's, cannot satisfy it);
* **phpdeps** runs on the runtime image, so `composer install --no-dev` and the
  `orm-gen` hook generate the Propel models with exactly the runtime extensions;
* **signatures** writes `admin/data/signatures.json` over the finished tree, so
  the integrity check knows the vendored and compiled files this image ships.

The final stage starts from `churchcrm/crm:7.8.7-php8-apache`, replaces
`/var/www/html` with the fork build, sets
`CHURCHCRM_ICAL_CACHE_DIR=/var/lib/churchcrm-ical-cache`, creates that directory
for `www-data` with mode 0700, and ships `logs/.htaccess` (`deny from all`) so the
application log inside the docroot cannot be downloaded.

`git archive` ships only tracked files, so `.cline*`, `.clinerules`,
`docker/docker-compose.lan.yaml`, `src/vendor/`, `node_modules/` and
`src/skin/v2/` cannot enter the context; `.dockerignore` repeats those rules for
anyone building from a plain checkout.

## Verify a build

```bash
# the application must report 7.8.7
docker run --rm --entrypoint php churchcrm-fork:7.8.7-prod1 -r \
  'require "/var/www/html/vendor/autoload.php"; echo Composer\InstalledVersions::getPrettyVersion("churchcrm/crm"), PHP_EOL;'

# only the fork's own changes may differ from the released image
docker run --rm --entrypoint sh churchcrm-fork:7.8.7-prod1 -c 'ls /var/www/html/plugins/core'
```

## Volumes the container needs

| Mount | Why |
| --- | --- |
| `person-photos` → `/var/www/html/Images/Person` | photos of people |
| `family-photos` → `/var/www/html/Images/Family` | photos of families |
| `./config/Config.php` → `/var/www/html/Include/Config.php` (ro) | database credentials, survives container replacement |
| `./config/uploads.ini` → `/usr/local/etc/php/conf.d/zz-uploads.ini` (ro) | upload limits |
| `./plugins-community` → `/var/www/html/plugins/community` | plugins installed through the admin UI (the Telegram client), so they are no longer lost on recreation |
| `./ical-cache` → `/var/lib/churchcrm-ical-cache` | downloaded calendars; outside the docroot, never backed up |
| `./logs` → `/var/www/html/logs` | application logs for diagnosis (optional) |

The uploaded church logo is a single file, `Images/church-logo.png`. It is
restored into the image at build time from `src/Images/church-logo.png` when the
logo belongs to the release, or mounted on its own
(`./church-logo.png:/var/www/html/Images/church-logo.png:ro`) when it must stay
outside the image. Never mount all of `Images/`: that would hide the shipped
logos, letterhead and login photo.
