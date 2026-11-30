# scout — the image every domain runs from (compose sets the domain in each ENTRYPOINT); the deployment ruled by Q8: Docker on a VPS, `state/` on a mounted volume,
# `scout run --watch` owning its own schedule rather than cron.
#
# GitHub Actions is ruled OUT for running this, explicitly and for a concrete reason: no persistent
# disk means no seen-set, which means re-notifying the entire market on every run. The seen-set is
# not a cache — losing it is a user-visible failure.
#
# Two properties of this project shape the whole file:
#
#   1. **Zero Composer dependencies.** `vendor/` holds only a generated PSR-4 autoloader (~56 KB).
#      That is not minimalism for its own sake: the container this was built in 403s Composer's dist
#      source, and installing PHPUnit from source produced a 2.6 GB `vendor/`. So there is no
#      `composer install` here — `dump-autoload` generates the map offline and needs no network.
#   2. **`vendor/` is gitignored**, so the image MUST generate it. Copying a host `vendor/` in would
#      make the image depend on whatever the developer last ran locally.
#
# One ARG for all three stages: the dev image the gates run in and the runtime image the watchers run
# must be the same PHP, and two literal tags can drift apart on a rebuild of only one of them.
# The tag is `-nts`, not `-cli`: from 8.6 Docker Library's `-cli` tag is a ZTS build (8.5-cli was NTS,
# measured 2026-11-30), and the watchers and CI's setup-php are NTS. `php:8.5-nts` does not exist, so
# a rollback to 8.5 also means `-cli` here (and composer.json's `php` floor). tests/test-in-docker.sh
# asserts both images are NTS and load every `ext-*` in composer.json.
ARG PHP_VERSION=8.6
FROM php:${PHP_VERSION}-nts AS build

# Composer is needed only to write the autoload map, so it never reaches the runtime image.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
COPY src/ ./src/

# `--no-dev` on purpose: the runtime image has no test suite in it, so the `Scout\Tests\`
# PSR-4 entry would map a namespace whose files are absent. (Locally the opposite is true and
# omitting `--dev` silently breaks the corpus suite — see CLAUDE.md § Gotchas.)
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction

# ── dev ───────────────────────────────────────────────────────────────────────────────────────────
# The toolchain every gate runs in (`compose.dev.yaml`, `tools/in-docker.sh`): the host needs Docker
# and nothing else. It sits BEFORE the runtime stage on purpose — `docker compose build` with no
# `target:` builds the LAST stage, and that must stay the runtime image the watchers run.
#
# `php:8.6-nts` ships none of what the gates call, measured: no git (test-backup-state, the deploy
# verifier's tests), sqlite3 (backup-state.sh), gpg (fetch-phpunit.sh verifies a signature with it),
# jq, python3 + PyYAML (test-ci-workflow and drift-scan skip or die without them), shellcheck or
# yamllint. `dirmngr` was needed to fetch the PHPUnit signing key from a keyserver; since 2026-11-16
# the keys are committed at tools/keys/ and fetch-phar.sh asks no keyserver (it refuses a signature it
# cannot check), so dirmngr is kept only as gpg's own companion. A gate whose tool is missing SKIPS rather than failing, so each one is installed here —
# an image without them would report green for checks that never ran.
FROM php:${PHP_VERSION}-nts AS dev
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates dirmngr git gnupg jq python3 python3-yaml shellcheck sqlite3 unzip yamllint \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure mbstring --disable-mbregex \
    && docker-php-ext-install -j"$(nproc)" mbstring pcntl
# An arbitrary uid has no passwd entry and so no writable $HOME; compose sets HOME explicitly.
ENV TZ=Europe/Paris

# ── runtime ───────────────────────────────────────────────────────────────────────────────────────
FROM php:${PHP_VERSION}-nts

# The extensions the code actually uses, verified against the source rather than copied from
# `composer.json` — which understated them until 2026-08-22:
#
#   curl        CurlHttpClient
#   dom         HtmlSource, via PHP 8.4+'s `Dom\HTMLDocument`
#   pdo_sqlite  the store
#   openssl     `tls://` stream sockets — BOTH the hand-rolled IMAP client and SmtpTransport
#   mbstring    Text folding, throughout the classifier
#   pcntl       clean shutdown
#
# **`php:8.6-nts` ships every one of them except `mbstring` and `pcntl`** (checked with `php -m`
# against the image, not assumed), so only those two are built here. `php:8.5-cli` bundled `mbstring`
# and 8.6 does not — measured 2026-11-30, the ONLY line `php -m` differs by — and the first 8.6 image
# built cleanly and then failed every watcher at startup on `mb_check_encoding()`; tests/test-in-docker.sh
# now checks both images against composer.json's `ext-*`. `--disable-mbregex` because no code calls
# `mb_ereg*` (git grep, same day), so the oniguruma library 8.5's build carried is not needed. The first version of this file installed the
# lot, and the build FAILED: `docker-php-ext-install dom` recompiles the extension, and PHP 8.4+'s
# DOM parses HTML5 through **lexbor**, whose headers are not in the image — `fatal error:
# lexbor/html/parser.h: No such file or directory`. Reinstalling an extension the base image already
# provides is not a harmless belt-and-braces; here it replaced a working DOM with a broken build.
#
# NOT ext-imap: PHP unbundled it in 8.4, and `ImapMailbox` is hand-rolled on stream sockets for
# exactly that reason. Adding it would be cargo cult.
#
# `pcntl` needs no external library. WatchLoop guards its absence, but a deployed watcher that
# cannot finish the pass in flight on SIGTERM produces duplicate notifications on every redeploy —
# so it belongs in the image even though the code survives without it.
RUN docker-php-ext-configure mbstring --disable-mbregex \
    && docker-php-ext-install -j"$(nproc)" mbstring pcntl

# Q34: a container without TZ runs UTC, so the 08:00 digest silently becomes 10:00 Paris in summer.
# `bin/scout` reads this; the default here matches `.env.example` and compose can override it.
ENV TZ=Europe/Paris

WORKDIR /app

COPY --from=build /app/vendor/ ./vendor/
COPY src/ ./src/
COPY bin/ ./bin/
COPY config/ ./config/
COPY composer.json ./

# The fixture source is SHIPPED, deliberately — and it is `enabled: false` since 2026-08-22, which
# changes why rather than whether. It is ~4 KB, needs no network and no credentials, and it means a
# fresh VPS can prove the whole pipeline (fetch → map → classify → criteria → dedup → store →
# notify) before a single landlord is polled: `scout --domain=rent doctor --source=fixture_demo`, which force-runs
# a disabled source. Omit the file and that command — the first one README hands a new operator —
# fails on a box where nothing else is wrong.
COPY tests/fixtures/rent/fixture_demo/ ./tests/fixtures/rent/fixture_demo/

# `state/` is the MOUNTED VOLUME (Q8): the seen-set, the price history, the run log, the Q27
# heartbeat marker and `rent-last-refusal.txt`. Created here so the image runs even unmounted — but see
# Q36: an empty seen-set makes `run` REFUSE rather than notify the entire back catalogue, which is
# precisely what a forgotten volume looks like.
RUN mkdir -p /app/state

# Non-root. Nothing here needs privilege, and the one writable path is the volume.
RUN useradd --system --create-home --uid 10001 scout \
    && chown -R 10001:10001 /app
# Numeric, not the name: a host that maps the container's filesystem (a bind-mounted `state/`, which
# is exactly what Q8 prescribes) resolves a numeric id without needing the name to exist there.
USER 10001:10001

# No HEALTHCHECK, deliberately. Q27's heartbeat IS the liveness mechanism and it reports through a
# notification channel the operator actually reads; a container healthcheck polling the marker file
# would fight the 24 h interval and report to a dashboard nobody is watching. One guarantee, one
# implementation.

ENTRYPOINT ["php", "/app/bin/scout"]
CMD ["help"]
