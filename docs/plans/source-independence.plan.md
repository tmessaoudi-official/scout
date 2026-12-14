# source-independence Plan

Developer request 2026-12-14: *"can we make everything independent of me setting alarms ! how can we make
everything really take from the source and not from the alerts in my emails !"* The answer given that day
(research only, no code): the 403 portals (SeLoger, Leboncoin, PAP, Logic-Immo, Figaro Immo, LinkedIn) have no
honest direct route (hard rule 5), so the reachable goal is **independence from the developer noticing**: no feed
dies silently, no feed is capped by a portal's sample where a clean direct route exists, and nothing needs hand
maintenance beyond a guided re-subscription.

## Decisions Log
- [2026-12-14 18:15] AGREED: Direction: liveness first (F2, dead-man's switch, alert subscription register), then clean direct sources (CapCar and Aramisauto via sitemap_jsonld, France Travail API); hard rule 4 unchanged, Bien'ici JSON not ruled in (developer choice 2026-12-14).
- [2026-12-14 18:15] ASSUMED (review): A restatement of hard rule 5, not a new ruling (corrected 2026-12-14, it was first written AGREED): SeLoger, Leboncoin and PAP (403, measured in SOURCES.md) and Figaro Immo (403, measured 2026-12-14) stay on email alerts. LinkedIn's 403 was never measured, and Logic-Immo is not a scout source.
- [2026-12-14 18:32] ASSUMED (review): F2 fixes the BASELINE only (an all-quiet window behind a kept outage falls back to the last productive count); the stated cost is kept: on a dead feed the first two empty runs after a kept outage still read ok, one retablie + one broken email per such outage PER DEAD FEED (corrected 2026-12-14 after counting: kept outages hit the dead feeds on ~5 days from 2026-10-04 to 2026-12-02, ~one every two weeks, several feeds at once) — because reshaping the streak would move the rule testARealOutageStillBreaksTheEmptyStreak pins (advisor 3C offered both). Alternative: count empties across a kept outage for the verdict.

## Formal Plan

### Evidence measured 2026-12-14 (read-only, live stores and one polite GET per site)

- Rent `leboncoin` last produced 2026-09-02, car `leboncoin` 2026-09-15, both `ok` with no `source_alerts` row;
  `lacentrale` last non-empty 2026-10-08, `hellowork` 2026-10-08 (`broken` 2026-12-14), `freelance_informatique`
  2026-10-07. [Verified: `source_runs` / `source_alerts`, opened `mode=ro`]
- All six polled sources failed every pass 2026-12-08 16:15 → 2026-12-11 07:42 while the IMAP sources kept
  reading; `broken` was recorded 2026-12-10 18:15 (rent) and 2026-12-10 22:29 / 2026-12-11 06:33 (alcopa /
  autohero), 30–50 h after onset. Rent: 195 failures each, every one `Could not resolve host` at the robots
  fetch, ~110 of 195 under 100 ms, the rest up to 5 s. Car: 247 of 248 autohero and alcopa failures under
  100 ms and NOT resolve errors (`refusé par robots.txt`, a search-URL error). [Verified: windowed query on
  both stores] **Cause Unverified**, two readings: the host's resolver failing for those domains, or scout
  holding a fail-closed robots verdict longer than one pass (the car messages fit this one). If one short
  DNS blip was held for 63 h, it is a scout defect.
- CapCar: `sitemap/products.xml` lists 1000 lot URLs (lastmod 2026-12-14; 1000 may be a cap); a lot page carries
  JSON-LD `Car` + `Offer` (price, mileage, first registration, engine); no postcode seen. robots allows.
- Aramisauto: `sitemap-product.xml` lists 3086 vehicles; a lot page carries JSON-LD `["Car","Product"]` + `Offer`.
  `Robots::parse` allows the lot and sitemap paths and refuses the `/alertes/` and `cmpid` controls.
- France Travail "Offres d'emploi v2": the search path answers 401 unauthenticated (OAuth client credentials,
  free registration on francetravail.io). [Inferred: the path was typed, not read from the docs]
- Free-Work robots is `Disallow: /` for `*`: its email digest stays. Spoticar answers 403. encheres-domaine's
  robots is served as HTML (fails closed).

### Steps

1. **F2, carried from `audit-2026-11-27` row 2**: a dead feed that went through an outage must stay `BROKEN`.
   The mechanism turned out to be the BASELINE, not a cadence verdict: a window of only quiet runs behind a kept
   outage averaged to 0.0 instead of null, so the last-productive fallback never ran. Red test, sabotage case,
   replay on `VACUUM INTO` copies of all three stores.
2. **Dead-man's switch (F13)**: the watcher itself going quiet reaches the developer. Its form is a product
   decision (Needs input).
3. **Alert subscription register**: each portal alert, its criteria, expected cadence and last message, so
   `doctor` and the heartbeat name the one alert to recreate.
4. **The 2026-12-08 outage**: measure whether it was the host's resolver or a fail-closed robots verdict scout
   held across passes, and why `broken` took 30–50 h. Moves ahead of step 3 if it proves to be scout's.
5. **CapCar direct** via the existing `sitemap_jsonld` kind (`/add-source`): measure the 1000 cap, postcode,
   fixture from a real payload, terms read for the `legal_risk` flag; decide whether the email route stays.
6. **Aramisauto**, a new car source by the same route.
7. **France Travail API** for the job domain, after the developer registers an application; a new adapter kind
   (OAuth token + JSON search), not config-only.

## Status
<!-- progress-block v1 -->
| # | Step | Size | State | Evidence | Files |
|---|------|------|-------|----------|-------|
| 1 | F2 email-feed liveness (audit-2026-11-27 row 2) | M | done | bb51dc5: red test (`ok — 0 annonces`) then green; suite 5992 OK, PHPStan clean, drift-scan 0/0/0, 1132 expressions apply; ledger case detected, reddening only testADeadFeedStaysBrokenAcrossAnOutage (filtered run 3/3, PARTIAL); replay on copies of the 3 stores: 4 flips, 18 unchanged; redeployed, verify-deploy OK, CI 49351412434 success; first deployed pass alerted broken on rent+car leboncoin, lacentrale, freelance_informatique; 5 neighbouring baseline/window/fallback cases re-run after the fix, 5/5 detected (PARTIAL; the full ledger is uncertified until the nightly); CI bb51dc5, 556a43f, a5d0aa1 success | src/php/Core/RunStore.php |
| 2 | Dead-man's switch (F13) | M | todo | - | - |
| 3 | Alert subscription register | M | todo | - | config/rent/sources.json, config/car/sources.json, config/job/sources.json |
| 4 | Measure the 2026-12-08 polled-source outage (resolver or held robots verdict) and the 30-50 h alert delay | S | todo | - | - |
| 5 | CapCar via sitemap_jsonld | M | todo | - | config/car/sources.json, src/php/Car/SitemapVehicleSource.php |
| 6 | Aramisauto via sitemap_jsonld | M | todo | - | config/car/sources.json |
| 7 | France Travail Offres d'emploi v2 | L | blocked | developer registration | src/php/Job/, config/job/sources.json |
<!-- /progress-block -->
### Blocked
- Step 7 waits on the developer's francetravail.io application (client id and secret go in `.env`).
### Needs input
- Since bb51dc5 five feeds report `broken` and re-alert until fixed (rent every 24 h, car and job every 12 h; about
  nine mails a day). The developer's: recreate the **rent and car Leboncoin** alerts (no message since 2026-08-26 /
  2026-09-08); check the **La Centrale** subscription (last message 2026-11-24, and its parser is audit F3); check
  **HelloWork** and **freelance-informatique** (audit F4).
- Step 2: how the dead-man's switch reaches the developer.
- Steps 5 and 6: reading CapCar's and Aramisauto's terms of use decides the `legal_risk` flag.
### Needs research
- Step 4's cause.
### Fragile
- A direct source breaks on markup or robots changes where an alert does not: every new direct source keeps
  pattern-miss counting and its health baseline (hard rule 2).
### Known issues
- Step 1's flap: about every two weeks a mailbox-wide outage of 3+ runs sends a *rétablie* then a *broken* for each
  dead feed. The fix that removes it counts empty runs across a kept outage for the verdict; deferred, not scheduled.
- The 403 portals stay email-only by hard rule 5; this plan does not change that.
