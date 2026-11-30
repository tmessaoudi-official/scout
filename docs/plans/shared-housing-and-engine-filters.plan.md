# shared-housing-and-engine-filters Plan

Two hard filters, each a named config key with its own code module, its own reason line and its own tests:

1. **Rent**: colocation listings still reach the developer, mostly from SeLoger. This adds `exclude_shared_housing`.
2. **Car**: reject cars whose engine is stated at 1.0 L or less. This adds `exclude_engine_up_to_l`.

Developer request 2026-11-30: *"i still recieve rent with collocation ! … especially from seloger! and i need to filter the cars with engine 1.0 or less ! i need those to be clear and structured filters"*.

## Decisions Log
- [2026-11-30 18:18] AGREED: Large task, one plan for both filters; investigate the real SeLoger leaks and car cards, plan, approval, then test-first (developer, 2026-11-30).
- [2026-11-30 18:18] AGREED: Car: reject a car whose engine is STATED at 1.0 L or less; 1.2 L and up still notified; electric cars unaffected (developer, 2026-11-30).
- [2026-11-30 18:18] AGREED: Car: an unknown displacement is let through, flagged 'cylindrée inconnue'; the filter rejects only a stated size (hard rule 9) (developer, 2026-11-30).
- [2026-11-30 18:18] AGREED: Rent: colocation, chambre en colocation, coliving and room-in-flat listings are a hard reject, logged with the reason; a whole flat saying 'colocation acceptée/possible' is kept (developer, 2026-11-30).
- [2026-11-30 18:18] ASSUMED (review): 'Colocation idéale', 'pour (une) colocation', 'colocation pour deux' are rejected (unguarded), because the ruling kept only acceptée/possible; replay shows no outcome change in the store. Alternative: treat them as permissive like 'possible'.
- [2026-11-30 18:18] ASSUMED (review): Litres are rounded to one decimal before the comparison (999 cc rejected, a 1,086 cc '1.1' kept), and displacement is read only from a structured field, CapCar's labelled Motorisation line or the title, never from free prose (advisor 3C round 1). Alternative: raw cc threshold.
- [2026-11-30 18:19] AGREED: Plan approved as written: both filters, steps 1-9, redeploy and push (developer, 2026-11-30).
- [2026-11-30 18:51] AGREED: Car rollup drain: a queued car re-judged REJECT has that REJECT recorded and leaves the queue (never announced, warned once), for every rejection reason; replaces the 'left waiting for a human' rule, because 423 engine rejects at the head of the 50-oldest batch would block the rollup.
- [2026-11-30 18:51] ASSUMED (review): Car headline shows the stated engine size ('1,2 L') as well as 'cylindree inconnue', on push, rollup and price drop, whether or not the filter is on (a fact of the card); the plan had the flag as a reason line only.
- [2026-11-30 18:51] ASSUMED (review): Title reader takes any standalone d.d figure in the TITLE as the displacement unless a unit follows (l/100, kWh, kW, ch, cv, %, EUR, km), replacing the engine-token list: the token rule left 208 stated sizes unread (Autohero 'Kia Picanto 1.0 Active'); 148 rejects found only by the wider rule were all read and are real 0.9-1.0 L engines.
- [2026-11-30 19:22] ASSUMED (review): 6C round 1 fixes: (a) rollup --dry-run records nothing, the re-judged REJECT included (it said 'rien n'a été marqué' and recorded it); (b) a bare 2-3 digit number on a structured engine field is read only with a cc unit (cc, cmq, cm3), so a power such as 'V8 550' is not a 0.55 L engine; (c) electric cars are NOT exempted from the engine reject: of 390 electric cards in the store one carries a size, a Ford Puma 1.0 Flexifuel mHEV the source labels electric, a real 1.0 L petrol engine the ruling means to reject; (d) all 148 wider-rule rejects were read (the first pass printed 45), every one a genuine 0.9 or 1.0 L engine. Alternatives: exempt electric cars (would keep that Puma); keep bare 3-digit cc (rejects a 500-999 ch power line).
- [2026-11-30 20:21] AGREED: Rent low-score drain: a queued listing that today's criteria re-judge REJECT has that REJECT recorded and leaves the queue, never announced, warned once, as the car drain does since 2026-11-30 (clears the stuck Bagneux colocation).
- [2026-11-30 21:18] AGREED: Rent drains: the §1-veto warnings stop pointing at `reclassify la revoit`, which releases no vetoed row; each names a command that can reach its row (developer choice 2026-11-30, 'Fix warning text').
- [2026-11-30 21:38] ASSUMED (review): The drain warnings reuse Pipeline's C2-round-5 remedy through one SectionOneGate::remedy(): --reopen=<clé> for an own or excluded-twin reading, 'n'est pas effaçable ici' (no command, the holder's key not printed) for a group or same-dwelling veto, and no command for an undetermined twin (a doubt waits for both routes). Alternatives: print the holder's dedup_key for a same-dwelling veto (changes a pinned Pipeline assertion), offer --reopen for a doubt.

## Formal Plan

### What the store shows (2026-11-30, read-only replays inside the live watchers, HEAD `a618491`)

**Rent: why SeLoger leaks** [Verified: replay of every stored row through `Criteria::excludedBy()` and `CriteriaEngine::disqualify()`, 10,463 rows]

- **The patterns.** Colocation is three entries of `exclude_patterns`: `\bcolocation\b`, `\bcoloc\b` and `\bco[\s-]?living\b`.
- **Eight SeLoger cards were notified as MATCH or DIGEST, and pass every other hard filter.** They carry:
  - `colocations`, twice (the plural misses `\b…\b`);
  - `COLOCAT...` (SeLoger truncates titles at about 50 characters);
  - `Co Location` (two words);
  - the misspelling `Collocation`, four times.
- **The same patterns over-reject.** Nine In'li whole flats were rejected for "Pas de colocation", "Colocation non acceptée" or "Co location acceptée", and five of them pass every other filter. That contradicts the developer's ruling below: a whole flat that only *mentions* colocation is kept.
- **A SeLoger card's description is not its own text alone** (400 of 400 hold more than three portal links; median 1,923 chars). Only one card in the store was rejected by colocation text from another card, so this is measured and accepted, not fixed here.
- **Trial of the proposed rule** (a widened stem plus a guard on its immediate neighbours):
  - 8 rows newly rejected (the leaks above);
  - 5 rows newly kept (the In'li flats);
  - 0 other outcome changes (the other 285 matches are already rejected by the chambre or meublé patterns).

**Car: where the size is stated** [Verified: replay of 10,983 rows through the real `VehicleClassifier` and `VehicleScorer`, prototype reader]

| Source | Where | stated ≤ 1.0 | stated > 1.0 | electric | unknown |
|---|---|---|---|---|---|
| paruvendu | title | 126 | 179 | 60 | 647 |
| autohero | title (JSON-LD has `vehicleEngine.engineDisplacement`, not read yet) | 643 | 1,957 | 297 | 5,855 (3,387 are seeded rows with no title) |
| capcar | the card's labelled `Motorisation :` line | 39 | 140 | 4 | 29 |
| alcopa | title (`208 PURETECH 100`: rarely a litre) | 12 | 28 | 28 | 596 |
| leboncoin | title (`1,2 Ptec`) | 2 | 4 | 0 | 3 |
| agorastore | title | 0 | 23 | 0 | 174 |
| lacentrale | nothing | 0 | 0 | 0 | 137 |

- **What it would catch today:** paruvendu 126/1,012, autohero 643/5,365, capcar 39/212, alcopa 5/415, leboncoin 2/9. These are cars not rejected today that the filter would reject.
- **459 cars at 1.0 L or less have already been notified.**
- **Tokens in the ≤ 1.0 set** (822 rows): TSI 199, TCe 0.9 118, EcoBoost 113, TCe 1.0 96, T-GDi 77, VVT-i 53, SCe 47, CapCar label 36, VTi 28, DIG-T 15, MPi 12, TFSI 11, others ≤ 4. Every one is a real engine name, with no false reading.
- **Coverage is partial, and that is the cost of the developer's "let through, flagged" ruling.** La Centrale, Agorastore and most Alcopa and ParuVendu cards name a version without a litre (`Captur Tce 90`, `Puretech 100`). Those stay unknown and arrive flagged *cylindrée inconnue*. Inferring the litre from the version name was offered and not chosen.

### Design

**Rent: `exclude_shared_housing`** (bool, `config/rent/criteria.json`)

- **New pure module `src/php/Rent/Core/SharedHousing.php`.** It owns the vocabulary in code, like the excluded-tenure set.
  - Stems, on the folded title + description:
    - `\bco[ -]?l{1,2}ocat\w*`: colocation(s), colocataire, collocation, truncated `colocat...`, `co location`;
    - `\bco[ -]?loc\b`;
    - `\bco[ -]?living\b`.
  - **The separator is a space or a hyphen, never `\s`.** `\s` would cross the newline between a title and its description ("… & Co\nLocation appartement").
- **Guard, per occurrence.** A whole flat is kept only when EVERY occurrence is guarded. One unguarded occurrence rejects.
  - Guarded *before* the stem: `pas de`, `sans`, `non`, `aucun(e)`, `interdit…`, `refus…`, `possibilité de`, `accept…`.
  - Guarded *after* the stem: `(non |pas )acceptée(s)/possible(s)/autorisée(s)/bienvenue(s)/refusée(s)/interdite(s)/exclue(s)/admise(s)`.
  - The guard is computed in PHP on byte windows, so it needs no variable-length lookbehind (PCRE2 10.42 on CI).
- **`CriteriaEngine::disqualify()` runs it after location and before `exclude_patterns`.**
  - Reason: `colocation / logement partagé : « <matched text> »`.
  - It is silent and logged like every disqualifier (hard rule 8).
- **The three colocation and coliving entries leave `exclude_patterns` in the same change.** If they stayed, the In'li flats would remain rejected.
- **An absent key defaults to `true`** (the filter is on). `false` switches it off. A non-bool is a load error. The `chambre` title pattern is untouched.

**Car: `exclude_engine_up_to_l`** (number in litres, `config/car/criteria.json`, set to `1.0`)

- **New `VehicleFacts::engineLitres()`.** It reads only the following, in this order:
  1. **A structured displacement**, from two places:
     - Autohero's JSON-LD `vehicleEngine.engineDisplacement` (`1198 CMQ`), through a new sitemap map key `displacement`;
     - CapCar's `Motorisation :` line, through a new named group `engine` in its `facts_pattern`.
     - Values are cc or litres; anything outside 0.5–8.0 L is unknown.
  2. **The TITLE**, as a token `D[.,]D{1,2}` followed by an engine-family name (TCe, TSI, PureTech/Ptec, EcoBoost, T-GDi, VVT-i, SCe, VTi, DIG-T, MPi, TFSI, …) or a bare `L`. `l/100` is excluded.
  - **Never free prose.** A plug-in hybrid's "1,0 l/100 km" must not hard-reject a 2.0.
- **The value is carried as `VehicleListing::$engineLitres`, a new nullable field, in `VehicleSnapshot`.** An old snapshot decodes it as `null`, and the judge then reads the title again.
- **Boundary.** Round to one decimal, then reject when the result is ≤ the configured value:
  - 999 cc → 1.0 → rejected;
  - 1,086 cc (a badged 1.1) → 1.1 → kept;
  - "1.25" → 1.3 → kept.
- **`VehicleScorer::judge()`:**
  - **A stated small engine is a hard reject** after the price and location checks. Reason: `moteur 1.0 L ≤ 1.0 L`. `SameFilterWarning::keyOf()` folds the digits, so all small engines share one key.
  - **Unknown on a non-electric car is NOT a reject.** The verdict carries a `cylindrée inconnue` reason, with no score effect. Match, rollup and price-drop all show it.
  - **An electric car** has no displacement and is never flagged.
- **An absent key or `null` means the filter is off.** A value outside (0, 8] is a load error.

### Steps (test-first: each test is seen red for the stated reason before the code)

1. **`SharedHousing` and its tests.** One row per measured form: the 8 leaks, the 9 In'li phrasings, the cross-newline `Co\nLocation`, the "idéal/pour colocation" default below, and `chambre en colocation`.
2. **Wiring.** Loader, `Criteria`, `CriteriaEngine`, the config key with its `_` comment, removal of the three patterns, and the loader tests (non-bool refused, absent = on). Then re-run `tests/test-sabotage-applies.sh` and fix any case that targeted the moved patterns.
3. **Rent evidence.** Replay the shipped code over the store and require exactly the trial's result (8 newly rejected, 5 newly kept, 0 others). Add three sabotage cases: the stem narrowed back to `\bcolocation\b`, the guard removed, and the toggle ignored.
4. **`VehicleFacts::engineLitres()` and its table tests.** Cover every token above, `1,2 Ptec`, `1.25`, `1198 CMQ`, `998 cm3`, `l/100` refused, 0 or absent → null, and the 0.5–8.0 band.
5. **Car plumbing.**
   - The `VehicleListing` field and snapshot encode/decode, including an old-snapshot test.
   - The sitemap map key `displacement`, added to the loader's allowed keys, and Autohero's map entry.
   - CapCar's `engine` group, read by `VehicleEmailSource`.
6. **Criteria and scorer.** `VehicleCriteria`, its loader validation, the scorer's reject and unknown reasons, and the formatter surfaces. Add three sabotage cases: `≤` becomes `<`, unknown becomes a reject, and the structured value is ignored.
7. **Car evidence.**
   - Replay over the store: the ≤ 1.0 count must match the trial, and the reject reasons must read correctly.
   - `doctor --source=autohero` and `--source=capcar` on a throwaway DB, to measure the structured hit rate live (paced; robots respected).
8. **Docs.**
   - The `_` comments in both criteria files and the standing-rulings line in `.claude/rules/architecture.md`.
   - A `rent.md` entry and an `ENGINEERING-NOTES.md` entry.
   - The "idéal colocation" default in `docs/OPEN-QUESTIONS.md`.
9. **Gates and delivery.**
   - In the dev image: the core suite, PHPStan, drift-scan, `PortablePatternsTest`, and a filtered sabotage run of the six new cases.
   - Commit by pathspec, then rebuild and redeploy the watchers, then `tools/verify-deploy.sh`.
   - Push, then read CI.

### Rollback
Every change is code plus one config key per domain. Two ways back:
- **The config switch:** `exclude_shared_housing: false` or `exclude_engine_up_to_l: null` in the gitignored `criteria.local.json`. This needs no redeploy of code.
- **`git revert`** of the commits, then a watcher rebuild.

## Status
<!-- progress-block v1 -->
| # | Step | Size | State | Evidence | Files |
|---|------|------|-------|----------|-------|
| 1 | SharedHousing module + table tests | S | done | 34 table tests green | src/php/Rent/Core/SharedHousing.php, tests/php/Rent/Core/ |
| 2 | Rent wiring + config key, old patterns removed | M | done | SharedHousingFilterTest 7 green; suite 5979 OK | src/php/Rent/Config/, src/php/Rent/Core/CriteriaEngine.php, config/rent/criteria.json |
| 3 | Rent replay + 3 sabotage cases | S | done | replay 13 changes (8 rejected, 5 kept, 0 other); 4 sabotage cases | tests/sabotage-check.sh |
| 4 | VehicleFacts::engineLitres + table tests | S | done | title rule widened after the replay (208 unread); EngineLitresTest green | src/php/Car/VehicleFacts.php, tests/php/Car/ |
| 5 | Car plumbing: field, snapshot, autohero map, capcar group | M | done | CapCar 12/12 hand-read, Autohero 1198 CMQ -> 1.198 | src/php/Car/, config/car/sources.json |
| 6 | Car criteria + scorer + formatter, 3 sabotage cases | M | done | flag on the headline (ASSUMED); rollup drain records REJECT (AGREED); 4 sabotage cases | src/php/Car/, config/car/criteria.json, tests/sabotage-check.sh |
| 7 | Car replay + live doctor on a throwaway DB | S | done | 7347 snapshots: 984 newly rejected, 423 queued rows leave the queue; live doctor not run (old image) | - |
| 8 | Docs | S | done | Q42, ENGINEERING-NOTES section, rent.md + architecture.md lines | config comments, .claude/rules/, docs/ |
| 9 | Gates, commit, redeploy, push, CI | S | done | 6C fixes dfb5c52 (dry run records nothing, bare 3-digit cc needs a unit) and d0a73f8 (dry-run remainder), each redeployed and CI green; c51a142: suite 5979 OK, PHPStan, drift-scan 0/0/0, 9 cases detected; redeployed, verify-deploy OK; 23 cars newly REJECT after the redeploy, all on engine size, all previously MATCH (key diff 19:05 backup vs live, re-judged); CI 46481565184 success | - |
| 10 | Rent low-score drain records a re-judged REJECT (AGREED 20:21) | S | done | 8a9ab09: suite 5988 OK, PHPStan clean, drift-scan 0/0/0, 1129 expressions apply, 3 new cases detected each reddening its own test; redeployed, verify-deploy OK, CI 46496597581 success; live `digest --dry-run` recorded nothing (Bagneux still MATCH, queue 1650, marker untouched). Bagneux is 884 rows deep: it leaves when the 08:00 floor reaches it (~18 days at ~50/day); both drains' first REAL run is the next 08:00 floor, uncertified live until then. Verified on a store copy with the 884 rows ahead marked done: `digest --dry-run` prints « serait retirée de la file, jamais annoncée », announces 49, remainder 716 (= 1650 − 884 − 49 − 1). 3a92a61 (comment-only in src/) rebuilt so the image postdates every build input; verify-deploy OK | - |
| 11 | §1-veto warnings name a remedy that works (AGREED 21:18) | S | done | `SectionOneGate::remedy()` shared by Pipeline and the 5 drain warnings (were « reclassify la revoit »); route names as constants; 8 tests red first then green; suite 5989 OK, PHPStan clean, drift-scan 0/0/0, 1130 expressions apply; 2 ledger cases (promise / withhold) detected, each reddening only its own side (5 and 4 tests); e8f40f0 deployed, live PAP warning reads « n'est pas effaçable ici ». 6C round 1 follow-up: an UNDETERMINED twin names no command (ledger case reddens 1 test); `--reopen` on the drain's own row shape measured (twin cleared, nothing sent, next drain announces it); docs narrowed to the surfaces that name a remedy; suite 5990 OK | src/php/Rent/Cli/SectionOneGate.php, RentScout.php, Pipeline.php |
<!-- /progress-block -->
### Blocked
### Needs input
- Ratify or reject the ASSUMED (review) entries above, and Q42 (« idéal colocation » rejects by default).
- A PAP row (`pap:id:…r465501912`) is held by a same-dwelling PLS veto and sits in every low-score batch; since e8f40f0 its warning says the veto comes from ANOTHER listing and is not clearable here, without printing that listing's `dedup_key`. Printing it, or recording the row, is a §1 decision, not taken here.
### Needs research
### Fragile
- **A filter that rejects silently is invisible when it over-rejects.** Both replays must show their exact newly-rejected sets, and the rent replay must show its newly-kept set as well.
### Known issues
- **Car coverage is partial** (the table above): La Centrale and most Alcopa and Agorastore cards never state a size. They arrive flagged, by ruling.
- **A SeLoger card's description holds more than its own card.** One cross-card rejection was measured, and it is accepted.
