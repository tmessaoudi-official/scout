---
paths:
  - "tools/**"
  - "Dockerfile"
  - "compose*.yaml"
  - "composer.json"
  - ".github/**"
---

# scout gotchas — toolchain (the PHARs, the dev image, Composer)

Moved verbatim from the unscoped `.claude/rules/tooling.md` on 2026-11-30 (`docs/plans/instruction-budget.plan.md`): these bite only while working on `tools/`, the Dockerfile, compose or CI. `tooling.md` keeps a pointer for the Composer entry; the in-docker `env` rule also stays always-loaded in CLAUDE.md § "Common workflows". New lessons about the toolchain go HERE.

- **Composer cannot install anything here, and that shaped the toolchain.** The container's egress
  policy returns **403 on `codeload.github.com` and on `api.github.com/.../zipball`**, which is where
  Composer fetches dists from. `git clone` over HTTPS *is* allowed, so `--prefer-source` works — but
  it pulls full git histories, and installing PHPUnit that way produced a **2.6 GB `vendor/`** for a
  test runner. The project therefore has **zero Composer dependencies**; `vendor/` holds only the
  generated autoloader (56 KB) and the runner is PHPUnit's official PHAR at `tools/phpunit.phar`
  (6 MB, gitignored, fetched from `phar.phpunit.de`, which is not blocked). Do not "fix" this by
  adding a dev dependency. Per `/root/.ccr/README.md`, a 403 from the proxy is reported, not routed
  around.
- **In the dev image an uncreated `HOME` silently downgrades `fetch-phpunit.sh` to "signature UNVERIFIED" (2026-10-03).** With
  `HOME=/tmp/home` not existing, gpg dies (`can't create directory '/tmp/home/.gnupg'`) and the script falls back to the pinned
  sha256 alone, still exiting 0. Found only by running the chain on a FRESH clone: every earlier run reused a host-fetched
  `tools/phpunit.phar`. `compose.dev.yaml` now mounts a per-container tmpfs home owned by the mapped uid, and
  `tests/test-in-docker.sh` asserts gpg can create its keyring. The same fresh clone showed Docker creating a missing `state/`
  mountpoint ON THE HOST as root, so `tools/in-docker.sh` runs `mkdir -p state` first.
  **Superseded 2026-11-16 (`docs/plans/archive/cloud-readiness.plan.md` B):** `tools/fetch-phar.sh` now verifies in its own
  throwaway `GNUPGHOME` against the key committed at `tools/keys/`, asks no keyserver, and REFUSES a missing or uncheckable
  signature, so the UNVERIFIED fallback this entry describes no longer exists. Why: dirmngr ignores `SSL_CERT_FILE`, so a
  cloud session behind a TLS-re-terminating proxy could only ever have taken that fallback.
- **`tools/in-docker.sh` forwards NO host environment variable (2026-10-08).** `SABOTAGE_FILTER=… tools/in-docker.sh bash
  tests/sabotage-check.sh` drops the filter silently and starts the FULL ledger (hours) under the default 300 s per-case timeout,
  which the dockerised suite (~3 min) brushes against; written after the wrapper, `tools/in-docker.sh SABOTAGE_FILTER=… bash …`
  makes `docker` try to execute the assignment. Put `env` INSIDE: `tools/in-docker.sh env SABOTAGE_FILTER='…'
  SABOTAGE_SUITE_TIMEOUT=1500 bash tests/sabotage-check.sh`. The same holds for every variable a test or tool reads.
- **`SSL_CERT_FILE` ADDS a CA for curl, it does not replace the system store; gpg's dirmngr ignores it (2026-11-16).**
  In the dev image curl keeps `/etc/ssl/certs` as its capath, so a probe "does curl still reach a public host with an
  UNRELATED CA in `SSL_CERT_FILE`" answers rc 0 and proves nothing. Prove an extra-CA wiring against a local TLS server
  whose certificate is signed ONLY by a throwaway CA (`openssl s_server`): rc 0 with the overlay, rc 60 without. And a
  bogus `SSL_CERT_FILE` left `gpg --recv-keys` working, so dirmngr cannot be taught a proxy CA; that is why
  `tools/fetch-phar.sh` verifies against the keys committed at `tools/keys/` (`docs/plans/archive/cloud-readiness.plan.md` B).

## From CLAUDE.md § "Run everything in Docker" (2026-11-30, the full text; CLAUDE.md keeps the summary)

What stays on the host, and why: `tools/verify-deploy.sh` and `docker compose …` (they ARE the Docker
client), `tools/backup-state.sh` (it copies the live `state/`, which the dev image masks so no test
can write to the seen-set), the Claude hooks in `.claude/hooks/` (their `python3` is hook-protocol JSON
plumbing, and a fail-open tripwire must not depend on the Docker daemon being up), and CI, which keeps
`setup-php` on purpose: its PCRE2 is 10.42 against the image's 10.44, and that divergence is what caught
the variable-length lookbehind (§ `.claude/rules/tests.md`). The image's PHP version is one build ARG
(`PHP_VERSION`) shared by all three Dockerfile stages, so dev and the watchers cannot drift apart. A dev service lives in `compose.dev.yaml`
under its own project name, never in `compose.yaml`: `tools/verify-deploy.sh` classifies every container
carrying the watchers' project labels, and a redeploy runs `--remove-orphans`.
