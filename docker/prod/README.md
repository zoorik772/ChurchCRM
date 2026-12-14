# Production image: `churchcrm-fork:7.8.8-prod1`

The church CRM runs this image instead of `churchcrm/crm:7.8.8-php8-apache`. It
carries the fork's localisation (English + Russian, Russian by default), the
messenger plugin, the person/family social-network fields and the read-only iCal
Feeds plugin. Everything else is the released 7.8.8 code, unchanged.

## Version policy: the app version is the upstream release

`src/composer.json` says 7.8.8 and the image ships that number unchanged. When
`version_ver` in the database is older, the first request after the container
replacement upgrades the database from `src/mysql/upgrade.json` on its own — one
script per request — and records 7.8.8. The fork's own migration is registered in
that file (block `current`, `/mysql/upgrade/7.8.8-fork-social-networks.sql`), so
no manual SQL step exists any more.

The fork build counter lives outside the application: in the image tag
(`7.8.8-prod1`), in the git tag on `release/prod-1` (`prod-YYYYMMDD`) and in
`docs/FORK-CHANGES.md`. Why a suffix in the version string breaks the updater:
`docs/development/fork-upstream-upgrades.md`, section 2.

Rolling back to an older image requires restoring the database together with it:
the older code sees a newer database and closes the site.

## Build

Build from a clean export of the release branch, never from a working copy:

```bash
mkdir -p /tmp/churchcrm-build-788
git archive --format=tar release/prod-1 | tar -x -C /tmp/churchcrm-build-788
docker build -f /tmp/churchcrm-build-788/docker/prod/Dockerfile \
  -t churchcrm-fork:7.8.8-prod1 /tmp/churchcrm-build-788
```

Three stages run inside the build:

* **assets** (`node:24-bookworm-slim`) runs `npm install` and webpack, because
  `src/skin/v2/` is a build artifact and is not in git (`npm ci` is not usable:
  the upstream release lock file cannot satisfy it);
* **phpdeps** runs on the runtime image, so `composer install --no-dev` and the
  `orm-gen` hook generate the Propel models with exactly the runtime extensions;
* **signatures** writes `admin/data/signatures.json` over the finished tree, so
  the integrity check knows the vendored and compiled files this image ships.

The final stage starts from `churchcrm/crm:7.8.8-php8-apache`, replaces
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
# the application must report the release number
docker run --rm --entrypoint php churchcrm-fork:7.8.8-prod1 -r \
  'require "/var/www/html/vendor/autoload.php"; echo Composer\InstalledVersions::getPrettyVersion("churchcrm/crm"), PHP_EOL;'

# the fork migration is in the image and registered for the automatic upgrade
docker run --rm --entrypoint sh churchcrm-fork:7.8.8-prod1 -c \
  'ls /var/www/html/mysql/upgrade/7.8.8-fork-social-networks.sql; grep -o 7.8.8-fork-social-networks.sql /var/www/html/mysql/upgrade.json'

# only the fork's own changes may differ from the released image
docker run --rm --entrypoint sh churchcrm-fork:7.8.8-prod1 -c 'ls /var/www/html/plugins/core'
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
