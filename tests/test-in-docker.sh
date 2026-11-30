#!/usr/bin/env bash
# Proves the dev toolchain (Dockerfile `dev` stage, compose.dev.yaml, tools/in-docker.sh) still gives
# the guarantees the "Run everything in Docker" rule rests on. Each property below was a way the setup
# could look right and be wrong:
#
#   - the runtime image must stay the LAST stage, or `docker compose build` ships a toolchain image to
#     the watchers;
#   - the dev service must NOT live in the watchers' compose project, or tools/verify-deploy.sh reads a
#     test container as a leftover and a redeploy's --remove-orphans can kill it;
#   - `state/` must be masked inside, so no test can write to the live seen-set;
#   - every tool a gate calls must be PRESENT, because a gate whose tool is missing skips and reports
#     green;
#   - files written into the mount must stay owned by the invoking user.
#
# Needs docker and the built image (`docker compose -f compose.dev.yaml build dev`); aborts rather than
# passing vacuously without them.
set -uo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root" || exit 2

pass=0 fail=0
ok() { pass=$((pass + 1)); printf '  ok   %s\n' "$1"; }
no() { fail=$((fail + 1)); printf '  FAIL %s\n' "$1"; }
check() { local d="$1"; shift; if "$@" >/dev/null 2>&1; then ok "$d"; else no "$d"; fi; }

command -v docker >/dev/null 2>&1 || { printf 'docker introuvable — le test serait vide\n' >&2; exit 2; }
docker image inspect scout-dev:local >/dev/null 2>&1 \
  || { printf 'image scout-dev:local absente — docker compose -f compose.dev.yaml build dev\n' >&2; exit 2; }

printf '\n  static\n\n'
last_from="$(grep -E '^FROM ' Dockerfile | tail -1)"
check "the LAST Dockerfile stage is the runtime image, not dev" \
  bash -c '! grep -qE " AS dev$" <<<"$1"' _ "$last_from"
check "a dev stage exists" grep -qE '^FROM php:\$\{PHP_VERSION\}-nts AS dev$' Dockerfile
check "compose.dev.yaml has its own project name (not the watchers')" grep -qE '^name: scout-dev$' compose.dev.yaml
check "compose.yaml is not given a dev service" \
  bash -c '! docker compose config --services | grep -qx dev'
check "compose.yaml still declares exactly the three watchers" \
  bash -c '[ "$(docker compose config --services | sort | tr "\n" " ")" = "car-scout job-scout rent-scout " ]'
check "the dev service injects no env_file into the environment" \
  bash -c '! docker compose -f compose.dev.yaml config --format json | jq -e ".services.dev.env_file" >/dev/null'
# HEAD, not the index: this repo sets core.fileMode=false, so a pathspec commit records 100644 while
# `git ls-files -s` (the index) already says 100755 — the check passed on a wrapper a clone could not run.
check "the wrapper is committed executable (mode in HEAD)" \
  bash -c '[ "$(git ls-tree HEAD -- tools/in-docker.sh | cut -c1-6)" = 100755 ]'

printf '\n  behavioural — inside the container\n\n'
run() { SCOUT_UID="$(id -u)" SCOUT_GID="$(id -g)" tools/in-docker.sh "$@"; }

tools_missing="$(run bash -c 'for t in php composer dirmngr git sqlite3 jq python3 gpg shellcheck yamllint curl sha256sum; do command -v $t >/dev/null || printf "%s " $t; done' 2>/dev/null)"
[[ -z "$tools_missing" ]] && ok "every tool a gate calls is present" || no "missing tools: $tools_missing"
check "PyYAML importable (test-ci-workflow skips its checks without it)" run python3 -c 'import yaml'
check "gpg can create its keyring in the mapped home" run gpg --batch --list-keys
check "pcntl is loaded (the watcher's clean shutdown)" run php -r 'exit(extension_loaded("pcntl") ? 0 : 1);'

# EVERY ext-* composer.json requires, in BOTH images, read from composer.json rather than listed here.
# php:8.5-cli bundled mbstring and php:8.6-cli does not (measured 2026-11-30): the 8.6 bump built
# cleanly, and every watcher then died at startup on `mb_check_encoding()` undefined, in a restart loop.
# Nothing checked the image against the declared requirements, and composer's platform check is not
# generated here. The runtime image is required, not skipped: a skipped check here is how that shipped.
read -ra exts < <(python3 -c 'import json; print(" ".join(k[4:] for k in json.load(open("composer.json"))["require"] if k.startswith("ext-")))')
(( ${#exts[@]} > 0 )) && ok "composer.json declares its ext-* requirements (${exts[*]})" || no "no ext-* read from composer.json — the two checks below would be vacuous"
# The probe must PRINT a sentinel to pass: compose writes container chatter on stderr, so stderr is
# dropped, and a php that died would otherwise print nothing and read as "nothing missing".
probe='$m = []; foreach (array_slice($argv, 1) as $e) { if (!extension_loaded($e)) { $m[] = $e; } } echo $m === [] ? "ALL-LOADED" : "missing: " . implode(" ", $m);'
dev_got="$(run php -r "$probe" -- "${exts[@]}" 2>/dev/null)"
[[ "$dev_got" == ALL-LOADED ]] && ok "the dev image loads every ext-* composer.json requires" || no "dev image: ${dev_got:-probe printed nothing}"
if docker image inspect scout:local >/dev/null 2>&1; then
  rt_got="$(docker run --rm --entrypoint php scout:local -r "$probe" -- "${exts[@]}" 2>/dev/null)"
  [[ "$rt_got" == ALL-LOADED ]] && ok "the runtime image scout:local loads every ext-* composer.json requires" || no "runtime image scout:local: ${rt_got:-probe printed nothing}"
else
  no "runtime image scout:local absent — docker compose build (this check must not pass by skipping)"
fi
# NTS in both images. Docker Library's `php:8.6-cli` tag is a ZTS build (8.5-cli was NTS; measured
# 2026-11-30); the watchers have always run NTS and CI's setup-php is NTS, so `-nts` is the base tag.
nts='echo PHP_ZTS ? "ZTS" : "NTS";'
[[ "$(run php -r "$nts" 2>/dev/null)" == NTS ]] && ok "the dev image is an NTS build" || no "the dev image is not NTS"
[[ "$(docker run --rm --entrypoint php scout:local -r "$nts" 2>/dev/null)" == NTS ]] && ok "the runtime image is an NTS build" || no "the runtime image is not NTS"

host_uid="$(id -u)"
[[ "$(run id -u 2>/dev/null)" == "$host_uid" ]] && ok "the container runs as the invoking uid" || no "uid not mapped"

marker="state/.in-docker-probe-$$"
touch "$marker"
inside="$(run bash -c "ls -A state | grep -c in-docker-probe" 2>/dev/null | tr -d '[:space:]')"
rm -f "$marker"
[[ "$inside" == 0 ]] && ok "state/ is masked: a file on the host is not visible inside" || no "state/ visible inside (saw $inside)"

run bash -c 'touch state/x-written-inside' >/dev/null 2>&1
[[ ! -e state/x-written-inside ]] && ok "a write into masked state/ never reaches the host" || { no "a write reached the host state/"; rm -f state/x-written-inside; }

probe="var/.in-docker-owner-$$"
mkdir -p var
run bash -c "touch $probe" >/dev/null 2>&1
[[ "$(stat -c %u "$probe" 2>/dev/null)" == "$host_uid" ]] && ok "a file written into the mount is owned by the invoking user" || no "wrong owner on a written file"
rm -f "$probe"

# A clone without state/ (gitignored, so every fresh clone): the tmpfs mountpoint must not be created
# on the host as root. Runs in a scratch copy of the two files the wrapper needs.
fresh="$(mktemp -d)"
mkdir -p "$fresh/tools" && cp compose.dev.yaml "$fresh/" && cp tools/in-docker.sh "$fresh/tools/"
( cd "$fresh" && tools/in-docker.sh true ) >/dev/null 2>&1
if [[ "$(stat -c %u "$fresh/state" 2>/dev/null)" == "$host_uid" ]]; then ok "a clone with no state/ gets it owned by the invoking user, not root"; else no "state/ created with the wrong owner on a fresh clone"; fi
rm -rf "$fresh" 2>/dev/null

check "git sees the repo as the host does (same HEAD)" \
  bash -c '[ "$(git rev-parse HEAD)" = "$(SCOUT_UID=$(id -u) SCOUT_GID=$(id -g) tools/in-docker.sh git rev-parse HEAD)" ]'
check "the exit status of the wrapped command is propagated" \
  bash -c '! SCOUT_UID=$(id -u) SCOUT_GID=$(id -g) tools/in-docker.sh bash -c "exit 3"'

printf '\n  %d passed, %d failed\n' "$pass" "$fail"
[[ $fail -eq 0 ]]
