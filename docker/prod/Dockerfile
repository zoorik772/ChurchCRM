# syntax=docker/dockerfile:1
# Production image for the «Свет миру» fork of ChurchCRM 7.8.8.
#
# Build ONLY from a clean export of the release branch — never from a working copy:
#
#   git archive --format=tar release/prod-1 | tar -x -C /tmp/churchcrm-build
#   docker build -f /tmp/churchcrm-build/docker/prod/Dockerfile \
#     -t churchcrm-fork:7.8.8-prod1 /tmp/churchcrm-build
#
# A `git archive` export contains no .git, no vendor/, no node_modules/, no
# src/skin/v2/ and no untracked file at all, so the host-only agent files
# (.cline*, .clinerules, docker/docker-compose.lan.yaml) cannot reach the build
# context; .dockerignore repeats the exclusions for anyone who builds from a
# checkout instead.
#
# The application version matches the upstream release, 7.8.8, because
# version_ver in the production database follows the shipped migrations. The
# build counter lives in the image tag (7.8.8-prod1), never in the app version.
# See docker/prod/README.md and docs/development/fork-upstream-upgrades.md.

ARG BASE_IMAGE=churchcrm/crm:7.8.8-php8-apache
ARG NODE_IMAGE=node:24-bookworm-slim
ARG COMPOSER_IMAGE=composer:2

# ── 1. Frontend bundles ────────────────────────────────────────────────────────
# src/skin/v2/ is a build artifact (gitignored), so the image must compile it.
#
# `npm install`, not `npm ci`: the released package-lock.json cannot satisfy npm
# ci (it reports missing @babel/* entries). The committed lock is the upstream
# release's own, so this is a property of the release we build from, not of this
# fork; npm 10 and npm 11 both refuse it. Dependencies still come from the
# ranges in package.json.
FROM ${NODE_IMAGE} AS assets
WORKDIR /build
COPY package.json package-lock.json webpack.config.js tsconfig.json ./
COPY webpack ./webpack
COPY src ./src
RUN npm install --no-audit --no-fund && npm run build:frontend

# ── 1b. Integrity manifest ────────────────────────────────────────────────────
# A named stage, because --from does not expand build arguments.
FROM ${COMPOSER_IMAGE} AS composer-bin

# ── 2. PHP dependencies and generated ORM models ──────────────────────────────
# Built on the runtime image itself so the extensions match exactly. The
# post-autoload-dump hook runs `orm-gen`, which reads orm/schema.xml and writes
# the Propel models into src/ChurchCRM/model.
FROM ${BASE_IMAGE} AS phpdeps
USER root
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
WORKDIR /build
COPY src ./src
COPY orm ./orm
RUN composer install --working-dir=/build/src --no-dev --no-interaction --no-progress --prefer-dist

# ── 2b. Integrity manifest ────────────────────────────────────────────────────
# admin/data/signatures.json is what AppIntegrityService checks the shipped files
# against, so it must describe the vendor tree and the built bundles as well.
FROM ${NODE_IMAGE} AS signatures
WORKDIR /build
COPY package.json ./
COPY scripts/build/generate-signatures-node.js ./scripts/build/
COPY --from=phpdeps /build/src ./src
COPY --from=assets /build/src/skin/v2 ./src/skin/v2
RUN node scripts/build/generate-signatures-node.js

# ── 3. Runtime ────────────────────────────────────────────────────────────────
FROM ${BASE_IMAGE} AS prod

# The ICS cache must live outside the docroot; the plugin refuses to run without
# this variable and never falls back to a path the web server can serve.
ENV CHURCHCRM_ICAL_CACHE_DIR=/var/lib/churchcrm-ical-cache

USER root
RUN mkdir -p /var/lib/churchcrm-ical-cache \
    && chown www-data:www-data /var/lib/churchcrm-ical-cache \
    && chmod 0700 /var/lib/churchcrm-ical-cache

# Replace the released application with the fork build. The docroot is emptied
# first so files that upstream 7.8.8 shipped but this branch no longer has cannot
# survive into the image; the path is inside the image layer, never a host mount.
RUN rm -rf /var/www/html && mkdir -p /var/www/html

COPY --from=phpdeps --chown=33:33 /build/src/ /var/www/html/
COPY --from=assets --chown=33:33 /build/src/skin/v2/ /var/www/html/skin/v2/
# DataTables loads its translated strings from locale/vendor/datatables/<code>.json
# via dataTableLanguageUrl (src/Include/Header.php). webpack.config.js writes that
# directory from node_modules, and it is gitignored, so the git-archive context
# cannot carry it: it exists only in the assets stage. Without it every table shows
# a "DataTables warning: table id=... - i18n file loading error" dialog.
COPY --from=assets --chown=33:33 /build/src/locale/vendor/ /var/www/html/locale/vendor/
COPY --from=signatures --chown=33:33 /build/src/admin/data/signatures.json /var/www/html/admin/data/signatures.json

# The application writes its logs inside the docroot, so the directory ships with
# the same deny-all rule the released image carries — otherwise a log file would
# be downloadable.
RUN mkdir -p /var/www/html/logs \
    && printf 'deny from all\n' > /var/www/html/logs/.htaccess \
    && chown -R www-data:www-data /var/www/html/logs \
    && chmod 0775 /var/www/html

USER www-data

LABEL org.opencontainers.image.title="ChurchCRM fork — Свет миру" \
      org.opencontainers.image.description="ChurchCRM 7.8.8 with the fork localisation, social-network fields and the read-only iCal Feeds plugin" \
      org.opencontainers.image.version="7.8.8"
