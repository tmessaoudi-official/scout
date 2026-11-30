---
paths:
  - "src/**"
  - "config/**"
  - "bin/**"
---

# scout — architecture detail

Moved verbatim from CLAUDE.md § "Architecture" and hard rule 5 on 2026-11-30 (`docs/plans/instruction-budget.plan.md`); CLAUDE.md keeps one line per layer and the rule sentences. New detail about the layers goes HERE.

## The layer table, the Source contract, adding a source (from § "Architecture")

Single repo, **two languages**, layered, with **adapters as the only site-specific code**.

Two languages because the developer ruled 2026-08-06: *"do it in both phorj and php so i can test
phorj lift and transpile"*. So the tree is `src/<lang>/`, and the spec's single-language `src/core/`
is amended accordingly. The **pure core** — `models`, `tenure`, `criteria`, `dedup` — is written
twice and diffed fixture-by-fixture against one shared corpus. Everything that touches IMAP, HTTP,
SQLite or SMTP stays PHP-only: phorj refuses to transpile those domains, so a whole-app port is
impossible by design rather than by omission (`docs/PHORJ-REQUIREMENTS.md`).

| Layer | Path | Responsibility |
|---|---|---|
| Entry point | `src/php/Cli/` | `Scout` — the `--domain=<slug>` dispatcher, which NEVER defaults — plus `Domains` (the registry: a new domain is one entry), `WatchLoop`, `ChannelFactory`. `bin/scout --domain=rent …` / `--domain=car …` / `--domain=job …` |
| Core (generic) | `src/php/Core/` | What no domain owns: `Text`, `Whitespace` (a Unicode-aware `trim()`), `Redact` (masks secrets in adapter error text), `RecoverableForms` (the ONE decode cascade the fixture scrubber and its CI guard share), `Pacer`, `Heartbeat`, `health` (`SourceHealth` + `SourceStatus`), `SourceHealthService` (a source's health in one place: the run log's verdict escalated by its own `PatternMissLog`; the ONLY way to read a source's health since step 8e-2 — `of($source, $now)` takes a required clock; the ports carry `patternMisses()` and `feedSilentDays()`, behind the `SourceHealthReader` seam the pipelines accept), **`RunStore`** (the run log, health verdicts, feed silence and alert cooldowns — see below), `Offline`, `SameFilterWarning` (every card of a source failing one filter), `MalformedText`, `MutableByDesign`, and the Notify channels/transports |
| Rent domain | `src/php/Rent/{Core,Config,Adapters,Store,Enrich,Notify,Cli}/` · later `src/phorj/core/` | Everything housing-bound: `models`, `tenure` (the classifier), `criteria` (score + hard disqualifiers), `dedup`, the SQLite store, the field maps and source contract, transit enrichment, the rent formatter and `Cli/RentScout` |
| Car domain | `src/php/Car/` | The vehicle twin — `Vehicle*` listing, classifier, criteria, scorer, store, sources, pipeline, formatter — and `Cli/CarScout` |
| Job domain | `src/php/Job/` | The job twin — `JobListing`/`JobSnapshot`, `JobClassifier`, `JobCriteria`(+`Loader`), `JobScorer`, `JobStore` (composes `Core/RunStore`), `JobEmailSource`, `JobDigestEmailSource`, `JobPipeline`, `JobFormatter` — and `Cli/JobScout`. Deployed as `job-scout` since 2026-09-14 |
| Store | `src/php/Rent/Store/` | SQLite seen-set, price history and the schema-v4 cross-portal `group_key`. The run log and health are DELEGATED to `Core/RunStore`, which it composes on its own PDO handle. **PHP-only** — it touches a database, so phorj will not transpile it. |
| Notify | `src/php/Core/Notify/` | One module per channel. Every notification carries `score` + human-readable `reasons[]`. |
| Adapters | `src/php/Adapters/` (generic: `Http/*`, `Mail/*`, `SourceError`, `FeedFreshness`) · `src/php/Rent/Adapters/` (the `Source` interface, `http_json`, `html`, `email_alert` (IMAP), `browser` (Playwright, opt-in), `sites/` for per-site overrides) | Site-specific code lives ONLY here |
| Enrich | `src/php/Rent/Enrich/` | `transit` (IDFM / PRIM door-to-door commute), `geo` (commune → INSEE code, coords) |
| Config | `config/<domain>/` — `config/rent/`, `config/car/`, `config/job/` | `criteria.json` (user criteria), `sources.json` (source definitions + field maps) — both committed. **JSON, not YAML** — ruled 2026-08-07 (Q22): no `ext-yaml` here and no way to install one. `_`-prefixed keys are comments; any other unknown key is a validation error. A gitignored `criteria.local.json` overrides field-by-field |
| Fixtures | `tests/fixtures/<domain>/<source>/` | Frozen HTML/JSON payloads, and frozen `.eml` alerts for an `email_alert` source. Parser tests run **offline**. No network in CI. |
| Classifier corpus | `tests/fixtures/rent/tenure/corpus.json` | **Language-neutral.** Read by both implementations — that shared file is what makes the differential test mean anything. |

PHP is **8.6** (NTS), no runtime dependencies, PSR-4 `Scout\` → `src/php/`. The test runner is
PHPUnit's official PHAR, not a Composer dev dependency — see `README.md` § Getting started for why.

Every source implements the same interface — no exceptions:

```
name: string
family: 'institutional' | 'private'
defaultTenure: Tenure | null    # hint only, the classifier still runs
fetch() -> RawListing[]
patternMisses() -> PatternMissLog   # what the source counted; read by SourceHealthService
feedSilentDays() -> int | null      # its own FEED_SILENT threshold, null = the store's global one
```

A source no longer reports its own health (step 8e-2): `SourceHealthService::of($source, $now)`
computes every source's verdict from the run log, the source's miss log and its threshold, with a
clock the type system requires.

**Adding a source must be config-only in the common case.** A bespoke adapter under
`src/php/Adapters/sites/` is the fallback, not the default path — if you find yourself writing code there,
say why config was not enough. Use the `/add-source` skill. **That directory does not exist**, and
saying so is the point rather than a footnote: eight sources have been onboarded and not one has
needed it, so the sentence above describes a door nobody has had to open. Create it when a source
genuinely forces bespoke code, and treat having to as the finding.

`prototype/scout.py` is **not the architecture.** It is superseded reference material. Findings *about*
it are useful as a catalogue of what the real implementation must avoid, but "the prototype does it
this way" is never authority, and extending it in place contradicts the brief.

## Hard rule 5 — robots.txt at runtime, the narrative

   **`robots.txt` is enforced at RUNTIME as of 2026-08-21, and was not before.** `Robots` was fully
   implemented and both network adapters consulted it — index, every paginated page, each detail
   page — but every check was guarded by `$this->robots !== null` and both production construction
   sites in `RentScout::buildSource()` passed `null`. So it was enforced in tests, by injection, and
   never once on a real poll. Two things follow for anyone touching this. **A `null` robots does not
   mean "check later", it means "never check"** — which is why `RentScout::robotsFor()` returns a
   fail-closed verdict for a source it cannot derive an origin for, rather than `null`. And **the
   status table is not uniform**: a 2xx parses ONLY IF IT LOOKS LIKE A ROBOTS FILE (2026-08-25 — an
   SPA catch-all answers `200 text/html` with its app shell, which parses to zero directives and so
   read as *allow everything*: the fail-closed posture defeated by a 200. A markup content type, or
   a body starting `<` or `{`, now fails closed. An absent `Content-Type` and an empty body both
   still parse — absence is not evidence), `404`/`410` **allow** (RFC 9309 §2.3.1.3 — an absent
   file is knowledge, not a failed read, and treating it as a disallow would silently disable most
   of the web), everything else including `403` and `5xx` **fails closed**. `Scout` takes an
   injectable `HttpClient` purely so this is observable at all; the once-per-host cache is a local
   in `sources()`, not a property, because `RobotsResolver` must stay `readonly`. Full reasoning:
   `docs/plans/archive/milestone-1-pipeline.plan.md` § Decisions Log, 2026-08-21.


## Moved from CLAUDE.md on 2026-11-30 — second tranche

Verbatim from `CLAUDE.md` (`docs/plans/instruction-budget.plan.md`); CLAUDE.md keeps the operative rule.

### The status paragraph (from the CLAUDE.md intro)

Status (rewritten 2026-10-02 — the earlier paragraph still said a network adapter was missing): the rent, car
and job domains all run, deployed as three watchers (rent-scout, car-scout, job-scout). Eight rent sources are
live (polled institutional landlords plus private-portal alert emails over IMAP); the store is schema v12; the
corpus is 154 cases (`tests/fixtures/rent/tenure/corpus.json`); the rent code lives under `src/php/Rent/`
(`Core`, `Config`, `Adapters`, `Store`, `Enrich`, `Notify`, `Cli`), generic pieces under `src/php/Core/`,
`src/php/Adapters/` and `src/php/Config/`. CI runs the suite on every push and a six-shard sabotage ledger
nightly. Open inputs, not code: AL'in (needs a DevTools cURL capture — hard rule 1) and AutoScout24 (no alert
has ever arrived). History and per-feature records: `docs/ENGINEERING-NOTES.md`.

### The target CLI surface (from § "Common workflows")

<!-- ADAPT: keep in step with bin/scout.
     Target CLI surface, per spec §10:
       scout --domain=rent doctor              # health-check every source: status, timing, item counts
       scout --domain=rent dump <source>       # raw payload of the first item — for building field maps
       scout --domain=rent run --once [-v]     # single pass
       scout --domain=rent run --watch         # loop with jitter
       scout --domain=rent test-notify         # verify the notification channel
       scout --domain=rent replay <fixture>    # re-run parsing against a saved fixture
     `scout --domain=rent dump` is what makes onboarding a new source take 5 minutes instead of an hour.
     Build it early — it is milestone 1, not a nice-to-have. -->

### Adapter error text is a secrets channel (from § "Credentials & stateful data")

**Adapter error text is a secrets channel, and the guard is already in place.** An exception from an
HTTP or IMAP adapter naturally carries the request URL (the IDFM key is a query parameter) or the
mailbox it failed on. `Store::recordRun()` persists that text and `RunStore::health()` interpolates it
into a user-facing detail, so `Scout\Core\Redact` masks it at that single funnel. Do not bypass
`Redact::text()` when adding an adapter, and do not add a second, per-adapter copy of it.

### Standing rulings (from § "Engineering notes — moved to docs")

Standing rulings and hazards recorded there and nowhere else in this file (quoted anchors, not line numbers):

- **A §1 residual on `seloger`** (`mixed_tenure: false`) — § Status notes, *"A §1 RESIDUAL, stated rather
  than left to be discovered"*: what the tier-2 label rules catch, and what they do not.
- **Rent `high_priority_score` (the `!!` marker) is 50** (developer ruling, 2026-08-26) — § "Detail hydration", *"So the
  threshold is **50**"*.
- **Keep the score weights; rent `push_min_score` is 55** (developer ruling) — § "The push gate", *"Rebalancing
  was offered and **declined**"*.
- **Commute is a score component, never a disqualifier** (developer ruling) — § "Transit enrichment". It is
  **OFF everywhere except the developer's machine**: the activation is a personal address in the gitignored
  `config/rent/criteria.local.json` (*"Commute is OFF everywhere"*).
- **The alert mailbox is the developer's personal one** and its `from` filter is doing real work — § Status
  notes, *"The mailbox is the developer's personal one"*.
- **`brand_avoid` is a list of STEMS, not of makes** (developer ruling, 2026-09-01) and **favoured takes the whole
  brand share** (developer ruling, 2026-09-08) — § Status notes.
- **`Car/AuctionUrgency` pushes a lot closing before the next rollup whatever its score; hail is a score
  PENALTY, never a reject** (developer rulings, 2026-09-25) — § Status notes.
- **A job alert with no HTML part is WARNED about by date on every pass** (developer ruling, 2026-09-25) —
  § Status notes.
- **Colocation is a hard reject through `exclude_shared_housing`, not a pattern; a car stated at ≤ 1.0 L is a hard
  reject through `exclude_engine_up_to_l`, an unstated size passes flagged `cylindrée inconnue`; the car rollup
  drain and the rent low-score drain record a re-judged REJECT** (developer rulings, 2026-11-30) — § "Shared housing and the engine-size floor".
