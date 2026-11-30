# architecture-review Plan

Origin: the full read-only review of 2026-10-07/08. Five lanes covered DDD, hexagonal/Clean/CQRS fit, craftsmanship,
framework sync, and domain-agnosticism with expertise and docs. Together they produced 85 findings: P0 0, P1 19, P2 37,
P3 29. The lane reports live in the gitignored scratch area `var/claude/review-2026-10-07/` (A-ddd, B-hexagonal,
C-craftsmanship, D-framework-sync, E-agnostic-expertise, SYNTHESIS). The finding IDs below (A-n … E-n) refer to them.
This file is the durable record; the scratch area is not.

## Decisions Log
- [2026-10-08 00:24] AGREED: Target architecture: DDD + Hexagonal (Clean Architecture's dependency rule as enforcement, not its folder rings) + light CQRS (query services; no command bus, no event sourcing).
- [2026-10-08 00:25] AGREED: Motivation and bar: maintainability, phorj-liftable pure core, Rent/Car/Job reuse, and a portfolio-grade codebase demonstrating an expert full dev process.
- [2026-10-08 00:25] AGREED: Migration follows lane B's order 0-6; step 0 (dependency-rule test, re-rooted section-1 discovery tests) is a precondition of any code move.
- [2026-10-08 00:25] AGREED: Quick wins, recommended version: framework fixes first; T8 small defects with red tests (commute port moves to step 1); T6 folded into step 0 with PHPStan on a baseline raised gradually; T9 now = SHA pinning + badges + forward-only commit-subject rule, CHANGELOG/tags per milestone, CONTRIBUTING/SECURITY after the licence.
- [2026-10-08 00:25] AGREED: Docs: full showcase overhaul (ADRs, close the 3 finished plans, README front door, CLAUDE.md slimmed to its boundary test, incident history out of code comments).
- [2026-10-08 00:25] AGREED: Licence: MIT for the code, with tests/fixtures/** carved out as third-party material included for testing only; composer.json follows.
- [2026-10-08 00:26] AGREED: CALEOL (E-11): verify the term on an official source first, then add it as a procedural social tell with a red-first synthetic corpus case.
- [2026-10-08 00:26] AGREED: Expertise packs: fix stale facts now; restructuring waits for the framework's section-D expertise entry-point plan.
- [2026-10-08 00:26] AGREED: Mutation testing: Infection pilot on Rent/Core (pcov in the dev image), compared against the sabotage ledger, which stays for section-1 guarantees.
- [2026-10-08 00:26] AGREED: Persist this review in docs/plans/architecture-review.plan.md; lane reports stay in var/claude/review-2026-10-07/.
- [2026-10-08 00:27] ASSUMED (review): Review lanes ran as 5 unnamed general-purpose agents on the session model (override table: agents = as-is) — because autonomous mode does not ask the spawner model question. Alternatives: per-lane model choice.
- [2026-10-08 00:43] AGREED: D-7: scout aligns with the global closing rule — no interrupts mid-task on routine work; a turn closes with one AskUserQuestion; scout-lenses' prose 'say which to fix' close is removed.
- [2026-10-08 00:44] AGREED: D-10: scout pushes in batches per global Rule 10 (10 unpushed, milestone end, before a stop), reading CI at each push; scout's git section becomes its delta on Rule 10.
- [2026-10-08 00:44] AGREED: D-3: per-task gates follow the certification schedule (advisor); the milestone panel stays MAXIMAL with TWO consecutive fully-clean rounds, a scout-only rule stricter than /certify, and scout-lenses tells /certify so.
- [2026-10-08 01:12] ASSUMED (review): D-13: scout-repair's description and messages drop the claim that drift-scan checks the global framework — because drift-scan excludes ~/.claude references and runs in Docker where ~/.claude is absent, so the claim was false. Alternatives: add a host-side check that every cited /skill and ~/.claude path resolves (new code; could become a later plan step).
- [2026-10-08 01:12] ASSUMED (review): D-5: scout-lenses briefs /certify's general-purpose reviewers with a charter pointer per lens, not a subagent_type — because /certify step 3 spawns general-purpose or Explore and documents no subagent_type hint from *-lenses. Alternatives: ask the framework to honour a subagent_type hint (framework-side, open).
- [2026-10-08 01:13] ASSUMED (review): D-4: the var/claude report rule is narrowed to scout's own skills and /certify raw files; the global analysis skills keep their dirs — because they locate each other's reports there (449b09ac). Alternatives: ask the framework for a --output honoured by the whole pipeline.
- [2026-10-08 01:13] ASSUMED (review): D-17: the /long-run and /ci-watch pointers move to step 4's expertise refresh — because they replace text inside the L4 packs, which step 4 rewrites anyway. Alternatives: fix them in step 1.
- [2026-10-08 01:13] ASSUMED (review): D-3 charters: the 'TWO consecutive fully-clean rounds' lines in the three charters are left verbatim — because they apply when a panel runs, which the 2026-10-08 ruling keeps two-clean for. Alternatives: rescope them to 'at the milestone'.
- [2026-10-08 01:28] ASSUMED (review): A-14: a negative floor is labelled 'sous-sol' on both surfaces (score reasons and the notification line) — because neither '-1er étage' nor 'RDC' names a basement, and the two surfaces now read one table (Rent/Core/FloorLabel). Unmeasured whether any live source emits a negative floor. Alternatives: 'niveau -1' (keeps the depth).
- [2026-10-08 01:31] ASSUMED (review): A-16: Verdict::matched, VehicleVerdict::matched and JobVerdict::matched replace an EMPTY reason list with one stated reason, 'aucune raison enregistrée pour ce score — à juger sur l'annonce', and a corrupt stored signals_json is warned by dedup_key in both rent drains — because a score without reasons is unreviewable (brief §5) and a throw would block the push. The guard sits on the domain Verdicts, not on Core Notification, because rent's context line would satisfy a Notification guard without explaining the score. Alternatives: throw; guard on Notification.
- [2026-10-08 01:40] ASSUMED (review): A-11: no new guard — lane A's finding was stale: ListingSnapshotTest::testEveryConstructorParameterSurvivesDecodeAndMerge (2026-09-04) already checks every RawListing constructor parameter through mergedWith() in both directions; the fix is the stale RawListing comment that said the guard could not catch it. Alternatives: a second merge guard in RawListingMergeTest (duplicate).
- [2026-10-08 01:40] ASSUMED (review): C-10: commute failures are counted by NavitiaCommute (non-success response or exception; an unmatched address is not a failure) through a CommuteFailures MutableByDesign counter pinned in TenureCorpusTest, exposed as failedLookups(): int; Pipeline warns once per pass on the delta plus its own catch. The commute HTTP-port half stays in migration step 1. Alternatives: record the count on the run row via RunStore.
- [2026-10-08 02:15] ASSUMED (review): step 2 landed as four commits (A-14 c1c6692, A-16 0bf693f, C-10 d292b6e, docs+A-11 d4fe57a) plus the ledger cases; the plan row cites d292b6e, the last code commit. Alternatives: one squashed commit
- [2026-10-08 03:21] ASSUMED (review): redeploy recreated all three watchers (rent, car, job), not rent alone, because A-16 changes the car and job verdicts and all three run scout:local; rollback tag scout:pre-arch-step2. Alternatives: rent-scout only
- [2026-10-08 07:58] AGREED: C-10 follow-up: stop the PRIM quota burn (1000/day measured) — one shared location predicate in Criteria, the planner skips out-of-area listings, destination coordinates resolved once per planner, a 429 stops lookups for the rest of the planner's life and the warning names the quota, a Navitia 404 with an answer error id is not counted; no schema change
- [2026-10-08 09:34] ASSUMED (review): quota fix: only no_origin (probed) and its name-symmetric siblings no_destination / no_origin_nor_destination excuse a 404; no_solution is excluded as unprobed, narrowing the chosen option's 'a 404 with an error id'. Alternatives: any 404 carrying an error id
- [2026-10-08 09:35] ASSUMED (review): quota refusals are counted per harvested card (the warning says how many listings lack their commute), not per distinct commune; the first deployed pass printed 80 for 61 stored in-area rows across 7 communes. Alternatives: count distinct communes
- [2026-10-08 11:56] AGREED: Next after the quota fix: roadmap step 3, CALEOL (E-11) as planned — verify the term on an official source, then a procedural social tell with a red-first corpus case (the closing question's label wrongly called it a source to add config-only; corrected here); the phase-2 quota check still runs at 00:47 Paris
- [2026-10-08 12:07] ASSUMED (review): CALEOL: only the acronym 'caleol' is added as a SOCIAL procedural tell; E-11's 'cal only in collocation' is dropped — because no collocation list for 'cal' has been verified (length alone is not the reason: 'sne' is already a bare 3-letter entry), and 'sans CALEOL' is left un-negated (over-rejects, the safe direction). Alternatives: add 'cal' in verified collocations ('passage en cal', 'commission cal') after an official-source check
- [2026-10-08 12:49] AGREED: Next: roadmap step 4, expertise facts refresh as its Status row states (E-7, E-9, D-8 facts, D-17 pointers, env-inside-wrapper, C-18 suite time, E-11 remainder PLI/Loc1/ANRU verified on an official source first)
- [2026-10-08 12:58] ASSUMED (review): Step 4 scope: dated observations in the L4 set (60/478/474 listings, 509/124/50 messages, 101 rows, 116 files, core item 2's 2 000-3 100 tests) are kept as evidence of their date, not rewritten; only the four files reviewed (REFERENCE, core, tenure pack, docker-ops pack) get the 2026-10-08 review date, so expertise-verify keeps one NEWER_RULING P2 per plan until the alert-email and scraping packs are reviewed — because bumping an unreviewed pack's date would claim a review. Alternatives: bump all six; rewrite every count to a command
- [2026-10-08 13:06] AGREED: Next: roadmap step 5, LICENSE as its row states (MIT + tests/fixtures/** third-party carve-out; composer.json license and description)
- [2026-10-08 13:14] ASSUMED (review): Licence layout: LICENSE holds the unmodified SPDX MIT text (so GitHub's detector reads it as MIT) and the tests/fixtures/** exclusion lives in tests/fixtures/NOTICE.md beside the material, named in a README Licence section; the NOTICE says the directory CONTAINS third-party captures and is excluded as a whole (synthetic corpus included). The gitignored local composer.lock's stale-hash warning is left alone. Alternatives: one LICENSE with an appended carve-out section (likely loses detection)
- [2026-10-08 13:23] AGREED: The tests/fixtures/** licence exclusion stays whole, synthetic corpus included (ratifies the 2026-10-08 licence-layout ASSUMED); next is roadmap step 6, T9 now-items as its row states (actions/images pinned by SHA/digest, CI badges, forward-only commit-subject rule)
- [2026-10-08 13:29] AGREED: Step 6 pinning: actions pinned by commit SHA with the version comment and the exact refresh command in ci.yml; NO Dependabot, because its dependabot/* branches and PRs conflict with the master-only rule (narrows C-15's recommended option)
- [2026-10-08 13:29] AGREED: Commit subjects: at most 72 characters from now on (C-16), past subjects never rewritten; CI's test job checks the pushed tip's subject (a batch push checks only its last commit)
- [2026-10-08 13:29] ASSUMED (review): Step 6 leaves Docker base images on tags (php:8.5-cli, composer:2), recorded in ci.yml's pin comment rather than the Dockerfile — because the floating patch tag is how PHP security fixes reach the watchers on each rebuild, a digest pin needs an updater that cannot read the shared PHP_VERSION ARG, and a Dockerfile comment would stale the deployed image. Alternatives: digest pins with a manual bump command
- [2026-10-08 14:15] AGREED: Next: roadmap step 7, migration step 0 as its row states (dependency-rule + network-guard tests, section-1 discovery tests re-rooted, PHPStan PHAR + baseline, shellcheck/yamllint in CI)
- [2026-10-08 15:05] ASSUMED (review): 7b: the pure set is a curated list (Rent/Core walked recursively + 37 named files across Rent/Config, Car, Job, Core), JobOutcome included as a pure two-case enum — because Car/Job/Core are flat namespaces where purity is a classification, not a folder. Alternatives: folder-only rule (impossible until step 13 splits Core).
- [2026-10-08 15:05] ASSUMED (review): 7b: Rent/Config/{Weights,NotifyPolicy} -> Scout\Config\Reader are the only baseline edges (Reader::fromFile opens the file); the baseline only shrinks, removed at step 8 when the fromReader factories move to the loader. Alternatives: fix now (scope creep into step 8), exclude both files from the pure set (hides the debt).
- [2026-10-08 17:01] ASSUMED (review): 7e: PHPStan at level 6 over src/php with all 76 current errors baselined (69 entries), the baseline shrink-only via reportUnmatchedIgnoredErrors — because levels 1-3 hold no behaviour defect (13 read) and level 8 (166) would baseline twice as much. Alternatives: level 5 (58), level 8 (166), fix the 13 low-level errors first (deferred to whoever touches those files).
- [2026-10-08 17:01] ASSUMED (review): 7e: fetch-phpunit.sh generalised into tools/fetch-phar.sh <tool> with a pin table, fetch-phpunit.sh kept as a wrapper — because a second 150-line verifier is two places for one security fix. Alternatives: a copy per tool, a Composer dev dependency (egress-blocked).
- [2026-10-08 17:01] ASSUMED (review): 7d: shellcheck at --severity=warning with the runner's own (unpinned, version printed) binary; yamllint pinned 1.37.1 in a private venv and asserted — because the runner image's pipx yamllint shadowed a plain pipx install. Alternatives: pin shellcheck too (no venv-style install on the runner), lint at info severity (hundreds of SC2016 notes on the ledger's literal seds).
- [2026-10-08 17:07] ASSUMED (review): 7c: the network guard checks that an Offline:: refusal is READ before the first curl_exec/stream_socket_client/fsockopen/mail call, not that it is acted on — because acting on it is each site's own behavioural test's job (NetworkAdaptersTest reddens when the HTTP guard goes). Alternatives: parse the following if/throw (fragile across the five sites' shapes).
- [2026-10-08 18:59] AGREED: Next after step 7: step 8, migration step 1 (ports: Store roles, Clock, health out of adapters, commute on the HTTP port) — chosen by the developer 2026-10-08.
- [2026-10-08 19:05] ASSUMED (review): Step 8 runs as six sub-steps, smallest risk first: 8a commute on the HTTP port, 8b ImapMailbox env read, 8c Clock, 8d Reader edges, 8e health out of adapters, 8f Store role interfaces — because each is one reviewable commit and the guards from step 7 catch a slip. Alternatives: the review's order (Store roles first), one big commit.
- [2026-10-08 19:05] ASSUMED (review): 8c resolves the Clock once per process from the existing nowIso string seam (strangler) rather than changing every test to pass a Clock — because ~13 test sites keep working and the ambient fallbacks still all go. Alternatives: Clock-typed constructors everywhere now (test churn), required non-null nowIso strings (stays stringly typed).
- [2026-10-08 19:05] ASSUMED (review): 8e and 8f rely on the nightly ledger rather than a local full run (PacedSource and Rent/Store are named ledger triggers; the full ledger has never run in the dev image) — the nightly result is read and recorded on row 8 before step 9. Alternatives: run the Store/Pacer shards locally (hours, uncontrolled load on this box).
- [2026-10-17 10:05] ASSUMED (review): 8c's seam test (RentScoutCommuteSeamTest departures) uses a planning fake that answers /places with the queried postcode and /journeys with a duration, not the recording fake — because matchesPostcode() refuses an unanswered geocode, so /journeys (where datetime is) is never reached. Alternatives: assert on NavitiaCommute directly (misses the CLI clock hop), a Navitia fixture file (more surface).
- [2026-10-17 10:20] ASSUMED (review): 8e not started on 2026-10-17: the unattended window and every gate rule expire at 09:47Z and 8e (13 health() bodies, a new service, PacedSource + RunStore with nightly-only certification, CLAUDE.md and health.md rewrites) cannot be committed whole before then; a half-moved 8e at the mode flip is the dirty-tree state recover-session cleaned that morning. Basis: advisor() agreed. Alternatives: start 8e and stop mid-way (worse), 8f (also nightly-certified).
- [2026-10-17 10:53] AGREED: 8e is split into two commits (developer ruling): 8e-1 adds the application-level health service and each source's health() delegates to it, with no test change; 8e-2 removes health() from the Source ports (rent, car, job) and migrates the 106 test call sites, the six ledger cases and the docs. Each half leaves a green tree and fits one window.
- [2026-11-15 13:06] AGREED: Run /rules-split on CLAUDE.md only after 8e-1 lands: the 2026-11-15 dry run (rows 1-6, ~128 lines, ~18 % of tokens) moves the $nowIso/journalMode() Store::health() MUSTs that 8e-1 changes; rerun the dry run then, with .claude/settings.json (Q41) resolved first.
- [2026-11-15 15:33] AGREED: 8e-1 amends ONE test, against the 2026-10-17 'no test change' clause: PatternMissEscalationTest's structural assertion required '->escalate(' in every counting source's health() body, so it now asserts routing through Core/SourceHealthService plus escalate() inside the service; the other 105 test call sites stay untouched (developer ruling).
- [2026-11-15 17:32] AGREED: From 2026-11-15 on, every per-task 3C/6C gate is certified by advisor() alone and the per-gate tier question is not asked again (developer ruling); the CLAUDE.md milestone MAXIMAL panel ruling is unchanged.
- [2026-11-15 17:40] AGREED: /rules-split re-derived after 8e-1 (2026-11-15 dry run): defer the whole split until after 8e-2 (developer ruling). Only the 19-line LandlordRegistry note is free now; the Store-tests bullet with its $nowIso paragraph (lines ~657-714, at least one inbound anchor in StoreEvidenceTest) moves whole to a new store.md after 8e-2; the robots.txt runtime paragraph stays (car sources and CarScout use Robots too); § Claude config stays until drift-scan.sh:169 also reads the rule files.
- [2026-11-15 18:35] AGREED: 8e-2 plan approved as written (developer ruling); implementation starts only after the next nightly's result is recorded on the 8e-1 row.
- [2026-11-15 18:35] AGREED: 8e-2: the three pipelines take an optional Core/SourceHealthReader collaborator (default: SourceHealthService on the store's RunStore); only the 9 scripted rent routing tests inject one, and a new default-reader pipeline test plus a ledger case pin the default (developer ruling).
- [2026-11-15 18:35] AGREED: 8e-2 removes rent Store::health() (about 55 test calls move to runs()->health()) rather than keeping or deferring it (developer ruling).
- [2026-11-15 18:35] AGREED: 8e-2 may update .claude/agents/completeness-reviewer.md's health() wording, but only after the exact diff is shown to the developer and approved (developer ruling).
- [2026-11-15 22:42] AGREED: 8e-2 waiting rule relaxed (developer ruling): the ledger is dispatched now on e0e4f4c and 8e-2 step 1 starts locally, but no 8e-2 commit lands until that ledger's result is recorded on the 8e-1 row.
- [2026-11-16 00:08] ASSUMED (review): 8e-2: the store parameter is removed from six source constructors (VehicleEmailSource, JobDigestEmailSource, JobEmailSource, EmailAlertSource, FixtureSource, HttpJsonSource) rather than suppressing PHPStan property.onlyWritten - because health() was its only reader, so it became dead weight in ~66 call sites. Alternatives: keep it with a baseline entry (rejected: the baseline only shrinks).
- [2026-11-16 00:08] ASSUMED (review): 8e-2: three ledger cases are retired with their reasons recorded in place (recency ignores the clock, PacedSource::health drops the clock, the car heartbeat reads health without the clock) - because the clock is now a required non-nullable argument, so the mutations no longer have a target; they are replaced by 2 PacedSource forwarder cases and 3 default-reader cases, all measured changed=1 and reddening a behavioural test. Alternatives: re-derive them against a type the language enforces (rejected: a mutation PHP refuses to parse proves nothing).
- [2026-11-16 04:22] ASSUMED (review): 8e-2: ledger 5084 (car beat clock) is retired, not re-derived as a fixed past instant as planned, because a past clock reads every run as future-stamped and RunStore answers STALE by design (measured: CarScoutTest stays green). Replaced by three per-CLI wall-clock cases on healthOf(), plus a new car doctor test that asserts a HEALTHY verdict, since none existed and the car case reddened nothing without it. Alternatives: a lagging clock (rejected: whether it is caught depends on each test's seed-to-watch gap).
- [2026-11-16 07:22] AGREED: 8e-2: completeness-reviewer.md item 4 names the ReportsHealth half (patternMisses, feedSilentDays) in place of health(), applied as the diff shown (developer ruling).
- [2026-11-16 08:51] AGREED: Watchers restarted on 8e-2 (1136ca0) after the 2026-10-08 stop (developer ruling: build and start, chosen with the stop and the notification backlog stated).
- [2026-11-16 09:04] AGREED: Autohero same-lot redirect: follow a redirect whose target is the same lot plus a query string (an A/B ?utm_expid), as a renamed slug already is; TDD fix in SitemapVehicleSource::sameLotTarget() with a counterweight (developer ruling).
- [2026-11-16 09:04] AGREED: freelance_informatique stays enabled; its opportunity alerts stopped at the portal after 2026-09-30 and the developer checks the subscription on the site (developer ruling).

## Formal Plan

**Target (ruled):** DDD + Hexagonal, with Clean Architecture's dependency rule as the enforcement and not its folder
rings, plus LIGHT CQRS: query services over the same SQLite, no command bus, no event sourcing. **Bar:** portfolio-grade.
The motivation is maintainability, a pure core the phorj transpile can lift, real Rent/Car/Job reuse, and demonstrating
an expert full dev process.

**Where the code stands** (no path lets an excluded tenure reach a notification today; the suite is
`OK (5769 tests, 16836 assertions)` in the dev image, 2026-10-07):

| # | Theme | Sev | Findings |
|---|---|---|---|
| T1 | The §1 eligibility rule holds by call-site discipline, not by construction. The cluster policy sits in the SQLite Store and Pipeline; the send gate is guarded by a text-scanning test; `Classification` can hold excluded+MATCH; veto provenance is not stored | P1 | A-1,A-2,A-3,A-6,A-12,B-1,B-4,C-7 |
| T2 | The application layer is inside the CLI (`RentScout` 3,439 lines, `runOnce` ~807 lines) | P1 | A-4,B-3,C-1,C-6,C-17,A-15 |
| T3 | No driven ports: a concrete Store (43 public methods), no clock port, 65 `getenv` calls, adapters compute their own health | P1 | A-5,B-2,B-10,B-11,C-5,C-11,B-13 |
| T4 | Car/Job are copy-paste twins (~79 %), "a new domain is one entry" is false, and Car/Job import Rent | P1 | A-7,A-9,A-10,B-7,B-12,B-14,C-2,E-1,E-3,E-4,E-5 |
| T5 | Generic Core carries domain knowledge (§1 acronyms in `Core/Text`) and infrastructure (RunStore, transports) | P1/P2 | A-8,B-6,B-9,E-2,E-6 |
| T6 | Nothing enforces the architecture: no static analysis, no dependency-rule test, CI shell lint is `bash -n` only | P1 | B-5,C-3,C-12 |
| T7 | `doctor` looks like a read and writes a run | P2 | B-8 |
| T8 | Small defects: floor-label divergence (−1), a match with empty reasons, commute failures swallowed twice, `mergedWith()` field-by-field copy | P2/P3 | A-14,A-16,A-11,C-10 |
| T9 | Public-repo basics: no LICENSE ("proprietary" on a public repo), no CHANGELOG/tags, pinning by tag | P1/P3 | C-4,C-9,C-15,C-16 |
| T10 | Docs: no ADRs, finished plans never closed, contradictions, CLAUDE.md fails its own boundary test, 44 % comment lines | P1/P2 | E-13..E-17,C-8,C-13,A-17,C-18 |
| T11 | Framework sync and expertise currency | P1-P3 | D-1..D-18,E-7..E-12 |

**Migration order (lane B).** Ledger churn per step is an estimate. `tests/test-sabotage-applies.sh` runs after EVERY step:
the 2026-09-01 RunStore extraction silently staled 39 of 607 cases.
- **0. Lock first — a precondition, not optional.** Dependency-rule test, network-guard test, the §1 discovery tests
  re-rooted to all of `src/php` with a rent selector. PHPStan arrives here as a pinned PHAR with a baseline, raised
  gradually; shellcheck and yamllint join CI. No ledger case changes.
- **1. Ports without moving code.** Store role interfaces, Clock, health lifted out of the adapters, commute onto the HTTP
  port (C-10's port half). About 0-5 cases.
- **2. Shared Car/Job application layer.** No §1 exposure. About 60 path rewrites and 15-25 expression rewrites.
- **3. Light CQRS and the `doctor` read/command split.** About 50 cases.
- **4. §1 cluster policy as a Rent/Core aggregate; the typed send gate in Rent/Application.** MAXIMAL certification on a
  frozen commit. About 18 cases.
- **5. Rent use cases out of `RentScout`.** About 136 cases, 40-60 of them rewritten.
- **6. Optional verbatim moves** (Core split, Car/Job folders). Path rewrites only.

**Independent quick wins**, in this order: framework fixes → T8 small defects (red test first; the commute port moves to
step 1) → CALEOL → expertise facts → LICENSE → T9 now-items. The remaining T9 items attach to migration milestones.

## Status
<!-- progress-block v1 -->
| # | Step | Size | State | Evidence | Files |
|---|------|------|-------|----------|-------|
| 1 | Framework sync fixes, SAFE-NOW (D-1 panel via /certify, D-2 main-plan Decisions Log heading, D-3 MAXIMAL/two-clean wording, D-4/D-5 scout-lenses, D-7 non-stop close, D-9 plan-location, D-10 Rule 10 cadence, D-12 dead cite, D-13 drift-gate claim, D-14, D-18; D-17 moved to step 4) | M | done | 5f3061f | CLAUDE.md, .claude/** |
| 2 | T8 small defects, red test first: floor label (A-14), empty-reasons match (A-16), mergedWith reflection guard (A-11: already guarded, comment only), commute failures counted (C-10 non-port half; the port move rides with step 8) | M | done | d292b6e | src/php/Rent/**, src/php/Car/**, src/php/Job/** |
| 3 | CALEOL (E-11): verify the term on an official source, then a procedural social tell + red-first synthetic corpus case + sabotage + surface matrix | M | done | daa7975 | src/php/Rent/Core/TenureClassifier.php, tests/fixtures/rent/tenure/corpus.json |
| 4 | Expertise facts refresh (E-7, E-9, D-8 facts only: counts, HC-rent ruling, post-review commits; D-17 /long-run and /ci-watch pointers; expertise-core's ledger row must say `env` goes inside tools/in-docker.sh; C-18: the dockerised suite now takes ~3 min, not 62 s; E-11 remainder: one "deliberately conservative" row each for PLI → UNKNOWN, Loc1 under loc'avantages → excluded, ANRU as an agency not a regime, verified on an official source first) | S | done | e6d882e | .claude/rules/expertise-core.md, .claude/EXPERTISE-REFERENCE.md, .claude/skills/ |
| 5 | LICENSE: MIT + tests/fixtures/** third-party carve-out; composer.json license and description | S | done | f87e5b4 | LICENSE, composer.json |
| 6 | T9 now: actions pinned by commit SHA (images stay on tags, see the ASSUMED entry), CI badges, forward-only 72-char commit-subject rule + CI tip check | S | done | 6bcbe13 | .github/workflows/ci.yml, tests/test-ci-workflow.sh, README.md, CLAUDE.md |
| 7 | Migration step 0: §1 discovery guards re-rooted (e5c31c0), dependency rule (8513b40), network guard (2a0c716), shellcheck/yamllint in CI with the yamllint pin enforced (e09b383, 9f05f1a), one PHAR verifier (5092b23), PHPStan level 6 + shrink-only baseline (a529a61) | M | done | a529a61 | tests/php/Repo/**, .github/workflows/ci.yml, tools/**, phpstan.neon, phpstan-baseline.neon, .yamllint |
| 8 | Migration step 1: ports (Store roles, Clock, health out of adapters, commute on HTTP port) | L | doing | - | src/php/** |
| 9 | Migration step 2: shared Car/Job application layer | L | todo | - | src/php/Car/**, src/php/Job/** |
| 10 | Migration step 3: light CQRS query services + doctor split | M | todo | - | src/php/** |
| 11 | Migration step 4: §1 cluster aggregate + typed send gate (MAXIMAL cert, frozen commit) | L | todo | - | src/php/Rent/** |
| 12 | Migration step 5: Rent use cases out of RentScout | L | todo | - | src/php/Rent/Cli/** |
| 13 | Migration step 6: optional verbatim moves (Core split, Car/Job folders) | M | todo | - | src/php/** |
| 14 | Docs overhaul: ADRs (docs/adr), close/ledger the 3 finished plans, README front door with diagram, CLAUDE.md slimmed to its boundary test, incident history out of code comments | L | todo | - | docs/**, README.md, CLAUDE.md |
| 15 | Infection pilot on Rent/Core (pcov in dev image + CI), compared against the ledger | M | todo | - | Dockerfile, compose.dev.yaml, tools/** |
| 16 | T9 at milestones: CHANGELOG + tags (first tag at the step-0 freeze), CONTRIBUTING, SECURITY | M | todo | - | CHANGELOG.md, CONTRIBUTING.md, SECURITY.md |
| 17 | Expertise restructure (dedupe 5-10x copies, checkable sources, session load) | M | deferred | - | .claude/** |
<!-- /progress-block -->

**Step 7 sub-steps** (2026-10-08; one commit each, every new guard red-first plus a ledger case; certification: one
`advisor()` per sub-step gate under the schedule, the MAXIMAL panel deferred to the migration milestone at step 11):

- **7a** Re-root the §1 discovery guards at `src/php`: `SectionOneGateCallSitesTest` (rent-scoped files: namespace
  `Scout\Rent\…` or code naming `Scout\Rent\Notify\Formatter`; measured identical to the old `src/php/Rent` set),
  `AcknowledgeCallSitesTest` (any `->acknowledge(` outside an `acknowledge()` method = the three pipelines),
  `PatternMissEscalationTest` (recursive discovery of the 10 implementors). Each gets a premise that goes red if its
  root is narrowed again.
- **7b** `DependencyRuleTest`: pure rings may not import infrastructure or use I/O and clock primitives; a shrinking
  baseline points at step 8. As landed (8513b40): the primitive half found nothing in a pure file, so its baseline
  is empty; the reference baseline is two edges, `Rent/Config/{Weights,NotifyPolicy}` → `Config\Reader`.
- **7c** `NetworkPrimitivesAreGuardedTest`: in every method doing network I/O (`curl_exec`, `stream_socket_client`,
  `mail(`), an `Offline::` call comes first; premise = the five methods measured 2026-10-08.
- **7d** shellcheck (`--severity=warning`) and yamllint (repo `.yamllint`: `truthy` keys unchecked, line length
  measured) in CI's fast job; versions printed.
- **7e** PHPStan 2.3.0 via `tools/fetch-phar.sh phpstan` (one verifier for both PHARs, sha256 + GPG; the planned
  `fetch-phpstan.sh` copy was not written), `phpstan.neon` at level 6, a shrink-only baseline, a CI step.

**Step 8 sub-steps** (2026-10-08; one commit each, smallest risk first, `test-sabotage-applies.sh` after every
move, one `advisor()` per gate):

- **8a** Commute on the injected HTTP port (C-10's port half): `RentScout::commutePlanner()` hands `NavitiaCommute`
  the CLI's `$this->http` instead of a fresh `CurlHttpClient`, so a CLI-level test can observe commute traffic.
  `$this->http` is the raw client (robots is a separate `RobotsResolver`), so PRIM gains no robots check. Commute is
  ON only in production: 8a is verified on the deployed first pass, and NO step-8 redeploy happens before the
  2026-10-09 00:47 phase-2 quota reading, which measures the current deploy.
- **8b** `ImapMailbox::feedSilentWindowNote()` stops reading `IMAP_SINCE_DAYS` from the environment (B-13); the
  window comes from the value the composition root already passes.
- **8c** A Clock port (B-10, C-11's clock half): `Core/Clock` (`now(): DateTimeImmutable`), `SystemClock`,
  `FixedClock`. The clock is resolved ONCE per process from the existing `nowIso` seam (so tests keep passing a
  string) and handed down; the ambient wall-clock fallbacks go (measured 2026-10-08: RentScout ×4, CarScout,
  JobScout, DetailHydrator, NavitiaCommute, ImapMailbox, AlcopaVehicleSource, FileTransport). Durations
  (`hrtime`/`microtime`) stay: a stopwatch is not the clock. A guard test pins "only `SystemClock` reads the wall
  clock". **The `health(?string $nowIso)` signatures are left alone here**: 8e deletes them from the ports.
  Docs: `docs/ARCHITECTURE.md` rows for the three classes. **Landed `3044c67` (2026-10-17)**; the B-5 ledger case
  re-derived (`(*FAIL)`); the deployed first pass is still owed (the watchers were stopped 2026-10-08 at the
  developer's request).
- **8d** `Weights::fromReader()` / `NotifyPolicy::fromReader()` move into the loader; the 7b baseline empties.
  **Landed 2026-10-17** (`ConfigLoader::weightsFrom()` / `notifyPolicyFrom()`, bodies moved byte-identical); the
  baseline ledger case re-derived against the empty declaration (reddens `testEveryBaselineEdgeStillExists`).
- **8e** Health out of the adapters (B-11): one application-level service does `escalate(runLog->health(…))` once
  and takes `DateTimeImmutable $now` NON-NULLABLE; `health()` leaves the Source ports (rent, car, job). First read
  all 13 `health()` bodies: `EmailAlertSource`'s is not a one-line delegation (per-source `feed_silent_days`), and
  `PacedSource`'s delegation is what `PatternMissEscalationTest`'s decorator carve-out reads. That test is re-aimed
  at the one place with its own measured sabotage, and the B-4 case on it is RE-DERIVED, not just re-applied.
  `RunStore`'s `$now ?? last-run epoch` branch (the "STALE never fires" hole) becomes dead and is deleted, with a
  STALE test that fires without a seam. Docs: `.claude/rules/health.md` and CLAUDE.md § Testing say `doctor` and
  the run loop "MUST pass `$nowIso`" — rewritten to say why forgetting is now impossible, not deleted.
  **Reading done 2026-10-17 (no code yet)** — the inventory 8e starts from:
  - **The 10 source bodies are one shape**: `patternMisses->escalate(<runLog>->health(name(), $nowIso[, feedSilentDays]))`.
    Rent `FixtureSource`/`HtmlSource`/`HttpJsonSource` and car `AlcopaVehicleSource`/`SitemapVehicleSource` pass no
    threshold; `EmailAlertSource`, `VehicleEmailSource`, `JobEmailSource`, `JobDigestEmailSource` pass
    `definition->feedSilentDays`. Rent reads `$this->store->health()`, car and job `$this->store->runs()->health()`.
    `PacedSource::health()` is a pure delegation. So the service needs, per source, exactly: its name, its
    `PatternMissLog` (`CountsPatternMisses`) and an optional `feedSilentDays`, which is the whole port surface to replace.
  - **Reach**: 23 `->health(` call sites in 17 `src/` files (the three CLIs, the three pipelines, the store, the
    sources), and **106 in 23 test files**. The test count is the cost driver; plan the test migration as its own pass.
  - **Ledger cases on these bodies, each to RE-DERIVE and measure (not re-apply)**: `tests/sabotage-check.sh` lines
    2136 (PacedSource delegation, which the escalation carve-out reads), 4206 (rent escalate removed), 4721 (rent
    `feedSilentDays` dropped), 5059 (`$s->health($this->now())` loses its clock), 5331 (car escalate
    neutralised), 6152 (job health not escalated). The nightly is the certification (§ Ledger for 8e and 8f).
  **Split into two commits (developer ruling 2026-10-17 10:53)**, each leaving a green tree and each sized for one
  window (~3 h):
  - **8e-1 — the service, behind the old ports.** Add the application-level health service: given a source's name,
    its `PatternMissLog` and an optional `feedSilentDays`, it does `escalate(<runLog>->health(…))` once. Every
    source's `health()` body becomes a one-line delegation to it; the port signatures, every caller and every test
    stay as they are. The cases that target the BODIES (4206, 4721, 5331, 6152) are re-derived here, against the
    service, because that is where `escalate` and the threshold now live. 2136 and 5059 do not move. `RunStore`
    and the docs are untouched.
    **8e-1 plan (2026-11-15, Large):** `src/php/Core/SourceHealthService.php` (`final readonly`, constructor
    `RunStore`, `of(string $name, PatternMissLog $misses, ?string $nowIso, ?int $feedSilentDays = null)`; the clock
    stays a nullable string here, because a defaulted `now` would make `STALE` fire where it does not today);
    rent `Store` gains `runs(): RunStore`, as car and job have (`Redact` sits in `RunStore::recordRun()`, so it opens
    no unredacted write path); the 9 counting bodies become `(new SourceHealthService(<run log>))->of(...)`, handing
    over `$this->patternMisses`. Tests: a NEW `tests/php/Core/SourceHealthServiceTest.php` (blind log escalates, the
    per-source threshold reaches the run log, the clock reaches it), red first; the ONE amended assertion in
    `PatternMissEscalationTest` (ruling 2026-11-15 15:33) requires the body to pass `$this->patternMisses` to the
    service and the service to call `->escalate(`. Ledger: 4206, 4721, 5331, 6152 re-derived and measured against
    their 2026-11-15 baseline (which test each reddens); three new cases on the service, placed beside 4206.
    Docs: the new class only, as 8c did (`docs/ARCHITECTURE.md` row and diagram node, CLAUDE.md's Core row); the
    "MUST pass `$nowIso`" text stays for 8e-2. `Rent/Store/` is touched, so the nightly certifies the commit.
    **8e-1 landed 2026-11-15** (`git log -1 -- src/php/Core/SourceHealthService.php`): suite `OK (5847 tests, 17158
    assertions)` in the image, PHPStan clean, 1106 expressions apply, drift-scan 0/0/0, `test-ci-workflow` 71/0. The
    seven cases were measured on scratch copies: each changes 2 lines, parses, and reddens a behavioural test. 4206 →
    `HtmlSourceDetailTest`, 4721 → `FeedFreshnessTest`, 5331 → `VehicleEmailPatternMissTest`, 6152 → the three job
    tests (all as on the baseline). The three new service cases redden `SourceHealthServiceTest` plus rent, car and job
    behaviour tests. The test and docs clauses on the 8e-1 bullet above are superseded by the 15:33 ruling and this
    plan. Rent `Store::health()` has no caller left in `src/` (a pure pass-through, kept until 8e-2 removes it from
    the ports). The seven cases were first judged by a scratch measure script, then by `run_sabotage` itself: a filtered run in the image
    on 2026-11-15 gave `7 sabotage(s) detected, 0 undetected`, both baselines green (a PARTIAL RUN, not the ledger). **Full
    ledger RECORDED 2026-11-16:** run 43765202169 (dispatched, ruling 2026-11-15 22:42) on `e0e4f4c`, which carries
    8e-1: all six shards and the fast job `success`, `1087 sabotage(s) detected, 0 undetected` (181 ×5 + 182),
    21:42Z → 23:28Z. 8e-1 is certified by the ledger; the 8e-2 commit may land.
  - **8e-2 — off the ports.** `health()` leaves `Source`, `VehicleSource` and `JobSource`; the CLIs and pipelines
    call the service with a NON-NULLABLE `DateTimeImmutable $now`; the 106 test call sites migrate; 2136
    (`PacedSource`, with `PatternMissEscalationTest`'s carve-out re-aimed) and 5059 are re-derived; `RunStore`'s
    `$now ?? last-run epoch` branch is deleted with its seamless STALE test; the CLAUDE.md § Testing and
    `.claude/rules/health.md` "MUST pass `$nowIso`" text is rewritten. 8e-2 is the half that touches `PacedSource`
    and `RunStore`, so it is the one the nightly certifies; 8e-1 still gets the full ledger the night after it lands.
    **8e-2 plan (2026-11-15, Large; implementation waits for the 8e-1 nightly to be recorded above).** Inventory
    re-derived 2026-11-15 (grep, not recalled): 109 `->health(` hits in 24 test files (33 pass no clock), 11 test
    doubles implementing `health()` (two return a SCRIPTED verdict: `PipelineRunTest`'s `FakeSource(…, health:)` feeds
    ~9 alert-routing tests, `PacedSourceTest` records the clock it was handed), 11 `src` caller lines (3 CLIs, 3
    pipelines), 4 `instanceof CountsPatternMisses` that the new port makes always-true (`RentScout:447`, `CarScout:220`,
    `JobScout:202`, `PacedSource:119` with its fresh-log fallback), 14 Markdown files naming `health()`. **Ledger: at
    least 10 cases move, not 2** — 2136 (`PacedSource` clock), 5084 (ex-5059, car heartbeat clock), 956 (`if ($nowIso
    !== null)` in `RunStore`, a guard that goes) AND the seven 8e-1 cases (4210, 4216, 4221, 4227, 4744, 5358, 6181),
    because the service signature changes under them; the 50 expressions on `RunStore.php` are re-checked by
    `test-sabotage-applies`. **Clock equivalence MEASURED 2026-11-15** on a scratch copy (deleted after the measurement):
    `$nowIso ??= <last-inserted run's at>` at the top of `RunStore::health()` → `Tests: 5847, Failures: 2`, both copy
    artefacts (`bin/scout`, `tools/dump-eml.php` not copied), no health test changed verdict. So the 33 clockless calls
    take the last-inserted stamp with no verdict change; the tests OF the no-clock contract (found by name, since they
    still pass under the measurement: `SourceHealthServiceTest:97`, `RentScoutTest:1130`'s "WITHOUT a clock" half,
    `StoreTest:1484`) are retired with the reason recorded.
    - **Port.** `Core/ReportsHealth extends CountsPatternMisses { name(): string; feedSilentDays(): ?int; }`; `Source`,
      `VehicleSource`, `JobSource` extend it and lose `health()`. The four email sources return their
      `definition->feedSilentDays`, the other five `null`; `PacedSource` forwards both (its fresh-log fallback goes).
      The four always-true `instanceof` checks are deleted (PHPStan; the baseline only shrinks).
    - **Service.** `SourceHealthService::of(ReportsHealth $source, DateTimeImmutable $now): SourceHealth`, behind a
      `Core/SourceHealthReader` interface the three pipelines take as an optional constructor collaborator, in the
      style of their existing defaulted collaborators (classifier, engine, dedup, formatter). The default (the service
      on the store's `RunStore`) is the production path AND what every pipeline test that injects nothing runs — the
      CLIs and all car/job pipeline tests inject nothing, and only the 9 scripted-verdict rent routing tests
      (`PipelineRunTest` 1394–1574) inject a scripted reader. Cost MEASURED 2026-11-15 (scratch copy, rent
      `Pipeline::alertOnHealth()` reading `runs()->health()` instead of the double): `Failures: 7` = 2 copy artefacts
      + 5 scripted routing tests, all among the 9 — **0** of the other ~161 `FakeSource`s (170 total) gains an alert,
      so no unscripted rent test changes. **That same measurement was a sabotage nothing durable caught**: a rent
      pipeline reading the raw run log (no miss escalation, no per-source threshold) reddened only scripted tests,
      which will inject their own reader after 8e-2 — the beat-reads-`Store::health()`-by-name defect `health.md`
      records, opened at every call site. So: a NEW red-first rent pipeline test through the DEFAULT reader with a
      real counting source, where a pattern miss and a per-source `feed_silent_days` each change the alert sent; the
      same one-line swap is tried on `VehiclePipeline` and `JobPipeline` to see whether car and job need one too; the
      per-domain default-reader ledger case must redden it; and `PatternMissEscalationTest`'s structural assertion,
      whose subject (the bodies) goes, is re-aimed at the CALLERS: `RunStore::health()` has exactly one caller in
      `src/`, the service. CLIs call the service directly (doctor, the beat).
      **Clock hops, named:** CLIs hold `Clock::now()` (an instant) and pass it as is; pipelines hold `string $nowIso`
      and convert ONCE with `new DateTimeImmutable('@' . RunStore::epoch($nowIso))`, reusing the strict parser the
      time tests pin; the service formats the instant back to ISO for `RunStore::health()`, which parses it with that
      same `epoch()`. No second parser. Losing the offset on `'@'` is harmless: `RunStore` only ever hands `$nowIso`
      to `epoch()` and never prints it (read 2026-11-15, lines 582–743, 1024–1030).
    - **RunStore.** `health(string $sourceName, string $nowIso, ?int $feedSilentDays = null)`: the clock is
      required, `windowCounts()`'s `$now ?? last-run` branch and every `$nowIso !== null` guard go. Rent
      `Store::health()` (pass-through, no `src` caller) is removed; its ~55 test calls move to `runs()->health()`.
    - **Order** (the SUITE green after each step; PHPStan is red from (1) until (3) removes the nullable port clock,
      and green before the commit): (1) `RunStore::health()` takes a required clock, the fallback and guards go; the
      33 clockless test calls take the last-inserted stamp (measured above). Read, not grepped: `StoreTest:1484` is a
      mean-and-count test and KEEPS its assertions (clock `2026-08-05T09:00:00+00:00`, comment rewritten);
      `RentScoutTest:1130` loses only its "WITHOUT a clock" assertion; `SourceHealthServiceTest:97` (the 8e-1 null
      clock) is retired. The new STALE-without-a-seam test goes through the rent STARTUP beat (`RentScout` `--watch`,
      the `isDue()` beat before the first pass, "no pass has run yet in this process"; `RentScoutHeartbeatTest`): a
      health read no run precedes, unlike `doctor`, which records its own run first and so can never differ (the
      RETIRED ledger note says why), and unlike the in-loop beat, which follows a pass. The wrong-clock twin of 5084
      on the rent beat must redden it. (2) `ReportsHealth` +
      service signature + reader, red-first `SourceHealthServiceTest`. (3) ports lose `health()`; sources, doubles,
      callers migrate; the four `instanceof` go. (4) `Store::health()` out (~55 test edits in `StoreTest` and
      `StoreFeedSilenceTest`; it is on no port, so this is an explicit scope line — dropping it leaves a dead
      pass-through). (5) docs.
    - **Ledger.** "Drops the clock" cases cannot become null/no-argument (a TypeError reddens everything for the wrong
      reason): 4227 and 5084 are re-derived as a WRONG clock (a fixed past instant) and measured. **2136 is retired**
      with the reason recorded — `PacedSource` carries no clock any more — and its guarantee moves to the rent call
      site; the clock-recording double in `PacedSourceTest` goes with it; rent and job each get a twin of 5084 if they lack one. New cases on `PacedSource`'s forwarders
      (`feedSilentDays()` → `null`, `patternMisses()` → a fresh log), with `PatternMissEscalationTest`'s decorator
      carve-out re-aimed at them; one case on the pipeline's default reader per domain. Every case measured on a scratch copy
      (lines, `php -l`, which behavioural test reddens), then one filtered `run_sabotage` run; the nightly certifies.
    - **Docs** (grep list): CLAUDE.md § Architecture interface block + Core row, § Testing "MUST pass `$nowIso`",
      § Credentials (`Store::health()` interpolates); `.claude/rules/health.md` (the "ONE funnel"
      `EmailAlertSource::health()`); docblocks of `Source`, `FeedFreshness`, `PacedSource`, the service;
      `docs/ARCHITECTURE.md`, `spec/PROJECT_BRIEF.md`, README, the two domain skills, `EXPERTISE-REFERENCE.md`.
      `.claude/agents/completeness-reviewer.md` only with the developer's go. Archive and dated plan/notes text is
      history and stays. Before rewriting the CLAUDE.md `$nowIso` paragraph, grep every test that quotes a phrase
      from the Store-tests bullet (`StoreEvidenceTest` cites "CLAUDE.md § Store tests").
    - **Verify:** suite + PHPStan in the image, `test-sabotage-applies`, drift-scan, `test-ci-workflow`, the filtered
      ledger run; `advisor()` at 6C (ruling 2026-11-15 17:32).
    **8e-2 built 2026-11-16** (`git log -1 -- src/php/Core/ReportsHealth.php`): suite `OK (5861 tests, 17352
    assertions)` in the image, PHPStan clean, all 1111 expressions apply, drift-scan 0/0/0, `test-ci-workflow` 71/0.
    Deviations from the plan above, each logged in the Decisions Log: the store parameter left six source
    constructors (it had no reader once `health()` went); 5084 is RETIRED rather than re-derived as a fixed past
    instant, because a past clock makes every run future-stamped and `RunStore` answers `STALE` (clock skew) by
    design, so the car beat test stays green under it (measured). In its place, three cases replace each CLI's
    clock with the WALL clock in its one `healthOf()` helper. The car one reddened nothing, because no car CLI
    test asserted a HEALTHY verdict, so `CarScoutTest::testDoctorCallsAFreshRunHealthyOnItsOwnClock` was added and
    reddens under it. Every new or re-derived case (18) was measured on a scratch copy: each changes 1 line,
    parses, and reddens a behavioural test, not only `PatternMissEscalationTest`. A filtered `run_sabotage` run in
    the image gave `18 sabotage(s) detected, 0 undetected`, with both baselines green. That is a PARTIAL RUN, so the
    nightly after the commit certifies it. The rent startup-beat test (`testTheStartupBeatCountsASourceStaleAfterEightDarkDays`)
    is reddened by the existing consequence case "STALE never fires", measured on 2026-11-16, and NOT by the
    clock twins measured: a far-past clock answers STALE, and the wall clock makes the run staler. A clock lagging
    about the test's seed-to-watch gap (8 days) would redden it; its detection depends on that gap, as the 04:22
    entry says. **Not certified by execution here:** the remaining ledger cases on `RunStore.php`, `PacedSource.php`
    and the three pipelines were only shown to still APPLY. Their detecting tests moved under them (about 55 calls
    to `runs()->health()`, 33 clockless calls given a stamp, three no-clock tests retired), so which test each one
    reddens is for the next nightly on the 8e-2 sha to say. Record it here before 8f.
    **Deployed 2026-11-16 08:32 +01:00 (developer ruling: build and start)**, after the watchers had been stopped
    since 2026-10-08 ~19:47 at the developer's request. `scout:local` was absent (no rollback tag possible);
    `tools/backup-state.sh` copies first (rent 7409, car 7710, job 2196 rows, integrity ok); `verify-deploy` passes
    (3 running on the current image). Rent first pass: the STARTUP beat said `0/8 source(s) en bon état` (5 weeks
    dark, the STALE path 8e-2 pins), then 1594 listings, 498 matches (439 queued under the push line), 9 individual
    pushes plus price drops, 4 `SOURCE_RECOVERED`, and the 8h floor drained 50 of 785 « à vérifier ». Job: one pass,
    `freelance_informatique` BROKEN (80 empty runs, last portal message 2026-09-30, predates the stop). Car:
    `alcopa` BROKEN at the startup beat. **Corrected 2026-11-16 (this sentence first said "first pass still running at
    +16 min, 71 Autohero lots skipped"; both were wrong):** car finished its first pass at +5 min (07:37:51Z, 188
    listings) and five by +57 min. In EACH pass all 50 of Autohero's budget slots went to the same 50 lots answering
    HTTP 302 (250 lines, 50 distinct ids), so Autohero read no new lot at all; its run log said `ok` with 4022 items
    throughout, because that count is the sitemap index, not lots read. Fixed by the same-lot redirect commit below.
    The 8c deployed first pass this row owed is now done. **Nightly:** scheduled run 2026-11-16 10:41Z on `d82ee70`
    (contains `1136ca0` and `be34bde`), in progress at 11:09Z. **Recorded 2026-11-30: that run SUCCEEDED** [Verified: `gh run list --event schedule`],
    so the 8e-2 nightly condition is met and 8f may start. Every nightly since then except 11-20 and 11-28 is red on
    one timing-out case: read `docs/plans/audit-2026-11-27.plan.md` F12 before trusting a nightly for 8f.
- **8f** Store role interfaces (B-2, A-5, C-5 option 2): `SectionOneReadings`, `SeenSet`, `DigestQueue`,
  `DetailCache`, `CommuteCache`; `Store` implements them, consumers are typed to the role they use. No table moves.
- **Ledger for 8e and 8f.** `PacedSource.php` and `Rent/Store/` are on CLAUDE.md's "run `sabotage-check.sh` after
  any change" list, and a filtered run does not satisfy it. The NIGHTLY is the run for those two sub-steps: their
  commits say so, and the next morning's nightly result is read and recorded on this row before step 9 starts.

### Blocked
### Needs input
- **freelance_informatique (job) is BROKEN because its opportunity alerts stopped AT THE PORTAL after 2026-09-30** (Gmail, 2026-11-16: the only mails since are an account-confirmation request on 2026-10-09, "Confirmez votre adresse email pour valider votre compte freelance", and a newsletter on 2026-10-21). Developer to check the alert subscription and that confirmation on freelance-informatique.fr (ruling 2026-11-16 09:04). Default if unanswered: the source stays enabled and keeps alerting BROKEN; it recovers by itself on the next alert.
### Needs research
- PHPStan and Infection PHAR reachability from this box (GitHub release hosts; the egress has blocked codeload before) — probe before steps 7 and 15.
- Old watchers lost DNS for four polled hosts (inli, cityloger, logirep, cdc_habitat) from 2026-10-04 14:37 to 2026-10-08 (every run failed; `broken` alerts recorded in `source_alerts`), while IMAP through the same resolver worked. The containers replaced on 2026-10-08 00:40Z had started inside the outage, so the recreate is NOT shown to be the fix; the hosts resolve in the new ones. Default if unexamined: watch `source_runs` for those four; a recurrence re-fires `broken`. First check if pursued: host `/etc/resolv.conf` against the container's. **Car `alcopa` in the same window** (2026-11-16): 283 runs from 2026-10-04 14:53 to the stop, each refused with "robots.txt — this source must not be polled" — an unreadable robots file fails closed — [Inferred: same start time, same window]. All four rent hosts and alcopa polled normally on the 2026-11-16 restart (4 `SOURCE_RECOVERED`, alcopa 169 lots twice).
- `scout --domain=rent doctor` run with `docker compose exec` inside the live rent-scout hung 13+ min during its first pass (stopped by PID; read-only). Default: reproduce against a backup copy, not the live store.
### Fragile
- Every code move re-derives sabotage-ledger cases: run `tools/in-docker.sh bash tests/test-sabotage-applies.sh` after each migration step.
### Known issues
- **A sitemap source's health counts its INDEX, not the lots it read** (found 2026-11-16): Autohero read no new lot for five passes (every budget slot a skipped 302) while `source_runs` said `ok`, 4022 items. The per-lot warnings reach the console only. Hard rule 2's silent-zero shape, one layer down. Built in `076ede8` (`docs/plans/lot-budget-starvation.plan.md`), not yet deployed.
- **Autohero same-lot redirect: deployed 2026-11-16 11:02 +01:00 on `be34bde`** (rollback tag `scout:pre-autohero`, `backup-state` first, `verify-deploy` passes). Measured from `vehicle_listings.first_seen_at`: 0 new Autohero lots between the 08:32 restart and the redeploy, 46 in the first fixed pass (budget 50). The 302 skips fell from 50 to 4 a pass, with no `aucun bloc JSON-LD`. **The 4 left are a SECOND hop**: under experiment variant `.1` the query URL itself answers 301/302 again (variant `.0` answered 200), and the source follows one hop only, by design. Each costs a budget slot every pass until it leaves the sitemap. Open: whether to follow a second same-lot hop.
- EXPERTISE-REFERENCE.md §6 (Car portal quirks, autohero) names only the renamed-slug 301; add the A/B self-redirect (`?utm_expid`, 2026-11-16) at its next curated refresh (intake rule: no hand-append).
- Step 17 waits for the ~/.claude framework-health §D "expertise entry point" plan (peer session, 2026-10-07); restructuring now risks redoing it.
- RESOLVED 2026-10-08 (bc785be): the C-10 warning's real cause was PRIM's 1000-a-day quota (measured from its 429 headers), not 404s. Fix: out-of-area listings cost no request (shared `Criteria::matchesLocation()`), destination resolved once per planner, the first 429 ends the pass's lookups with its own warning line carrying the 429's figures, a `no_origin`-family 404 is an answer remembered for the pass. Open: whether in-area no-route communes still drain the quota (read `x-ratelimit-remaining-day` the day after a reset).
