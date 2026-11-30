# CLAUDE.md — scout

> This file holds the RULES for how Claude delivers code here — quality, carefulness, gates, and the
> eligibility boundary that governs this whole project. The product itself (spec, decisions, open
> questions) lives in `spec/` and `docs/`. Boundary test before adding anything: *does Claude need this
> to deliver correct code?* If not, it belongs in `docs/`, not here.

scout is a **self-hosted watcher for rental listings in Île-de-France**. It polls institutional
landlords, ingests private-portal alert emails over IMAP, classifies every listing by French housing
**tenure type**, filters and scores it against personal criteria, and pushes a notification within
minutes of publication. Single language, single user, single machine. CLI plus push notifications —
**no web UI**, by design.

The full specification is [`spec/PROJECT_BRIEF.md`](spec/PROJECT_BRIEF.md). It is the source of truth
for the product, and **every constraint in it is a ruling**, not a draft to be improved on. Read it
before touching anything under `src/`.

Status: the rent, car and job domains run as three watchers (rent-scout, car-scout, job-scout); eight rent
sources are live; the store is schema v12; the corpus is 154 cases. Open inputs, not code: AL'in (needs a
DevTools cURL capture — hard rule 1) and AutoScout24 (no alert has ever arrived). History and per-feature
records: `docs/ENGINEERING-NOTES.md`; the full status paragraph → `.claude/rules/architecture.md`.

`scout --domain=rent doctor`, `scout --domain=rent dump`, `scout --domain=rent run --once/--seed`, `scout --domain=rent test-notify`, `scout --domain=rent digest` and
`scout --domain=rent reclassify` all work end to end today.

**Status narrative — the dated rulings** (full text: [`docs/ENGINEERING-NOTES.md`](docs/ENGINEERING-NOTES.md)
§ "Status narrative moved out of CLAUDE.md (2026-10-02)"). Their one-line digests moved on 2026-11-30 into the
path-scoped rules of the code each describes: `.claude/rules/rent.md` (eight), `.claude/rules/health.md` (the
Q34 daily floor) and `.claude/rules/tests.md` (CI and the nightly). Read the matching entry before changing
the behaviour it describes.

## Engineering notes — moved to docs

The dated engineering records that filled 1,554 lines of this file were moved verbatim to
[`docs/ENGINEERING-NOTES.md`](docs/ENGINEERING-NOTES.md) on 2026-09-28 (review-remediation 5.4), per the
boundary test at the top of this file. Each records why
the code is shaped the way it is, usually after a defect — **read the matching note before changing the
behaviour it describes.** Its sections are its headings (`grep -n '^##' docs/ENGINEERING-NOTES.md`); the
last, § "Status notes accreted after the transit section", holds seloger (source #5), the car and job domains,
Q27 liveness, the test seams, the Q36 flood guard and the closed sabotage gaps.

Standing rulings recorded there and nowhere else in this file (the `!!` threshold 50, `push_min_score` 55, commute
OFF except on the developer's machine, the personal mailbox, `brand_avoid` stems, auction urgency and hail, the
job no-HTML warning) → `.claude/rules/architecture.md` § "Standing rulings". The one that binds before any file is read:

- **`src/phorj/` is ON INDEFINITE HOLD** (developer ruling, 2026-08-19) — do not start it; § Status notes.

---

## ⛔ The one non-negotiable rule

> **`logement social` (PLAI, PLUS) must NEVER be surfaced as a match.**

This is not a config toggle bolted on at the end. It is a first-class domain concept with its own
module (`src/php/Rent/Core/TenureClassifier.php` + `Tenure.php`), its own test suite, and a
**fail-closed default**. It is an
**eligibility fact**, not a ranking preference: the user is not eligible, so a social-housing false
positive is not a slightly-wrong result — it is a wasted application and the reason a user stops
trusting the tool.

Concretely, when working in this repo:

- The excluded set — `PLAI`, `PLUS`, `PLS`, `ANRU`, `ANAH`, `conventionné` absent an explicit
  intermediate label — is **not user-overridable**. Do not add a config key, flag, env var or default that can
  re-enable them. Such a key is a P0 finding even if nothing currently sets it.
- If the classifier's confidence is `< 0.6` **and** the source is known to mix social and intermediate
  stock → tenure is `UNKNOWN`, and the listing goes to the low-priority *"à vérifier"* digest. It must
  **never** be emitted as a match.
- **The digest has two entrances (a tenure doubt, and Track 1f's price-per-m² branch), so its title may only
  claim the clause EVERY entry earned.** `Core/DigestCause` is the discriminator and `Verdict::digest()` takes
  it with **no default**, so a third route cannot inherit the §1 clause by omission. Detail →
  `.claude/rules/rent.md` § "§1 — the digest's two entrances".
- Bias every ambiguous decision toward *not notifying*. A missed listing is annoying; a
  social-housing false positive makes the tool untrustworthy, which is worse.
- Never weaken a classifier test to make a change pass. If a fixture goes red, the classifier
  regressed — fix the classifier, not the fixture. A skipped, xfailed, deleted or relabelled fixture
  is P0 unless the old label was demonstrably wrong and the evidence is in the commit message.
- `.claude/hooks/tenure-guard.sh` is a **tripwire on this rule, not a guarantee** — it greps, it does
  not reason. It runs PostToolUse and exits 2 when it fires, feeding its warning back into the turn.
  If it fires, stop and explain the change before continuing. A clean run proves nothing.

---

## Routing

Work here is handled with the **global reasoning framework** (`~/.claude/CLAUDE.md`) — the 8-phase
workflow, the four-dimension Completion Gate, evidence grades, the anti-bandaid gate. That framework
is the developer's own persistent install; this repo never writes it — the container-era
`scripts/claude-bootstrap/` reinstaller was removed 2026-08-18. On any conflict, **this file wins**.

Repo-native slash skills live in `.claude/skills/` and reviewer agents in `.claude/agents/`; both are
read in place, nothing is installed. `ls .claude/skills/` is the authoritative list — a count written
in prose drifts, so none is written here.

## Questions — `AskUserQuestion`, sparingly

Questions to the developer use the **`AskUserQuestion` tool**, per the global framework: options with
the recommended one FIRST (labelled, with its reason) and a visible *"none of these / challenge the
premise"* escape. Protocol: the global `/ask-human` skill, § "Question quality"; this repo's additions
(mandatory cases, a worked example): `.claude/skills/scout-ask-human/SKILL.md` (renamed from
`ask-human` 2026-08-18 — a repo skill may not share a global skill's name).

**Mode — the global `~/.claude/CLAUDE.md` § Mode decides what stops** (developer rulings 2026-09-27,
2026-11-15). The mode belongs to the `ah` gate family for this tree: read it with
`bash ~/.claude/bin/project-state.sh --tier 0 | jq -r .identity.mode` or `/next`, never from prose here. In
**spec** mode the size and plan gates ask; the per-gate tier question does not (§ Certification ladder). In
**both** modes a mid-task ambiguity takes the recommended option, logged `ASSUMED (review)` in the plan's
Decisions Log (D-7 overrides the global spec row here); confident picks (`cf`), when armed, replace that
rule; output parity holds. Both still stop for `/scout-ask-human`'s mandatory cases — a user-visible
product decision, anything that would weaken an invariant below, a destructive step. **Never ask whether
to weaken the social-housing exclusion** — ask *how* to satisfy it.

**No interrupts mid-task; one closing question** (D-7, 2026-10-08, both modes): a turn that finishes its
work closes with ONE `AskUserQuestion` ("what next?"), never a prose offer; an armed keep-going toggle wins.
Full text of both rulings → `.claude/rules/claude-config.md`.

Every unanswered question is also written to `docs/OPEN-QUESTIONS.md` with the default that applies if
it stays unanswered. A question asked only in chat is lost at the next session.

---

## Domain glossary — read this carefully

Tenure is a property of the **listing**, not of the **source**. In'li looked pure LLI and is not (hydrating its
listings proved it), and CDC Habitat, Vilogia, Immobilière 3F and Seqens publish social *and* intermediate stock on the same pages, sometimes
in the same result set.

| Term | Meaning | In scope? |
|---|---|---|
| **LLI** — Logement Locatif Intermédiaire | Ordonnance 2014-159. Rent capped ~10–20% below market. Income ceilings exist but are far above social housing. Zones A bis / A / B1 only. Allocated **directly by the landlord** — no commission, no SNE number. | **YES — primary target** |
| **PLS** — Prêt Locatif Social | Highest tier of *social* financing. High ceilings, often marketed alongside intermediate stock. Was genuinely ambiguous; the Q4 answer settled it. | **NEVER** — ruled 2026-08-06 (Q4) |
| **PLUS** — Prêt Locatif à Usage Social | Mainstream social housing. Requires SNE registration (numéro unique), allocated by commission d'attribution. | **NEVER** |
| **PLAI** — Prêt Locatif Aidé d'Intégration | Very-low-income social housing. | **NEVER** |
| **LIBRE** | Private market rate, no cap, no income condition. SeLoger / Leboncoin / PAP / Bien'ici / agencies. | **YES** — ruled 2026-08-06 (Q4), a full match on its own track |
| **ANRU / ANAH / conventionné** | Various subsidised schemes (ANRU is the urban-renewal agency, not a regime: its label is read for the social stock it finances). Treat as social unless explicitly labelled intermediate. | **NEVER** |

Classifier signal priority (highest → lowest confidence). A lower-priority signal must never override a
higher one:

1. **Explicit structured field** — `financement`, `typeProduit`, `categorie`. Worth real effort to find.
2. **Explicit label in text** — `logement intermédiaire`, `LLI`, `loyer intermédiaire`, `PLS`, `PLUS`,
   `PLAI`, `logement social`, `conventionné`. Must match accent- and case-insensitively.
3. **Procedural tells** — `numéro unique d'enregistrement`, `SNE`, `commission d'attribution` (and its
   post-ELAN acronym `CALEOL`, CCH L441-2),
   `demande de logement social` ⇒ strong social signal. `sans condition de commission` or a
   direct-booking flow ⇒ intermediate signal. The cheapest reliable discriminator the domain offers.
4. **Plafonds de ressources** — compare quoted ceilings against known LLI vs PLUS/PLAI bands for the zone.
5. **Source default** — lowest confidence, used only when nothing else fires. An **absent** signal must
   *lower* confidence, never silently inherit `default_tenure` at full confidence.

**Tier 5 has a substitution in front of it: `Core/LandlordRegistry`** (2026-09-01, `dede8ac`). It is not a
sixth tier: a private-portal card whose advertiser names itself a bailleur is judged with **that landlord's**
profile, and it **only ever tightens** (`stricterOf()`). Its four load-bearing properties (the per-source
`advertiser_pattern`, a broken pattern being silent in the §1 direction, `effectiveProfile()`'s shortcut and
the load-time refusal it depends on) → `.claude/rules/rent.md` § "LandlordRegistry".

---

## Architecture

Single repo, **two languages** (developer ruling 2026-08-06; the phorj twin of the pure core is ON INDEFINITE
HOLD, § "Engineering notes"), layered, with **adapters as the only site-specific code**. PHP is **8.6** (NTS),
no runtime dependencies, PSR-4 `Scout\` → `src/php/`; the runner is PHPUnit's official PHAR (`README.md`
§ Getting started). One line per layer; the full table, the `Source` interface and its health contract moved
on 2026-11-30 to `.claude/rules/architecture.md` (loads when you read `src/**`, `config/**` or `bin/**`):

- `src/php/Cli/` — `Scout`, the `--domain=<slug>` dispatcher, which NEVER defaults: `bin/scout --domain=rent|car|job …`
- `src/php/Core/` — what no domain owns; `RunStore` holds the run log and health, and
  `SourceHealthService::of($source, $now)` (a required clock) is the ONLY way to read a source's health
- `src/php/Rent/`, `src/php/Car/`, `src/php/Job/` — the three domains; their SQLite stores are PHP-only
- `src/php/Adapters/` and `src/php/Rent/Adapters/` — the ONLY site-specific code
- `config/<domain>/` — `criteria.json` + `sources.json`, **JSON, not YAML** (Q22); `_`-prefixed keys are
  comments, any other unknown key is a validation error; a gitignored `criteria.local.json` overrides
- `tests/fixtures/<domain>/<source>/` — frozen payloads, offline, no network in CI;
  `tests/fixtures/rent/tenure/corpus.json` is language-neutral

**Adding a source must be config-only in the common case** (`/add-source`). No source has needed a bespoke
adapter directory: if you find yourself writing site code, say why config was not enough — having to is the
finding. `prototype/scout.py` is **not the architecture**: superseded reference material, never authority.

---

## Hard rules for this repo

1. **Never write an endpoint or API path from memory.** Verify it against the live site first.
   `prototype/sources.yaml` still carries `REMPLACER` placeholders for exactly this reason. A source
   marked `enabled: true` with an unverified URL is a finding.
2. **Source health is not optional.** The classic silent failure is a broken selector returning zero
   results forever while the user concludes the market is quiet. Persist last-success, last-count and a
   rolling 7-day mean per source; alert `SOURCE_BROKEN` after 3 consecutive empty runs against a
   non-zero baseline; warn on a >70% drop. An alert that is computed and never sent is worse than none.
3. **An exception must not become an empty list.** `except Exception: return []` converts a loud
   breakage into a silent one — the exact thing rule 2 exists to prevent. This is the single
   highest-frequency defect class in this codebase; the prototype commits it.
4. **Private portals: email-alert ingestion is the primary path**, not a workaround. It is within ToS,
   defeats anti-bot entirely because there is no bot, is *faster* than polling (alerts fire on
   publication), and does not break on markup changes. Direct scraping is opt-in, disabled by default,
   `legal_risk: true`, and must **refuse to run** without an explicit flag.
5. **No CAPTCHA solving, proxy rotation, or fingerprint spoofing. Ever.** Respect `robots.txt`,
   identify honestly in the User-Agent, keep request rates low with jitter. Never propose any of these
   as a fix for a blocked source — propose the email-alert route instead.
   `demande-logement-social.gouv.fr` and Bienvéo are **out of scope entirely** (social-housing
   channels — they violate §1).

   **`robots.txt` is enforced at RUNTIME (since 2026-08-21).** A `null` robots does not mean "check later", it
   means "never check" — so `RentScout::robotsFor()` returns a fail-closed verdict rather than `null`. Status
   table: a 2xx parses only if it looks like a robots file (a markup type or a body starting `<` or `{` fails
   closed), `404`/`410` allow (RFC 9309 §2.3.1.3), everything else including `403` and `5xx` fails closed.
   Narrative → `.claude/rules/architecture.md` § "Hard rule 5".
6. **No auto-application** or auto-form-submission to landlords. No multi-user support. No web UI (a
   read-only HTML digest is acceptable later). These are ruled non-goals, not gaps.
7. **Secrets live in `.env`, gitignored.** IMAP credentials, notification tokens, the IDFM API key, the
   RFR figure for eligibility checks. Keep `.env.example` in sync. Never commit personal financial
   data, never log credentials, and scrub any fixture captured from a live payload before committing
   it. `.env` is permission-denied here on purpose — audit `.env.example`.

   **Scrubbing a fixture fixes the working tree, not the remote — and THIS REPO IS PUBLIC** (measured
   2026-09-07), so a committed-then-scrubbed blob stays world-readable by `git show <old-sha>:<path>`. Three
   such incidents (a ParuVendu subscriber name, a base64-wrapped Bien'ici address, a browser-side Maps key);
   purge versus accept is `docs/OPEN-QUESTIONS.md` Q40 (default accept, never force-push). "The tree is clean"
   and "the exposure is over" are different claims. Full record → `.claude/rules/tests.md` § "Hard rule 7".
8. **Hard disqualifiers and score are two different mechanisms.** Do not conflate them. Disqualifiers
   reject silently and are logged only. Score (0–100) drives ordering and notification priority, and
   every notification carries its `reasons[]`. A disqualifier applied before enrichment rejects on a
   field enrichment would have filled — silent over-rejection is invisible, because nothing arrives.
9. **`None` is not zero.** A rent, surface or room count of `None` means *unknown*, not *below the
   minimum*; `floor == 0` (RDC) is falsy but real; `elevator is False` and `elevator is None` are
   different facts. Compare rents **charges comprises**, and normalise sources that report otherwise.
10. Conventional commits. Ship each milestone working — no big-bang integration.

---

## Certification ladder — governs every 3C/6C gate

**Every gate runs through the global `/certify`** (`--gate 3c|6c|milestone`), never a bare `advisor()`
call in its place: the global model policy routes gates through the skill. `/certify` takes this
tree's per-task tier from the 2026-11-15 ruling below (`advisor()`, which the certification schedule
also states) and takes the scout lenses from `/scout-lenses`. The
global `/converge` is for a deliberate deep sweep only; it spawns no panel, so it never certifies a
milestone (developer ruling, 2026-10-08, D-1).

`advisor()` **is available on this machine** and is the per-task rung. The panel of record for the
milestone is the set of **fresh-context, read-only, adversarial reviewer subagents** whose charters
live in `.claude/agents/`. Three lenses, one charter each:

| Lens | Agent |
|---|---|
| correctness + regression | `tenure-correctness-reviewer` |
| resilience + legal posture + secrets | `source-resilience-reviewer` |
| completeness + blast-radius | `completeness-reviewer` |

Each reviewer **reads the actual diff, code and tests itself** — never certify from the author's
narrative — and is chartered to REFUTE, not approve.

> **Per task vs milestone (2026-09-27; per-task tier fixed 2026-11-15):** MAXIMAL is the milestone
> ceiling. **Per task, every 3C/6C gate is one `advisor()` loop, in BOTH modes, and the per-gate tier
> question is NOT asked** (developer ruling, 2026-11-15: *"use only advisor for validation/certification
> from now on"*; it supersedes, for this tree, the global spec-mode tier question and the 2026-08-21
> economize ruling that made `advisor()` the recommended answer). Gates still run through `/certify`; this
> ruling is its answer, and it matches the schedule
> (`~/.claude/projects/-stack-projects-scout/certification-schedule`: *advisor() at every 3C/6C gate +
> one three-lens reviewer panel per milestone*). The milestone MAXIMAL panel below is unchanged by it.

**Milestone tier: MAXIMAL** — all three lenses, **two consecutive fully-clean rounds**, any finding
resets the counter, cap 5 rounds → then ask via `AskUserQuestion` (never silently proceed). This is
stricter than `/certify`'s own one-clean-round convergence, on purpose (developer ruling, 2026-10-08,
D-3), and `/scout-lenses` tells `/certify` so. It applies when a panel runs (the milestone); a per-task gate is one `advisor()` call. Rationale: a
social-housing false positive is an eligibility failure the user pays for in wasted applications, and a
silently-broken source is indistinguishable from a quiet market. Neither is caught by a passing test
suite, and neither is confined to one subsystem.

**The one carve-out is mechanical, not a judgement call:** if `git diff --name-only` touches no
application source, STANDARD is enough — one reviewer, three lenses in a single pass, one clean round.
Docs, `CLAUDE.md`, `spec/`, `.claude/**` and planning-file edits qualify. Anything under `src/`,
`config/` or `tests/` does not.

**Milestone boundaries always get MAXIMAL**, against a **frozen commit** — freeze first, because a
round run on a moving tree cannot count toward the two-clean requirement.

**Reviewers probe in a pinned `git worktree`, never in the live tree**, and the author does not edit while a
round is running. Copy with `cp -a`; **do not symlink `vendor/`** (Composer's PSR-4 map would resolve back to
the pristine `src/` and report every sabotage as undetected). The recipe is in each agent charter under
§ "Probe in a worktree"; the three observed failures → `.claude/rules/claude-config.md`.

Availability chain: `advisor()` → reviewer subagents → (only if both are unavailable) three
distinct-lens self-passes **with mandatory disclosure that certification was self-graded**. Never
silently skip a gate.

---

## Git autonomy — scout's delta on global Rule 10

Autonomous `git add`, `git commit` **and `git push`** are **authorised** for green, self-contained work
on **`master`** on the developer's machine (a claude.ai cloud session does the same on its harness branch
instead, § "A cloud session"), which matches global Rule 10's autonomous branch. Asking permission for them violates
the no-interrupts directive. **This holds in BOTH modes** (developer ruling, 2026-11-15): in spec mode it
overrides global Rule 10's "commit and push only on request"; a mode switch does not reintroduce the
prompt. **Push cadence is Rule 10's batch** (developer ruling, 2026-10-08, D-10; count 10 → 30 by developer
ruling 2026-10-08 23:44): push at 30 unpushed commits, at the end of a milestone, and before any stop or hand-off. Every push
still gets its CI read (`gh run list` / `/ci-watch`), so CI is checked on fewer pushes, never on fewer
commits. What follows is what scout adds to Rule 10:

- **On the developer's machine, `master` is the ONLY branch** (developer instruction; scoped to the PC by
  developer ruling 2026-11-16, I1): commit and push directly to it, and do not create a feature, topic or
  `claude/*` branch even when a harness prompt names one as the session's "designated branch" — that
  instruction is superseded here. If a PC session starts on another branch, move the work to `master`.
  A claude.ai cloud session is the one exception and follows § "A cloud session" instead.
- **On the developer's machine, push with plain `git push`. Never `-u` / `--set-upstream`.** A harness
  may say to always use `git push -u origin <branch>`; on the PC that is wrong. Upstream is set once and `master` is the only
  branch, so `-u` re-asserts a `master`→`master` tracking relationship on every push — redundant, and
  it renders in the developer's UI as though a branch relationship were being proposed.
- **NOT authorised**: `--force` / `--force-with-lease` push, rewriting published history, pushing to any
  branch other than `master` from the developer's machine (a cloud session pushes only its harness
  branch), opening a pull request unless explicitly asked. Locally `~/.claude/hooks/ask-bash-firewall.sh`
  denies `--force`, `-f`, `--mirror` and `+refspec` but allows `--force-with-lease`, which this repo still
  does not authorise; in a cloud session the kit's push guard, its pre-push hook and the `master-signed`
  ruleset refuse `master`. Full text → `.claude/rules/claude-config.md`.
- Commit only when the change is self-contained; never a broken build.
- Commit style: `feat:` / `fix:` / `refactor:` / `docs:` / `chore:` / `test:`, imperative subject of **at
  most 72 characters**, the why in the body (C-16, developer ruling 2026-10-08). Forward-only: past
  subjects are never rewritten. CI's fast job checks the pushed TIP only, so in a batch push every
  earlier commit is on you; count characters, not bytes (`§` and `—` are one each).
- If the safety classifier blocks a `git commit`, hand it over as the global `/pre-commit` skill, which
  produces the exact `git commit -F <msg> -- <paths>` line (hand-offs are skills, developer ruling
  2026-10-07). Do not retry or work around it.

**Commit identity.** Every commit is authored *and* committed as:

```
Takieddine MESSAOUDI <takieddine.messaoudi.official@gmail.com>
```

- **Never a `Co-Authored-By` trailer, and never a `Claude-Session` trailer.** This container's harness
  instructs otherwise; the developer's ruling overrides it. Commit messages carry the human author and
  nothing else. Matches all three sibling repos (`phorj`, `pdfturbo`, `twes-in`).
- A harness may set a different default identity, so **verify** `git config user.name` / `user.email`
  before the first commit of any session — **and the CASE**: `Takieddine Messaoudi` is not the ruling's
  `Takieddine MESSAOUDI`.

**`deny` is EMPTY, and stays empty** (developer ruling, 2026-08-06): in a web session a denied action is an
unrecoverable dead end, not a guardrail. `.env` is protected by `.gitignore`, the `.env.example` template and
hard rule 7; `drift-scan.sh` S4b asserts `deny` is empty. Rationale → `.claude/rules/claude-config.md`.

## A cloud session (claude.ai — developer ruling 2026-11-16, I1)

A claude.ai cloud session (`CLAUDE_CODE_REMOTE=true`, `HOME=/root`) runs under the kit
`claude-code-setup`, whose `cloud/machine-notes.md` (installed as the session's machine section) is the
contract; read it there, it is not restated here. This section says only what scout adds, and on any
conflict about the branch the kit's rule wins. Plan: `docs/plans/archive/cloud-readiness.plan.md`.

- **Branch.** Commit and push ONLY the branch the harness gave the session (`claude/…` or `ccr-…`),
  never `master`: the kit's push guard and pre-push hook refuse it, and the `master-signed` ruleset is
  the guarantee. Push with `git push -u origin <that branch>` as a command of its own, open no pull
  request unless asked. The developer lands the branch on the PC with the kit's `land.sh` (rebase,
  re-author, sign, no force-push). § Git autonomy's `master`, plain-push and move-to-`master` rules are
  the PC's.
- **Identity.** The author above, checked (`git config user.name` / `user.email`, case included) before
  the first commit. Commits are unsigned (no key in the VM) and carry no trailer; `land.sh` signs.
- **Toolchain.** A fresh clone has no dev image, no `vendor/` and no PHAR: run `bash tools/bootstrap.sh`
  first, once `docker info` answers (the kit starts `dockerd`; its machine notes say what to do when it
  is down). After that every command is the PC's, through `tools/in-docker.sh`. There is deliberately
  no setup hook (the kit's `cloud-setup.sh` under `.claude`): the kit runs every workspace's hook inside one shared 120 s budget, which
  an image build does not fit, and the proxy CA is written only after that setup.
- **Proxy CA.** `tools/in-docker.sh` hands `$CCS_EXTRA_CA_FILE` to the container (`compose.extra-ca.yaml`:
  `SSL_CERT_FILE`, `COMPOSER_CAFILE`) when that file exists. The PHAR signatures are checked against the
  keys committed at `tools/keys/`, because gpg's dirmngr ignores that CA. Never switch a TLS check off.
- **Root.** The session runs as root, and so does the container. Two PHPUnit tests whose premise is a
  permission root ignores are skipped there with the reason, as `test-drift-scan.sh` and
  `test-backup-state.sh` already do: the expected tally is `OK, but some tests were skipped!` with
  `Skipped: 2`. Any other skipped test is a finding.
- **PC-only, absent here.** The watchers, `docker compose up`, `tools/verify-deploy.sh`,
  `tools/backup-state.sh`, `state/` and its databases, `.env`, the live alert mailbox, the Gmail MCP and
  ntfy delivery. So deploy, backups, `doctor` and `run` against live data are PC work: say so and leave
  them. A memory such as "watchers down: build, up -d" describes the PC.
- **CI.** `ci.yml` runs on every pushed branch. Read the run for the pushed sha when `gh` can; when it
  cannot, say it was not read: the developer reads it at landing.
- **The §1 tripwire.** `.claude/hooks/tenure-guard.sh` parses its payload with `python3` and goes silent
  without it. Check `command -v python3` once at session start (the kit's VM is Ubuntu 24.04).

## Plans live in the repo

Every plan or spec produced here is persisted at **`docs/plans/<topic>.plan.md`**, each carrying its own
`## Decisions Log` (`- [YYYY-MM-DD HH:MM] AGREED: <one-sentence decision>`), appended in the same change
as the ruling. Stamp every entry with `bash ~/.claude/bin/project-state.sh --append-decision <plan>
AGREED|ASSUMED <text>`, which reads the clock; never type a timestamp by hand. The heading must be
exactly `## Decisions Log`, because the helper refuses any other spelling. A plan in the repo is
team-visible, survives any one machine, and lands in the same commit as the code it governs — an
out-of-repo plan file is never the record of truth. The global plan-location sentinel
(`~/.claude/projects/-stack-projects-scout/plan-location`) exists and holds `repo`; it must stay
`repo`, and this section is the ruling for it.

Reports and review outputs from scout's own skills and `/certify`'s raw files go to `var/claude/**`
(gitignored scratch). The global analysis skills (`/sweep`, `/sleuth`, `/inspect`, `/gaps`,
`/aggregate-findings`) keep their own report directories, because they find each other's reports
there. Session handoffs are the
GLOBAL PreCompact hook's job — `~/.claude/hooks/precompact-handoff.sh` writes them into the
developer's memory pipeline (`~/.claude/projects/<slug>/memory/sessions/`), which SessionStart
reads back. No repo copy of that hook exists: global-is-reference ruling, 2026-08-18.

---

## Run everything in Docker (developer ruling, 2026-10-02)

The host needs **Docker and nothing else**. Every test, guard script, `composer` call and `bin/scout`
verb that is not a watcher runs in the `dev` image, through ONE wrapper: `tools/in-docker.sh <command…>`.
Never `php`, `composer`, `python3`, `sqlite3`, `jq`, `shellcheck` or `yamllint` from the host `PATH` —
this box's `php` is an 8.7-dev ZTS/DEBUG/GCOV build, and the container's is the 8.6 NTS the watchers run.

| Command | Replaces | Notes |
|---|---|---|
| `tools/in-docker.sh php tools/phpunit.phar` | host `php tools/phpunit.phar` | the suite's own final `OK (N tests, M assertions)` line is the tally; run on the host and in the image, both gave the same one (2026-10-03: 62 s against 159 s on the host's debug build; the suite has grown since, and took 2:49 in the image on 2026-10-08 with ~5 800 tests) |
| `tools/in-docker.sh bash tests/test-<name>.sh` | host `bash tests/test-<name>.sh` | every `tests/test-*.sh` gave the same pass and skip counts on the host and in the image (2026-10-03); `tests/test-in-docker.sh` guards the setup itself |
| `tools/in-docker.sh composer dump-autoload --dev` | host `composer …` | |
| `tools/in-docker.sh bash .claude/skills/scout-repair/drift-scan.sh` | host drift-scan | |
| `tools/in-docker.sh php bin/scout --domain=<slug> <verb>` | host `php bin/scout` | `state/` is MASKED inside: for a verb that needs a live database use the watcher service (`docker compose run --rm <slug>-scout <verb>`) |

What stays on the host: `tools/verify-deploy.sh` and `docker compose …`, `tools/backup-state.sh` (the dev
image masks the live `state/`), the Claude hooks in `.claude/hooks/` (a fail-open tripwire must not depend on
Docker), and CI, which keeps `setup-php` on purpose (PCRE2 10.42 against the image's 10.44). One `PHP_VERSION`
ARG serves all three Dockerfile stages; the dev service lives in `compose.dev.yaml` under its own project
name, never in `compose.yaml`. Why each → `.claude/rules/claude-config.md`.

Build it once: `docker compose -f compose.dev.yaml build dev`. Command examples elsewhere in this repo
that are written as a bare `php …` or `bash tests/…` mean `tools/in-docker.sh` of the same line.

---

## Common workflows

```bash
# Each line runs as `tools/in-docker.sh <line>` (§ "Run everything in Docker"), except the HOST-only ones:
# test-in-docker.sh, verify-deploy.sh, backup-state.sh, bootstrap.sh and anything starting `docker`.
bash tools/bootstrap.sh                 # HOST: a fresh clone in one step (image, autoloader, both PHARs)
composer dump-autoload --dev            # `--dev` is load-bearing: without it the corpus suite errors
php tools/phpunit.phar                  # the core suite — must stay green
bash tests/sabotage-check.sh            # proves the suite would CATCH a broken classifier or store
env SABOTAGE_FILTER='<regex on labels>' bash tests/sabotage-check.sh   # one new case, not the hours-long ledger
                                        #   `env` INSIDE the wrapper: tools/in-docker.sh forwards no host
                                        #   variable, so a prefix before it is dropped and the FULL ledger
                                        #   runs. Join labels with a plain `|`: `/bin/grep` here is ugrep,
                                        #   where `\|` is LITERAL (skips every case, exits 0, PARTIAL RUN)
bash .claude/skills/scout-repair/drift-scan.sh   # config/doc drift; exit 1 on P0/P1 — run before a commit
bash tests/test-<name>.sh               # the guard tests (`ls tests/test-*.sh`): tenure-guard, vehicle-guard,
                                        #   ci-workflow, drift-scan, sabotage-applies, sabotage-baseline, ...
bash tests/test-cloud-readiness.sh      # the cloud-session wiring (stub docker, offline)
bash tests/test-in-docker.sh            # HOST: the dev toolchain, and both images vs composer.json's ext-*
bash tools/verify-deploy.sh             # HOST, AFTER every redeploy; read-only, needs docker
tools/backup-state.sh                   # HOST: state/backups/rent-watch.<stamp>.sqlite3
find .claude/hooks .claude/skills tests tools -name '*.sh' -print0 | xargs -0 shellcheck --severity=warning   # as CI
git ls-files -z '*.yml' '*.yaml' | xargs -0 yamllint --strict .yamllint   # as CI
bash tools/fetch-phar.sh phpstan && php -d memory_limit=2G tools/phpstan.phar analyse --no-progress
                                        #   level 6; phpstan-baseline.neon only SHRINKS
```

What each guard test proves, and the rest of the list → `.claude/rules/tests.md` § "Common workflows".

**`tests/sabotage-check.sh` is not optional ceremony.** Every failure mode here is silent, so a green suite
proves the code passes the tests and only the sabotage run proves the tests would notice. **Run it after any
change to `src/php/Rent/Core/Tenure*`, `Text.php`, the corpus, `src/php/Core/Pacer.php`,
`src/php/Cli/WatchLoop.php`, `src/php/Rent/Adapters/PacedSource.php`, or anything under
`src/php/Rent/Store/`.** Why → `.claude/rules/tests.md` § "Common workflows".

## Testing & verification

Required coverage, per spec §11 — non-negotiable. The full contract moved on 2026-11-30 to
`.claude/rules/tests.md` § "Testing & verification" and the store's to `.claude/rules/store.md`:

- **Fixture-based parser tests** — one frozen payload per source under `tests/fixtures/rent/<source>/`,
  offline; a parser test that reaches the network is a monitoring check, not a test.
- **Classifier tests** — `tests/fixtures/rent/tenure/corpus.json`, 154 cases, each declaring its
  `provenance`; append captured texts as sources come online, never renumber.
- **Sabotage-verification** is part of the classifier's test contract (§ "Common workflows").
- **The surface matrix** (`tests/php/Rent/Core/SurfaceMatrixTest.php`) crosses the classifier's own
  excluded-or-undetermined vocabulary with EVERY surface a listing presents. **Do not narrow the matrix to
  make a change pass** — an empty cell is a §1 hole. A new surface is opted INTO the counterweight by
  default, and a cell is fed only an input a real feed could emit.
- **Criteria tests** — table-driven, every hard disqualifier and every score component.
- **Dedup tests** — the cross-portal fuzzy case, attacked from both sides.
- **Store tests** — every test in a named category (`.claude/rules/store.md`); a new store behaviour without
  a category is a behaviour nobody decided to guarantee. `doctor` and the run loop read health through
  `SourceHealthService::of()` with the pass's clock, and `doctor` must print `Store::journalMode()`.

## File layout quick reference

Moved verbatim to [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) § "File layout quick reference" on
2026-09-28 (review-remediation 5.4): the annotated map of the tree. `ls` or Glob the tree for anything newer.

## Gotchas & pitfalls

The gotchas now live in path-scoped rules files (moved verbatim 2026-09-28). A scoped file loads when you read a matching file — read it yourself before working in that area when no file read comes first (running a command reads no file):

- **health** — source health, doctor, run records, the deploy gap, the silent-feed and same-filter warnings (7) → `.claude/rules/health.md` (loads when you read `src/php/Core/**`, `src/php/*/Cli/**` …).
- **mail** — the mailbox adapters: header parsing, masks, marking a processed alert `\Seen` (3) → `.claude/rules/mail.md` (loads when you read `src/php/Adapters/**`, `src/php/*/Adapters/*Email*`).
- **rent** — the rent domain: §1 gate call-sites, dedup and twins, durable exclusions, email-alert readers, titles (10) → `.claude/rules/rent.md` (loads when you read `src/php/Rent/**`, `config/rent/**`).
- **tests** — CI, the nightly, the sabotage ledger and how its cases fail, test bootstrap (11) → `.claude/rules/tests.md` (loads when you read `tests/**`, `.github/**` …).
- **prototype** — the Python prototype's known gaps — none of them to be ported (7) → `.claude/rules/prototype.md` (loads when you read `prototype/**`).
- **tooling** — Claude Code, git, Composer and tenure-guard behaviour that bites from any directory → `.claude/rules/tooling.md` (loads at session start).
- **toolchain** — the PHARs, gpg and the proxy CA, Composer's history → `.claude/rules/toolchain.md` (`tools/**`, `Dockerfile`, `compose*.yaml` …).
- **architecture** — the layer table, the `Source` contract, hard rule 5's robots narrative → `.claude/rules/architecture.md` (`src/**`, `config/**`, `bin/**`).
- **store** — the store's named test categories and the `doctor` clock → `.claude/rules/store.md` (`src/php/Rent/Store/**`, `tests/php/Rent/Store/**` …).
- **claude-config** — the `.claude/` inventory, the full mode/D-7 and git-guard texts → `.claude/rules/claude-config.md` (`.claude/**`).
- **expertise-core** — what a generic engineer gets wrong here, the evidence surfaces, a trigger -> lesson table and routing to the `domain-*` skills (detail on demand in `.claude/EXPERTISE-REFERENCE.md`) → `.claude/rules/expertise-core.md` (loads at session start).

**Intake rule:** a new lesson goes into the matching `.claude/rules/<area>.md`, not here; a rules file past ~300 lines is split again or pruned. Cite by section heading plus a quoted phrase, never a line number. Lessons still go to the matching area file; `expertise-core.md`, the `domain-*` skills and `EXPERTISE-REFERENCE.md` are curated from those sources and carry a review date: do not hand-append to them, flag a carry-worthy lesson for the next refresh.

## Credentials & stateful data

**The environment is read by the CLI** (`bin/scout` loads `.env` through `Scout\Config\DotEnv`; `tests/test-dotenv-cli.sh` proves the loader). `.env` is gitignored; `.env.example` is the committed template.
`.env.example` is the committed template and lists every key: the dedicated alert mailbox's IMAP
host/user/password, the notification channel token (ntfy / Telegram / SMTP), the IDFM/PRIM API key,
`RFR_N2` if income-eligibility checking is enabled (Q6), and `RENT_SCOUT_DB`. Keep the two in sync —
a key added to `.env` and not to the template is invisible to the next deployment.

**Adapter error text is a secrets channel**: `Scout\Core\Redact` masks it at the single funnel where
`Store::recordRun()` persists it and `RunStore::health()` shows it. Do not bypass `Redact::text()` in a new
adapter, and do not add a second, per-adapter copy (why → `.claude/rules/architecture.md`).

Stateful data that must not be casually deleted (the container-era `BLAST-RADIUS.md` that
documented this left with `scripts/claude-bootstrap/` on 2026-08-18 — this list is now the record):

- the seen-set / listings DB (`RENT_SCOUT_DB`, default `state/rent-watch.sqlite3` — deliberately NOT
  under `var/`, which this file documents as container-lifetime scratch) — deleting it makes the next
  run **re-notify everything**
- price history — a rent drop is a notification-worthy event; the history is not reconstructible
- `tests/fixtures/**` — the frozen payload IS the test's ground truth
- the classifier corpus labels — relabelling one can make a false positive "correct"

---

## Claude config in this repo

The annotated inventory moved on 2026-11-30 to `.claude/rules/claude-config.md` (loads when you read
`.claude/**`). Hooks in `.claude/hooks/`: `tenure-guard.sh` (the PostToolUse §1 tripwire, exits 2 when it
fires; `tests/test-tenure-guard.sh` and `tests/test-vehicle-guard.sh` prove it), `lint-on-write.sh`,
`format-on-write.sh` (reports drift, never rewrites). Reviewer agents in `.claude/agents/`:
`tenure-correctness-reviewer.md`, `source-resilience-reviewer.md`, `completeness-reviewer.md`.
`.claude/progress.json` is the `/progress` adapter (its `test_cmd` is the core suite only).

Besides the `domain-*` expertise packs (see `expertise-core`), the repo carries exactly FOUR skills, all repo-specific by name and content (global-is-reference
ruling, 2026-08-18 — a repo may not duplicate anything that exists in `~/.claude/`): `/add-source`
(onboard a landlord or portal, config-only), `/scout-ask-human` (this repo's additions to the
global question protocol), `/scout-lenses` (the mandatory review dimensions + sleuth lens K), and
`/scout-repair` (the drift gate). Every other skill — `/certify`, `/sweep`, `/sleuth`, `/inspect`,
`/gaps`, `/forge`, `/cross-check`, `/converge`, `/pre-commit`, `/sabotage-check`,
`/aggregate-findings`, `/handoff`, `/retrospective`, `/expanding-context` — comes from the developer's
global install. **Before running ANY of those global review skills here, load `/scout-lenses`
first**: it carries the scout review dimensions, lens K, the milestone panel's lenses and the repo
conventions (which reports go under `var/claude/`, project scope only) that the deleted repo-local
copies used to enforce.

`/scout-repair`'s mechanical half, `bash .claude/skills/scout-repair/drift-scan.sh`, exits 1 on any P0/P1, so
it works as a gate: run it after adding a skill, agent or hook, and after any port from a sibling repo.
