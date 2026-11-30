<?php

declare(strict_types=1);

namespace Scout\Car\Cli;

use Scout\Adapters\Http\CurlHttpClient;
use Scout\Adapters\Http\HttpClient;
use Scout\Adapters\Http\RobotsResolver;
use Scout\Adapters\Mail\FileMailbox;
use Scout\Adapters\Mail\ImapMailbox;
use Scout\Adapters\SourceError;
use Scout\Config\ConfigError;
use Scout\Core\Clock;
use Scout\Core\FixedClock;
use Scout\Car\VehicleSnapshot;
use Scout\Car\VehicleListing;
use Scout\Core\Heartbeat;
use Scout\Rent\Core\DigestSchedule;
use Scout\Core\Notify\Notification;
use Scout\Core\Notify\NotificationKind;
use Scout\Core\Notify\Notifier;
use Scout\Core\Notify\Priority;
use Scout\Core\Pacer;
use Scout\Core\Redact;
use Scout\Core\ReportsHealth;
use Scout\Core\RunStore;
use Scout\Core\SourceHealth;
use Scout\Core\SourceHealthService;
use Scout\Core\SourceStatus;
use Scout\Car\IndexedVehicleSource;
use Scout\Car\AlcopaVehicleSource;
use Scout\Car\SitemapVehicleSource;
use Scout\Car\VehicleClassifier;
use Scout\Car\VehicleCriteria;
use Scout\Car\VehicleCriteriaLoader;
use Scout\Car\VehicleEmailSource;
use Scout\Car\VehicleFormatter;
use Scout\Car\VehicleOutcome;
use Scout\Car\VehiclePipeline;
use Scout\Car\VehicleScorer;
use Scout\Car\VehicleSource;
use Scout\Car\VehicleSourceDefinition;
use Scout\Car\VehicleSourceLoader;
use Scout\Car\VehicleStore;
use Scout\Car\VehicleVerdict;
use Scout\Cli\WatchLoop;
use Scout\Cli\ChannelFactory;

/**
 * `scout --domain=car …` — the car watcher's verbs, on its own database, config and push topic.
 *
 * Deliberately smaller than the rent CLI: doctor, dump, run (--once / --seed / --watch, --source=),
 * test-notify, help. No digest (no mixed stock), no reclassify (no stored UNKNOWN). What it keeps
 * from the rent CLI it keeps EXACTLY: the Q36 refusal on an empty seen-set (reading the vehicle
 * table), the Q27 heartbeat with its own marker, the Q37 pacer, the injected Notifier and HttpClient
 * seams, and `--source=` force-running a disabled block.
 */
final readonly class CarScout
{
    private const string DEFAULT_DB = 'state/car-watch.sqlite3';
    private const string DEFAULT_FOLDER = 'car-watch/portails';
    /** @var resource */
    private mixed $out;
    /** @var resource */
    private mixed $err;
    private HttpClient $http;

    /** The `$nowIso` seam as a {@see Clock}: pinned in tests, the real clock otherwise (B-10, step 8c). */
    private Clock $clock;
    private RobotsResolver $robotsResolver;

    public function __construct(
        private string $rootDir,
        mixed $out = null,
        mixed $err = null,
        private ?string $nowIso = null,
        ?HttpClient $http = null,
        private ?Notifier $notifier = null,
    ) {
        $this->out = $out ?? STDOUT;
        $this->err = $err ?? STDERR;
        $this->http = $http ?? new CurlHttpClient();
        $this->robotsResolver = new RobotsResolver($this->http);
        $this->clock = FixedClock::orSystem($nowIso);
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $command = $argv[0] ?? 'help';
        $flags = array_slice($argv, 1);

        try {
            return match ($command) {
                'doctor' => $this->doctor($flags),
                'dump', 'replay' => $this->dump($flags),
                'run' => $this->runCommand($flags),
                'test-notify' => $this->testNotify(),
                'rollup' => $this->rollup($flags),
                'help', '--help', '-h' => $this->help(0),
                default => $this->fail('commande inconnue : ' . $command) + $this->help(2) - 2,
            };
        } catch (ConfigError $e) {
            return $this->refuse($command, 'configuration : ' . $e->getMessage());
        } catch (SourceError $e) {
            return $this->refuse($command, 'source ' . $e->sourceName . ' : ' . Redact::text($e->getMessage()));
        } catch (\RuntimeException $e) {
            return $this->refuse($command, Redact::text($e->getMessage()) ?? 'erreur');
        }
    }

    // ── verbs ───────────────────────────────────────────────────────────────────────────────────

    /** @param list<string> $flags */
    private function doctor(array $flags): int
    {
        // THE SAME FIX AS THE RENT SIDE, WHICH THIS DID NOT GET (round-5 panel, 2026-08-31). Round 4
        // gave `RentScout` a `pendingRefusal()` and a `doctor` line because the note's only reader
        // lived under `--watch` while cron `--once` is a supported deployment; `CarScout` was left
        // out, so `car-last-refusal.txt` was written by `failRun()` on every refused `--once` and
        // read by nothing at all. That is the same "a fix landing on one of two symmetric surfaces"
        // shape as the P0 round 4 was itself fixing.
        //
        // Before `criteria()`, for the rent side's reason: a malformed config is the commonest
        // startup refusal, and it is exactly the one a report placed after the bootstrap can never
        // reach. Read-only, so a diagnostic cannot swallow what a channel still owes.
        $pending = $this->pendingRefusal();

        if ($pending !== null) {
            $this->line('  refus    : ' . $pending);
            $this->line('             (refus au démarrage précédent — sera repris au prochain battement de cœur sous `--watch`)');
        }

        $criteria = $this->criteria();
        $store = $this->store();
        $now = $this->now();
        $this->line('car-watch · base ' . $this->dbPath() . ' · journal ' . $store->journalMode() . ' · schéma véhicules ' . VehicleStore::SCHEMA_VERSION);
        $counts = $store->counts();
        $this->line(sprintf('  seen-set : %d annonce(s), %d notifiée(s), %d correspondance(s)%s', $counts['count'], $counts['notified'], $counts['matches'], $store->isSeenSetEmpty() ? ' — VIDE : `run --once --seed` avant `--watch` (Q36)' : ''));
        // A5: the queue is a fact the developer will look for HERE first — a quiet phone under a
        // gate is not a quiet market.
        $queued = $store->pendingRollupCount();
        if ($criteria->notify->pushMinScore !== null) {
            $this->line(sprintf('  rollup   : seuil %d — %d correspondance(s) en attente du récapitulatif « vérifié, score bas »%s', $criteria->notify->pushMinScore, $queued, $criteria->notify->rollupHour === null ? ' (verbe `rollup` seulement, pas de plancher quotidien)' : sprintf(' (plancher quotidien à %dh sous --watch UNIQUEMENT, marqueur state/car-rollup.txt ; sous --once, planifier le verbe)', $criteria->notify->rollupHour)));
        } elseif ($queued > 0) {
            $this->line(sprintf('  rollup   : %d correspondance(s) jugée(s) et jamais notifiée(s) — aucun seuil configuré, `scout --domain=car rollup` les émet', $queued));
        }
        $notifier = $this->notifier($criteria);
        $this->line('  canaux   : ' . ($notifier->hasRemoteChannel() ? 'au moins un canal atteint un destinataire' : 'AUCUN canal n\'atteint de destinataire'));
        foreach ($notifier->inventory() as $channel) {
            $this->line(sprintf('             - %-8s %s [%s]', $channel['name'], $channel['describe'], $channel['counts'] ? 'compte comme délivré' : 'NE COMPTE PAS'));
        }
        $this->line(sprintf('  critères : ≤ %s € · zone %s · pic ≤ %d ans / ≤ %s km · carrosseries %s', number_format($criteria->maxPriceEur, 0, ',', ' '), $criteria->postcodePrefixes === [] ? 'nationale' : implode(',', $criteria->postcodePrefixes), $criteria->peakAgeYears, number_format($criteria->peakMileageKm, 0, ',', ' '), implode(' · ', $criteria->bodyFavour) ?: '(aucune)'));
        $this->line('');

        // THE SAME BAND ADVICE THE RENT DOCTOR HAS GIVEN SINCE 2026-08-29, AND THIS SIDE NEVER DID.
        // `IMAP_SINCE_DAYS` is SHARED between the domains — this class says so in its own env
        // listing — so a car source can set `feed_silent_days` past the window exactly as a rent one
        // can, and nothing said so. `config/car/sources.json` shipped `leboncoin: 7` against the
        // default 7-day window — an empty observable band — for as long as that value existed: a
        // genuinely silent feed drops the counter to zero and reports `broken` (vague) before the
        // threshold can ever report `feed_silent` (precise).
        //
        // Found 2026-09-01 by the RENT doctor warning about a value COPIED FROM THIS SIDE. A check
        // living on one of two symmetric surfaces is the shape this repo keeps paying for.
        $window = ImapMailbox::sinceDaysFrom(getenv('IMAP_SINCE_DAYS'));
        $windowNote = ImapMailbox::feedSilentWindowNote($window, $this->feedSilentDays(), 'CAR_FEED_SILENT_DAYS');

        if ($windowNote !== null) {
            $this->warn($windowNote);
        }

        foreach (VehicleSourceLoader::load($this->rootDir . '/config/car/sources.json') as $definition) {
            if ($definition->feedSilentDays === null) {
                continue;
            }
            $note = ImapMailbox::feedSilentWindowNote($window, $definition->feedSilentDays, 'feed_silent_days de ' . $definition->name);
            if ($note !== null) {
                $this->warn($note);
            }
        }

        $sources = $this->sources($store, $this->onlySources($flags));
        if ($sources === []) {
            $this->line('  aucune source activée.');

            return 0;
        }
        $this->line(sprintf('  %-12s %-13s %6s %8s  %s', 'SOURCE', 'ÉTAT', 'ITEMS', 'DURÉE', 'DÉTAIL'));
        $problems = 0;
        foreach ($sources as $source) {
            $started = microtime(true);
            try {
                $items = count($source->fetch());
                if ($source instanceof IndexedVehicleSource) {
                    $items = $source->lastIndexSize() ?? $items; // the feed's size, as the pipeline records it
                }
                $ms = (int) ((microtime(true) - $started) * 1000);
                $store->runs()->recordRun($source->name(), $items, true, null, $now, $ms, $source instanceof \Scout\Adapters\FeedFreshness ? $source->newestFeedItemAt() : null);
            } catch (\Throwable $e) {
                $ms = (int) ((microtime(true) - $started) * 1000);
                $store->runs()->recordRun($source->name(), 0, false, $e->getMessage(), $now, $ms);
                $this->line(sprintf('  %-12s %-13s %6s %6d ms  %s', $source->name(), 'ERREUR', '-', $ms, Redact::text($e->getMessage())));
                ++$problems;
                continue;
            }
            $health = $this->healthOf($source, $store->runs(), $now);
            if ($health->status !== SourceStatus::OK) {
                ++$problems;
            }
            $this->line(sprintf('  %-12s %-13s %6d %6d ms  %s', $source->name(), $health->status->value, $items, $ms, $health->detail));

            // THE PER-PATTERN MISS COUNTS (F27). Printed only when something actually missed, so a
            // healthy source stays one line — a table printing four zero rows per source is a table
            // nobody reads, and this exists to be noticed. A PARTIAL miss rate never reaches
            // the health verdict, which speaks only at 100 %, but it is the early warning that a portal is
            // drifting and `doctor` is where an operator looks.
            //
            // Ungated since step 8e-2: every source reports its own pattern-miss log through the port
            // (`ReportsHealth`), so no adapter has to be remembered here. The rent twin once gated on
            // `instanceof EmailAlertSource`, which is why this report first existed on one adapter.
            foreach ($source->patternMisses()->counts() as $key => $c) {
                if ($c['misses'] === 0) {
                    continue;
                }

                $this->line(sprintf(
                    '                     %-18s %d/%d carte(s) sans résultat%s',
                    $key,
                    $c['misses'],
                    $c['calls'],
                    $c['misses'] === $c['calls'] ? '  ← AUCUNE : gabarit changé ?' : '',
                ));
            }
        }

        return $problems === 0 ? 0 : 1;
    }

    /** @param list<string> $flags */
    private function dump(array $flags): int
    {
        $name = self::firstBare($flags);
        if ($name === null) {
            return $this->fail('usage : scout --domain=car dump <source>');
        }
        $definitions = $this->definitions();
        if (!isset($definitions[$name])) {
            return $this->fail('source inconnue : ' . $name . ' (connues : ' . implode(', ', array_keys($definitions)) . ')');
        }
        $store = $this->store();
        $source = $this->buildSource($definitions[$name], $store);
        $listings = $source->fetch();
        if ($listings === []) {
            $this->line('la source a répondu sans erreur mais n\'a produit aucune annonce.');

            return 1;
        }
        $car = $listings[0];
        $this->line('— annonce brute (' . count($listings) . ' au total) —');
        $this->line((string) json_encode($car->fields, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->line('');
        $this->line('— après lecture —');
        foreach (['externalId', 'title', 'url', 'make', 'model', 'priceEur', 'year', 'month', 'mileageKm', 'fuel', 'gearbox', 'body', 'sellerType', 'postcode', 'observedAt', 'engineLitres'] as $field) {
            $v = $car->$field;
            $this->line(sprintf('  %-12s %s', $field, $v === null ? '(null)' : (is_bool($v) ? var_export($v, true) : (string) $v)));
        }
        $now = new \DateTimeImmutable($this->now());
        $verdict = (new VehicleScorer())->judge($car, (new VehicleClassifier())->classify($car), $this->criteria(), (int) $now->format('Y'), (int) $now->format('n'));
        $this->line('');
        $this->line('  verdict      ' . $verdict->outcome->value . ($verdict->score === null ? '' : ' ' . $verdict->score . '/100'));
        foreach ($verdict->reasons as $reason) {
            $this->line('               · ' . $reason);
        }

        return 0;
    }

    /** @param list<string> $flags */
    private function runCommand(array $flags): int
    {
        $verbose = in_array('-v', $flags, true) || in_array('--verbose', $flags, true);
        $seed = in_array('--seed', $flags, true);
        $watch = in_array('--watch', $flags, true);
        if ($watch && $seed) {
            return $this->failRun('`--seed` amorce le seen-set en une passe ; combiné à `--watch` il n\'émettrait jamais rien. Lancez `run --once --seed`, puis `--watch`.');
        }
        $criteria = $this->criteria();
        $store = $this->store();

        // Q36, the car analog: an empty VEHICLE seen-set is a fresh file or a missing mount, and
        // the alternative is pushing the whole Autohero catalogue at once.
        if (!$seed && $store->isSeenSetEmpty()) {
            return $this->failRun('seen-set véhicules VIDE : `scout --domain=car run --once --seed` d\'abord — sinon tout le catalogue serait notifié d\'un coup (Q36)');
        }

        $notifier = $this->notifier($criteria);
        $sources = $this->sources($store, $this->onlySources($flags));
        if ($sources === []) {
            return $this->failRun('aucune source activée');
        }
        $pipeline = new VehiclePipeline($criteria, $store, $notifier, zone: DigestSchedule::zoneFromEnv(($tz = getenv('TZ')) === false ? null : $tz));

        if (!$watch) {
            $result = $pipeline->runOnce($sources, $this->now(), $seed);
            $this->report($result, $seed, $verbose);
            $code = $result->sourcesFailed > 0 && $result->sourcesRun === 0 ? 1 : 0;

            // A PENDING REFUSAL FORCES ONE BEAT, exactly as on the rent side and for the same
            // reason: `--once` has no beat, so on a cron deployment the note was written by every
            // refused run and read by nothing, and since it is now cleared only on delivery it would
            // sit there for ever. Fires only when a note is pending, and delivering it clears it, so
            // it cannot repeat. `--seed` notifies nothing by construction and is excluded.
            if ($code === 0 && !$seed && $this->pendingRefusal() !== null) {
                $health = array_map(fn (VehicleSource $s) => $this->healthOf($s, $store->runs(), $this->now()), $sources);
                // The pass's REAL count, not a literal 0 — the rent twin's own ledger case pins that
                // mistake on the watch path and the `--once` path re-introduced it (round-6 panel).
                $n = (new VehicleFormatter())->heartbeat(1, $result->notified, $health, $this->now(), $this->pendingRefusal());
                $failures = $notifier->send($n);

                // Reported, exactly as `RentScout::beat()` does. Without this a forced beat that
                // fails to deliver is completely silent on the car side, while the rent side prints
                // a redacted warning — and `Notifier::send()` catches `\Throwable`, so the `catch`
                // around the watch beat never sees it either (round-6 panel, completeness 7).
                foreach ($failures as $failure) {
                    $this->warn(Redact::text($failure->getMessage()));
                }

                if ($notifier->delivered($failures)) {
                    $this->clearLastRefusal();
                }
            }

            return $code;
        }

        return $this->watch($pipeline, $sources, $store, $notifier, $verbose);
    }

    /** @param list<VehicleSource> $sources */
    private function watch(VehiclePipeline $pipeline, array $sources, VehicleStore $store, Notifier $notifier, bool $verbose): int
    {
        // THE CAR DOMAIN PACES AT PASS LEVEL AND HAS NO `PacedSource` DECORATOR, which the rent
        // domain does (C2 round 3, 2026-09-04 — recorded as a stated residual rather than fixed).
        //
        // The `Pacer` below gives both domains the same Q37 cadence: the interval, the jitter and
        // the shuffle. What the rent side additionally has is `Rent\Adapters\PacedSource`, applying
        // the 5 s between distinct hosts and 60 s per host. Its absence here has NO live consequence,
        // and the reason is specific rather than reassuring: the only car source that makes an
        // outbound web request is `SitemapVehicleSource`, and it rate-limits itself between detail
        // fetches (`rate_limit_ms`, `usleep`); every car email source answers `host(): null`, which
        // is the contract's own way of saying it issues no web request and is never delayed.
        //
        // **The condition under which this becomes a real gap is worth naming**: a SECOND car source
        // that returns a host and does not carry its own limiter. At that point the two would share
        // no inter-host spacing, which is hard rule 5's territory — and the fix is to lift
        // `PacedSource` into `Scout\Adapters` over a shared source contract, not to write a car twin
        // of it, because two decorators is how one of them drifts.
        $loop = null;
        $pacer = new Pacer(
            clock: static fn (): float => hrtime(true) / 1_000_000_000.0,
            sleeper: WatchLoop::interruptibleSleeper(static function () use (&$loop): bool {
                return $loop !== null && $loop->isStopping();
            }),
            rand: static fn (int $min, int $max): int => random_int($min, $max),
        );
        try {
            $heartbeat = Heartbeat::fromEnv(($raw = getenv('CAR_HEARTBEAT_HOURS')) === false ? null : $raw, 'CAR_HEARTBEAT_HOURS');
        } catch (\InvalidArgumentException $e) {
            // A LOUD REFUSAL, not a stack trace (Q27, the car twin — found by the round-2 panel's
            // key-naming test, which crashed here): `0` would disable the one signal that tells a
            // dead watcher from a quiet market, and an operator reads exit 2 + one line, not a trace.
            return $this->failRun($e->getMessage());
        }
        $maxPasses = $this->maxPasses();
        $passes = 0;
        $notified = 0;
        $formatter = new VehicleFormatter();

        $this->line(sprintf('car-watch · surveillance active · %d source(s) · toutes les %d min ± %d (Q37)%s', count($sources), (int) (Pacer::PASS_INTERVAL_SECONDS / 60), (int) (Pacer::JITTER_SECONDS / 60), $maxPasses === null ? '' : ' · SCOUT_MAX_PASSES=' . $maxPasses));

        // CONSUMED WHERE IT IS REPORTED, AND ONLY ONCE IT IS DELIVERED. Round 4 stopped the note
        // being read and cleared at startup into a variable, where a process dying before the first
        // due beat lost it. Round 5 then found that reading-and-clearing inside the beat still
        // consumed it on COMPOSITION: the heartbeat marker is deliberately not written when delivery
        // fails so the beat retries, and the retry then carried nothing. It is read here and cleared
        // in the delivered branch, on the same all-or-nothing footing as the marker.
        $failedPasses = 0;
        $beat = function () use (&$passes, &$notified, &$failedPasses, $sources, $store, $notifier, $formatter): void {
            $health = array_map(fn (VehicleSource $s) => $this->healthOf($s, $store->runs(), $this->now()), $sources);
            $n = $formatter->heartbeat($passes, $notified, $health, $this->now(), $this->pendingRefusal(), $failedPasses);
            if ($notifier->delivered($notifier->send($n))) {
                @file_put_contents($this->stateFile('car-heartbeat.txt'), $this->now());
                // Consumed on DELIVERY, not on composition — the marker above is deliberately not
                // written when delivery fails so the beat retries, and a note already unlinked would
                // make that retry carry nothing. The commonest startup refusal is a channel
                // misconfiguration, so this is the correlated case, not a corner one.
                $this->clearLastRefusal();
            }
        };
        if ($heartbeat->isDue($this->lastHeartbeat(), $this->now())) {
            $beat();
        }

        // A5 — THE ROLLUP FLOOR, the rent side's Q34 shape on the car domain: before the first
        // pass (a backlog left when the container last stopped is exactly what a restart should
        // drain), silent on a day with nothing queued, marker written only after the channel
        // confirms. An unusable `rollup_hour` or `TZ` is refused by the loader / `zoneFromEnv()`.
        $notify = $this->criteria()->notify;
        $rollupSchedule = $notify->rollupHour === null ? null : new DigestSchedule($notify->rollupHour);
        $rollupZone = DigestSchedule::zoneFromEnv(($tz = getenv('TZ')) === false ? null : $tz);
        if ($rollupSchedule !== null && $rollupSchedule->isDue($this->lastRollup(), $this->now(), $rollupZone)) {
            $this->floorRollup($notifier, $store, $this->now());
        }

        $loop = new WatchLoop(
            pass: function () use ($pipeline, $sources, &$passes, &$notified, &$failedPasses, $verbose, $heartbeat, $beat, $rollupSchedule, $rollupZone, $notifier, $store): void {
                // `finally`, and it is the whole point rather than a style choice — the rent side's
                // own comment, which this loop claimed to mirror and did not (round-4 panel,
                // 2026-08-31). The beat sat after the work INSIDE the closure, and `WatchLoop` wraps
                // that closure in its own `try`, so any throw from `runOnce()` or `report()` — a
                // PDOException on a full or locked volume, anything past `VehiclePipeline`'s own
                // per-source catch — skipped the beat. A car watcher losing every pass then emitted
                // nothing to any channel, which is exactly the state the beat exists to distinguish
                // from a quiet market.
                $threw = true;

                try {
                    $result = $pipeline->runOnce($sources, $this->now());
                    ++$passes;
                    $notified += $result->notified;
                    $this->report($result, false, $verbose, true);
                    $threw = false;
                } finally {
                    if ($threw) {
                        ++$failedPasses;
                    }

                    // The beat's own failure must not mask the pass's: a liveness signal that can
                    // replace the diagnosis is worse than one that is late.
                    try {
                        if ($heartbeat->isDue($this->lastHeartbeat(), $this->now())) {
                            $beat();
                        }
                    } catch (\Throwable $beatFailure) {
                        $this->warn('battement de cœur non émis : ' . Redact::text($beatFailure->getMessage()));
                    }

                    try {
                        if ($rollupSchedule !== null && $rollupSchedule->isDue($this->lastRollup(), $this->now(), $rollupZone)) {
                            $this->floorRollup($notifier, $store, $this->now());
                        }
                    } catch (\Throwable $rollupFailure) {
                        $this->warn('récapitulatif quotidien non émis : ' . Redact::text($rollupFailure->getMessage()));
                    }
                }
            },
            pacer: $pacer,
            onError: function (\Throwable $e): void {
                $this->warn('passe échouée : ' . Redact::text($e->getMessage()));
            },
        );

        return $loop->run($maxPasses);
    }

    private function testNotify(): int
    {
        $notifier = $this->notifier($this->criteria());
        $failures = $notifier->send(new Notification(
            kind: NotificationKind::HEARTBEAT,
            priority: Priority::LOW,
            title: 'car-watch : test de notification',
            reasons: ['si ce message vous parvient, le canal du car-watch est utilisable'],
        ));
        if (!$notifier->hasRemoteChannel()) {
            return $this->fail('aucun canal n\'atteint un destinataire : la console seule ne prouve rien');
        }

        return $notifier->delivered($failures) ? 0 : $this->fail('envoi échoué : ' . implode(' ; ', array_map(static fn ($f) => (string) $f, $failures)));
    }

    private function help(int $code): int
    {
        $this->line('scout --domain=car — veille sur les voitures d\'occasion');
        $this->line('');
        $this->line('  scout --domain=car doctor                 état de chaque source, seen-set, canaux');
        $this->line('  scout --domain=car dump <source>          première annonce brute + lecture + verdict');
        $this->line('  scout --domain=car run --once [-v]        une passe');
        $this->line('  scout --domain=car run --once --seed      amorce le seen-set sans notifier (obligatoire avant --watch)');
        $this->line('  scout --domain=car run --watch [-v]       boucle Q37, battement Q27 (state/car-heartbeat.txt)');
        $this->line('  … --source=<nom>                          limite à une source (répétable ; force une source désactivée)');
        $this->line('  scout --domain=car test-notify            vérifie le canal du car-watch');
        $this->line('  scout --domain=car rollup [--dry-run]     émet le récapitulatif « vérifié, score bas » en attente (A5)');
        $this->line('');
        $this->line('  config : config/car/criteria.json (+ criteria.local.json), config/car/sources.json');
        $this->line('  env    : CAR_SCOUT_DB, CAR_IMAP_MAILBOX, CAR_NTFY_TOPIC, CAR_HEARTBEAT_HOURS, CAR_FEED_SILENT_DAYS');
        $this->line('           (les identifiants IMAP/SMTP, NTFY_SERVER, IMAP_SINCE_DAYS et IMAP_MAX_MESSAGES sont partagés)');

        return $code;
    }

    // ── wiring ──────────────────────────────────────────────────────────────────────────────────

    private function criteria(): VehicleCriteria
    {
        return VehicleCriteriaLoader::load($this->rootDir . '/config/car/criteria.json', $this->rootDir . '/config/car/criteria.local.json');
    }

    /** @return array<string, VehicleSourceDefinition> */
    private function definitions(): array
    {
        return VehicleSourceLoader::load($this->rootDir . '/config/car/sources.json');
    }

    private function store(): VehicleStore
    {
        return VehicleStore::open($this->dbPath(), $this->feedSilentDays());
    }

    /** `CAR_FEED_SILENT_DAYS` — the car domain's global feed-silence threshold; a source block's own `feed_silent_days` outranks it. */
    private function feedSilentDays(): int
    {
        $raw = getenv('CAR_FEED_SILENT_DAYS');
        if ($raw === false || trim($raw) === '') {
            return 3;
        }
        if (!ctype_digit(trim($raw)) || (int) $raw < 1) {
            throw ConfigError::at('CAR_FEED_SILENT_DAYS', 'doit être un entier de jours ≥ 1 — 0 désactiverait la détection de flux muet, reçu ' . var_export($raw, true));
        }

        return (int) $raw;
    }

    private function dbPath(): string
    {
        $raw = (string) (getenv('CAR_SCOUT_DB') ?: '');
        if ($raw === '') {
            return $this->rootDir . '/' . self::DEFAULT_DB;
        }

        return str_starts_with($raw, '/') || $raw === ':memory:' ? $raw : $this->rootDir . '/' . $raw;
    }

    private function notifier(VehicleCriteria $criteria): Notifier
    {
        if ($this->notifier !== null) {
            return $this->notifier;
        }
        $channels = [];
        foreach ($criteria->notify->channels as $name) {
            $channels[] = ChannelFactory::build($name, $this->out, $this->rootDir, '[car-watch]', 'car-watch@localhost', (string) (getenv('CAR_NTFY_TOPIC') ?: ''), 'CAR_NTFY_TOPIC', '🚗 CAR ·', 'car');
        }

        return new Notifier($channels);
    }

    /**
     * @param ?list<string> $only
     *
     * @return list<VehicleSource>
     */
    private function sources(VehicleStore $store, ?array $only): array
    {
        $out = [];
        foreach ($this->definitions() as $name => $definition) {
            $forced = $only !== null && in_array($name, $only, true);
            if ($only !== null && !$forced) {
                continue;
            }
            if (!$definition->enabled && !$forced) {
                continue;
            }
            if (!$definition->enabled) {
                $this->warn('source ' . $name . ' est `enabled: false` — forcée par --source=');
            }
            $source = $this->buildSource($definition, $store);
            if ($source !== null) {
                $out[] = $source;
            }
        }
        if ($only !== null) {
            foreach ($only as $name) {
                if (!isset($this->definitions()[$name])) {
                    $this->warn('source inconnue ignorée : ' . $name);
                }
            }
        }

        return $out;
    }

    private function buildSource(VehicleSourceDefinition $definition, VehicleStore $store): ?VehicleSource
    {
        $warn = fn (string $m) => $this->warn($m);

        return match ($definition->type) {
            'email_alert' => new VehicleEmailSource($definition, $this->mailbox($definition), $warn, (int) (getenv('IMAP_MAX_MESSAGES') ?: 50)),
            'sitemap_jsonld' => new SitemapVehicleSource($definition, $store, $this->http, $this->robotsResolver->forUrl((string) $definition->url), $warn),
            'alcopa' => new AlcopaVehicleSource($definition, $store, $this->http, $this->robotsResolver->forUrl((string) $definition->url), $warn, null, $this->clock),
            default => null,
        };
    }

    private function mailbox(VehicleSourceDefinition $definition): \Scout\Adapters\Mail\Mailbox
    {
        $dir = (string) (getenv('MAILBOX_DIR') ?: '');
        if ($dir !== '') {
            return new FileMailbox(str_starts_with($dir, '/') ? $dir : $this->rootDir . '/' . $dir);
        }
        $host = (string) (getenv('IMAP_HOST') ?: '');
        if ($host === '') {
            throw ConfigError::at('.env', 'ni MAILBOX_DIR ni IMAP_HOST ne sont définis — la source ' . $definition->name . ' ne peut lire aucun courrier');
        }
        $since = ImapMailbox::sinceDaysFrom(getenv('IMAP_SINCE_DAYS'));

        return new ImapMailbox(
            host: $host,
            user: (string) (getenv('IMAP_USER') ?: ''),
            password: (string) (getenv('IMAP_PASSWORD') ?: ''),
            folder: (string) (getenv('CAR_IMAP_MAILBOX') ?: self::DEFAULT_FOLDER),
            port: (int) (getenv('IMAP_PORT') ?: 993),
            fromFilter: $definition->param('from'),
            sinceDays: $since,
            clock: $this->clock,
            warn: fn (string $m) => $this->warn($m),
        );
    }

    /** @param list<string> $flags */
    private function onlySources(array $flags): ?array
    {
        $only = [];
        foreach ($flags as $flag) {
            if (str_starts_with($flag, '--source=')) {
                $only[] = substr($flag, 9);
            }
        }

        return $only === [] ? null : $only;
    }

    /**
     * @param bool $watching is this pass inside the watch loop? It changes ONE sentence — the one
     *                       naming what will empty the low-score queue. The daily floor runs under
     *                       `--watch` only, so telling a cron-driven `--once` deployment to wait
     *                       for a daily rollup names a drain that will never run there.
     */
    private function report(\Scout\Car\VehicleRunResult $r, bool $seed, bool $verbose, bool $watching = false): void
    {
        $this->line(sprintf('%d source(s), %d annonce(s) analysées · %d correspondance(s), %d écartée(s), %d baisse(s) de prix, %d notifiée(s)%s', $r->sourcesRun, $r->itemsParsed, $r->matches, $r->rejectedCount, $r->priceDrops, $r->notified, $r->undelivered > 0 ? ', ' . $r->undelivered . ' NON délivrée(s)' : ''));
        if ($seed) {
            $this->line('mode --seed : seen-set amorcé, aucune notification envoyée.');
        }
        foreach ($r->errors as $error) {
            $this->warn($error);
        }
        // Row 41 — what the pass noticed, beside the failures and never counted as one.
        foreach ($r->warnings as $warning) {
            $this->warn($warning);
        }
        if ($r->queuedLowScore > 0) {
            // A5: said on every pass that holds something back, so a quiet phone is never read as
            // a quiet market — the cars exist, they are waiting for the daily rollup.
            $this->line(sprintf(
                '%d correspondance(s) sous le seuil de notification individuelle — %s',
                $r->queuedLowScore,
                $watching
                    ? 'en attente du récapitulatif (« vérifié, score bas »)'
                    : 'en attente de `scout --domain=car rollup` (« vérifié, score bas ») — le plancher quotidien ne tourne que sous --watch',
            ));
        }
        if ($verbose) {
            foreach ($r->rejected as $line) {
                $this->line('  ' . $line);
            }
        }
    }

    private function maxPasses(): ?int
    {
        $raw = getenv('SCOUT_MAX_PASSES');
        if ($raw === false || trim($raw) === '') {
            return null;
        }
        if (!ctype_digit(trim($raw)) || (int) $raw < 1) {
            throw ConfigError::at('SCOUT_MAX_PASSES', 'doit être un entier ≥ 1, reçu ' . var_export($raw, true));
        }

        return (int) $raw;
    }

    /**
     * `scout --domain=car rollup [--dry-run]` — the on-demand half of A5's daily rollup: every MATCH
     * held back by `push_min_score` and never delivered, one line each, marked only after the
     * channel confirms. Reads the STORE (score and snapshot were written by the pass), re-judges
     * nothing, and says so out loud when the queue is empty.
     */
    private function rollup(array $flags): int
    {
        $dryRun = in_array('--dry-run', $flags, true);
        foreach ($flags as $flag) {
            if ($flag !== '--dry-run') {
                return $this->fail('option inconnue : ' . $flag . ' (connue : --dry-run)');
            }
        }
        $store = $this->store();
        [$entries, $waiting, $unreadable, $retries] = $this->collectRollup($store, record: !$dryRun);
        foreach ($unreadable as $warning) {
            $this->warn($warning);
        }
        if ($entries === [] && $retries === []) {
            $this->line('Aucune correspondance en attente du récapitulatif « vérifié, score bas ».');

            return 0;
        }
        foreach ($retries as $retry) {
            $this->line('[RETRY] ' . (new VehicleFormatter())->match($retry['car'], $retry['verdict'])->title);
        }
        $notification = (new VehicleFormatter())->rollup($entries);
        if ($entries !== []) {
            $this->line($notification->title);
            foreach ($notification->reasons as $line) {
                $this->line($line);
            }
        }
        if ($dryRun) {
            // Nothing was attempted, so nothing drained — but the batch AND the retries were both
            // listed above, so both are accounted for and the remainder means "beyond what you were
            // just shown". Passing `0` here reported every `[RETRY]` line it had just printed as
            // still waiting (C2 round 3, P1 on all three lenses).
            $this->reportRollupRemainder($waiting, $entries, count($retries), true);
            $this->line('--dry-run : rien n\'a été envoyé, rien n\'a été marqué comme émis.');

            return 0;
        }
        $notifier = $this->notifier($this->criteria());
        $fatal = $notifier->fatalProblem();
        if ($fatal !== null) {
            return $this->fail($fatal);
        }
        $drained = $this->pushRetries($notifier, $store, $retries, $this->now());
        if ($entries === []) {
            // Nothing to send, so nothing can land: the retries are the whole story.
            $this->reportRollupRemainder($waiting, $entries, $drained, false);

            return 0;
        }
        $failures = $notifier->send($notification);
        foreach ($failures as $failure) {
            $this->warn(Redact::text($failure->getMessage()));
        }
        if (!$notifier->delivered($failures)) {
            $this->reportRollupRemainder($waiting, $entries, $drained, false);
            $this->warn('récapitulatif non délivré — rien n\'a été marqué comme émis, il sera réessayé.');

            return 1;
        }
        $this->reportRollupRemainder($waiting, $entries, $drained, true);
        foreach ($entries as $entry) {
            $store->markNotified($entry['key'], $this->now());
        }
        $this->line(count($entries) . ' véhicule(s) émis.');

        return 0;
    }

    /**
     * The queue, decoded — no longer "never throws", never prints (the floor calls this inside the loop's
     * `finally`). A row whose snapshot will not decode is announced from its columns and counted.
     *
     * @return array{0: list<array{car: VehicleListing, score: ?int, key: string}>, 1: int, 2: list<string>, 3: list<array{car: VehicleListing, verdict: VehicleVerdict, key: string}>}
     *
     * **IT CAN THROW SINCE ROUND 6, and the docblock said otherwise for a round** (C2 round 7,
     * completeness P3): it calls `$this->criteria()` — an unmemoized `VehicleCriteriaLoader::load`
     * — and `VehicleScorer::judge()`. The floor's call site wraps it in `catch (\Throwable)`, so an
     * unreadable config skips the whole rollup for the day; the RENT drain chose the other
     * treatment for the same condition, catching `ConfigError` inside `collapseTwins()` so §1's
     * landing zone still empties. The two drains differ deliberately — the car domain has no §1
     * landing zone to keep open — and now both say so.
     */
    private function collectRollup(VehicleStore $store, bool $record): array
    {
        $entries = [];
        $retries = [];
        $warnings = [];
        $leaving = 0; // re-judged rejects a real run records: not "still waiting" on a dry run either
        $criteria = $this->criteria();
        $pushMin = $criteria->notify->pushMinScore;
        $scorer = new VehicleScorer();
        $classifier = new VehicleClassifier();
        [$year, $month] = [(int) date('Y', strtotime($this->now())), (int) date('n', strtotime($this->now()))];
        foreach ($store->pendingRollup() as $row) {
            $car = null;
            if (is_string($row['snapshot_json']) && $row['snapshot_json'] !== '') {
                try {
                    $car = VehicleSnapshot::decode($row['snapshot_json']);
                } catch (\Throwable $e) {
                    $warnings[] = sprintf('instantané illisible pour %s — annoncé depuis les colonnes : %s', $row['dedup_key'], Redact::text($e->getMessage()));
                }
            }
            $stored = $row['score'] === null ? null : (int) $row['score'];
            // A RETRY, NOT A ROLLUP (C2 round 6, resilience P2): the queue cannot tell a car held
            // back by the gate from one whose push failed, and with no gate every queued car is
            // the latter. Re-judged from the snapshot (the stored score when there is none) so
            // the split is the gate's own comparison; at or over the line it is pushed as the
            // match it is, never filed under « score bas ».
            // A COMPUTED REJECT IS AN ANSWER, NOT A MISSING ONE (C2 round 7, both P0 lenses).
            // This used to keep `$verdict = null` on a rejection and fall back to the STORED
            // score, so a queued car that today's classifier calls `accidenté` / `gagé` / `épave`
            // was announced — as an individual MATCH when the stored score cleared the gate, in
            // the rollup otherwise — carrying the reason line *« réémission — score conservé,
            // instantané absent »*, which was false: the snapshot was present and decoded.
            //
            // Reachable with no forged state: the excluded vehicle set was WIDENED in code on
            // 2026-08-31 (`opposition`, the `[ _-]` multi-word fix) and `max_price_eur` /
            // `brand_avoid` have both changed since — each flips previously-MATCH rows.
            //
            // The rent drain refuses the identical case 400 lines away, in the same commit that
            // introduced this one. It was left waiting with a warning until 2026-11-30; it is now
            // recorded as rejected and leaves the queue (below), never announced either way.
            $verdict = null;
            if ($car !== null) {
                $judged = $scorer->judge($car, $classifier->classify($car), $criteria, $year, $month);
                if ($judged->outcome !== VehicleOutcome::MATCH) {
                    // RECORDED, SO IT LEAVES THE QUEUE (developer ruling 2026-11-30). It used to be left
                    // waiting "for a human to look at"; the queue is read oldest first, 50 at a time,
                    // and most such rows are never sighted again, so they sat at the head for ever.
                    // The engine filter alone put 423 there. Never announced either way; warned once.
                    // `--dry-run` promises *rien n'a été marqué*: it says what a real run would
                    // do and records nothing (6C round 1, 2026-11-30).
                    if ($record) {
                        $store->recordVerdict($row['dedup_key'], $judged, $car);
                    }
                    ++$leaving;
                    $warnings[] = sprintf(
                        '%s re-jugée %s aujourd\'hui (%s) — %s, jamais annoncée',
                        $row['dedup_key'],
                        $judged->outcome->value,
                        implode(' ; ', $judged->reasons),
                        $record ? 'retirée de la file' : 'serait retirée de la file',
                    );

                    continue;
                }
                $verdict = $judged;
            }
            $car ??= new VehicleListing(sourceName: $row['source'], externalId: $row['external_id'], title: $row['title'], url: $row['url'], priceEur: $row['price_eur'] === null ? null : (int) $row['price_eur']);
            $score = $verdict?->score ?? $stored;
            if ($pushMin === null || ($score !== null && $score >= $pushMin)) {
                $retries[] = ['car' => $car, 'verdict' => $verdict ?? VehicleVerdict::matched($score ?? 0, ['réémission — score conservé, instantané absent'], false), 'key' => $row['dedup_key']];
                continue;
            }
            $entries[] = ['car' => $car, 'score' => $score, 'key' => $row['dedup_key']];
        }

        // Read AFTER the loop: on a real run the recorded rejects have already left the count.
        return [$entries, $store->pendingRollupCount() - ($record ? 0 : $leaving), $warnings, $retries];
    }

    /**
     * Push the drain's retries as the individual matches they are, marking on delivery. Shared
     * by the `rollup` verb and the daily floor — one implementation, so the floor cannot forget
     * what the verb does.
     *
     * @param list<array{car: VehicleListing, verdict: VehicleVerdict, key: string}> $retries
     */
    /**
     * The remainder line — ONE implementation, called by the verb and by the daily floor.
     *
     * `$waiting` is `pendingRollupCount()`, which counts every queued row including the retries, so
     * both what this mail announced AND what the retries actually drained have to come off it.
     *
     * **`$drained` IS WHAT THE CHANNEL TOOK, not what was attempted** (C2 round 8, P1). Round 7
     * fixed the over-report — counting only `$entries` reported a phantom backlog on every drain
     * that produced a retry — and introduced the under-report in the same change by subtracting
     * every retry whether or not it was delivered, while `pushRetries()` leaves a refused one
     * queued by design. Both directions are a line the operator learns to stop reading, and it
     * follows that this must be called AFTER the retries are attempted, never before.
     *
     * THE FLOOR USED TO INLINE THIS, and kept the round-7 arithmetic in its GUARD while taking the
     * round-8 fix in its VALUE (C2 milestone panel, P1 on all three lenses). `$waiting >
     * count($entries) + count($retries)` is false on every uncapped drain, so ANY refused retry
     * silenced the clause while rows stayed queued — under a summary line reading `N véhicule(s)
     * émis`, which asserts the drain completed. The docblock above already claimed one
     * implementation; now `remainingAfterDrain()` is it, and the two renderings differ only in
     * whether the text is a line of its own or a clause appended to one.
     *
     * @param list<array<string, mixed>> $entries
     */
    private function reportRollupRemainder(int $waiting, array $entries, int $drained, bool $announced): void
    {
        $remaining = $this->remainingAfterDrain($waiting, $entries, $drained, $announced);
        if ($remaining > 0) {
            $this->line(sprintf('%d autre(s) en attente — relancer `scout --domain=car rollup` pour la suite.', $remaining));
        }
    }

    /**
     * @param list<array<string, mixed>> $entries
     *
     * **`$announced` IS A DELIVERY FACT, NOT A COUNT** (C2 round 2, P1 on all three lenses). The
     * rent twin took this in round 1 — `DigestBatch::overflow(int, bool)` — with a docblock reading
     * *"only the verb was wrong"*, which was true of RENT and left the car verb standing: it
     * subtracted `count($entries)` four lines BEFORE `send()`, so a refused mail marked nothing,
     * left every entry queued, and reported them gone. *A fix landing on one of two symmetric
     * surfaces*, committed inside the fix for it.
     *
     * There is no default, for `overflow()`'s reason: both defaults lie in one direction, and only
     * the caller knows which happened.
     */
    private function remainingAfterDrain(int $waiting, array $entries, int $drained, bool $announced): int
    {
        return $waiting - ($announced ? count($entries) : 0) - $drained;
    }

    private function pushRetries(Notifier $notifier, VehicleStore $store, array $retries, string $now): int
    {
        $delivered = 0;
        foreach ($retries as $entry) {
            $failures = $notifier->send((new VehicleFormatter())->match($entry['car'], $entry['verdict']));
            foreach ($failures as $failure) {
                $this->warn(Redact::text($failure->getMessage()));
            }
            if (!$notifier->delivered($failures)) {
                $this->warn(sprintf('réémission non délivrée pour %s — laissée en attente.', $entry['key']));
                continue;
            }
            $store->markNotified($entry['key'], $now);
            ++$delivered;
        }
        if ($retries !== []) {
            $this->line(sprintf('%d correspondance(s) réémise(s) individuellement — au niveau du seuil ou sans seuil, jamais « score bas » (%d délivrée(s)).', count($retries), $delivered));
        }

        return $delivered;
    }

    /** The daily floor — silent when nothing is queued, marker written only after delivery. */
    private function floorRollup(Notifier $notifier, VehicleStore $store, string $now): void
    {
        [$entries, $waiting, $warnings, $retries] = $this->collectRollup($store, record: true);
        // WARNINGS FIRST — an empty batch can carry them (C2 round 7, the rent floor's twin). Every
        // queued car can be skipped (re-judged REJECT today, an unreadable snapshot) while nothing
        // is left to announce, and `--watch` is the deployed mode: returning above this loop meant
        // a car stuck in the queue for ever was reported only if a human typed the verb.
        foreach ($warnings as $warning) {
            $this->warn($warning);
        }
        if ($entries === [] && $retries === []) {
            return;
        }
        // Retries first, as individual pushes — the floor is the only automatic drain under
        // `--watch`, so a failed push is recovered here or nowhere (the verb does the same).
        $drained = $this->pushRetries($notifier, $store, $retries, $now);
        if ($entries === []) {
            return;
        }
        $failures = $notifier->send((new VehicleFormatter())->rollup($entries));
        foreach ($failures as $failure) {
            $this->warn(Redact::text($failure->getMessage()));
        }
        if (!$notifier->delivered($failures)) {
            $this->warn('récapitulatif quotidien non délivré — rien marqué, nouvel essai au prochain passage.');

            return;
        }
        foreach ($entries as $entry) {
            $store->markNotified($entry['key'], $now);
        }
        @file_put_contents($this->stateFile('car-rollup.txt'), $now);
        $this->line(sprintf(
            'récapitulatif quotidien « vérifié, score bas » : %d véhicule(s) émis%s.',
            count($entries),
            // ONE arithmetic for the guard AND the value — they disagreed until the C2 milestone
            // panel, and the guard was the stale half. `$drained` is what the channel took.
            $this->remainingAfterDrain($waiting, $entries, $drained, true) > 0
                ? sprintf(' — %d autre(s) en attente', $this->remainingAfterDrain($waiting, $entries, $drained, true))
                : '',
        ));
    }

    private function lastRollup(): ?string
    {
        $path = $this->stateFile('car-rollup.txt');
        if (!is_file($path)) {
            return null;
        }
        $v = @file_get_contents($path);

        return $v === false || trim($v) === '' ? null : trim($v);
    }

    private function lastHeartbeat(): ?string
    {
        $path = $this->stateFile('car-heartbeat.txt');
        if (!is_file($path)) {
            return null;
        }
        $v = @file_get_contents($path);

        return $v === false || trim($v) === '' ? null : trim($v);
    }

    private function stateFile(string $name): string
    {
        // `dbPath()` passes `:memory:` through deliberately, and `dirname(':memory:')` is `.` — so
        // without this the heartbeat, digest and refusal markers land in whatever the process cwd
        // happens to be. Same shape as the rent side (round-4 panel, 2026-08-31).
        $db = $this->dbPath();
        $dir = $db === ':memory:' ? $this->rootDir . '/state' : \dirname($db);

        return $dir . '/' . $name;
    }

    /**
     * A source's health at `$nowIso`, judged by the one service (step 8e-2). The clock is the
     * instant the caller recorded its run at, so the verdict and the run it judges agree.
     */
    private function healthOf(ReportsHealth $source, RunStore $runs, string $nowIso): SourceHealth
    {
        return (new SourceHealthService($runs))->of($source, RunStore::instant($nowIso));
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d\TH:i:sP');
    }

    /** @param list<string> $flags */
    private static function firstBare(array $flags): ?string
    {
        foreach ($flags as $f) {
            if (!str_starts_with($f, '-')) {
                return $f;
            }
        }

        return null;
    }

    private function line(string $text): void
    {
        fwrite($this->out, $text . "\n");
    }

    private function warn(string $text): void
    {
        fwrite($this->err, '⚠ ' . $text . "\n");
    }

    private function fail(string $text): int
    {
        fwrite($this->err, $text . "\n");

        return 2;
    }

    /** A refusal of `run` is RECORDED for the next successful start to report (Q27); any other verb's is stderr only. */
    private function refuse(string $command, string $text): int
    {
        return $command === 'run' ? $this->failRun($text) : $this->fail($text);
    }

    /**
     * Q27's second half, the car twin (round-3 panel, 2026-08-30): under `restart: unless-stopped`
     * a startup refusal is a crash loop whose stderr nobody reads. The note goes on the mounted
     * volume — beside `car-heartbeat.txt`, for the same reason — and the next successful start
     * says it on the beat, then clears it. Redacted before it touches the disk, like the rent one.
     */
    private function failRun(string $text): int
    {
        @file_put_contents($this->stateFile('car-last-refusal.txt'), $this->now() . ' — ' . Redact::text($text) . "\n");

        return $this->fail($text);
    }

    /** Cleared only once a beat has DELIVERED — see the beat closure, and the rent twin. */
    private function clearLastRefusal(): void
    {
        @unlink($this->stateFile('car-last-refusal.txt'));
    }

    /** The pending note WITHOUT consuming it — `doctor` reports, the heartbeat consumes. */
    private function pendingRefusal(): ?string
    {
        $path = $this->stateFile('car-last-refusal.txt');

        if (!is_file($path)) {
            return null;
        }

        $raw = file_get_contents($path);

        return \is_string($raw) && trim($raw) !== '' ? trim($raw) : null;
    }
}
