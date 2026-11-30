<?php

declare(strict_types=1);

namespace Scout\Tests\Car;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Scout\Car\VehicleClassifier;
use Scout\Car\VehicleCriteria;
use Scout\Car\VehicleCriteriaLoader;
use Scout\Car\VehicleFormatter;
use Scout\Car\VehicleListing;
use Scout\Car\VehicleOutcome;
use Scout\Car\VehicleScorer;
use Scout\Car\VehicleVerdict;
use Scout\Config\ConfigError;

/**
 * `exclude_engine_up_to_l` — a car whose engine is STATED at 1.0 L or less is a hard reject; an
 * unstated size is let through and flagged `cylindrée inconnue`; an electric car is neither
 * (developer rulings 2026-11-30, `docs/plans/shared-housing-and-engine-filters.plan.md`).
 *
 * Before this filter 459 cars at 1.0 L or less had been notified [measured 2026-11-30 over the live
 * car store]. The car below is otherwise a clean match under the shipped criteria, so the only thing
 * that can reject it is the filter under test.
 */
#[CoversClass(VehicleScorer::class)]
#[CoversClass(VehicleCriteria::class)]
#[CoversClass(VehicleCriteriaLoader::class)]
#[CoversClass(VehicleFormatter::class)]
final class EngineFilterTest extends TestCase
{
    private const string CRITERIA = __DIR__ . '/../../../config/car/criteria.json';

    /** @return iterable<string, array{string, ?float, string}> */
    public static function rejected(): iterable
    {
        yield 'a 1.0 TSI title' => ['Volkswagen Polo 1.0 TSI 95', null, '1,0'];
        yield 'a 0.9 TCe title' => ['Renault Captur 0.9 TCe Energy Zen', null, '0,9'];
        yield 'a structured 999 cc, rounded to 1.0' => ['Volkswagen Polo', 0.999, '1,0'];
        yield 'a structured 1049 cc still rounds to 1.0' => ['Volkswagen Polo', 1.049, '1,0'];
    }

    #[DataProvider('rejected')]
    public function testAStatedSmallEngineIsRejectedAndSaysSo(string $title, ?float $litres, string $shown): void
    {
        $verdict = $this->judge($this->shipped(), $title, $litres);

        self::assertSame(VehicleOutcome::REJECT, $verdict->outcome);
        self::assertSame('moteur ' . $shown . ' L — cylindrée exclue (≤ 1,0 L)', $verdict->reasons[0] ?? null);
    }

    /** @return iterable<string, array{string, ?float}> */
    public static function kept(): iterable
    {
        yield 'a 1.2 PureTech title' => ['Peugeot 2008 1.2 PureTech 130', null];
        yield 'a badged 1.1 of 1086 cc' => ['Hyundai i10', 1.086];
        yield 'a 1.25 L' => ['Ford Fiesta 1.25L Trend', null];
        yield 'a 1.5 dCi' => ['Dacia Duster 1.5 Blue dCi 115', null];
    }

    #[DataProvider('kept')]
    public function testALargerStatedEngineIsKeptAndNotFlagged(string $title, ?float $litres): void
    {
        $verdict = $this->judge($this->shipped(), $title, $litres);

        self::assertSame(VehicleOutcome::MATCH, $verdict->outcome, implode(' | ', $verdict->reasons));
        self::assertNotContains('cylindrée inconnue', $verdict->reasons);
    }

    /** Hard rule 9: unknown is not small. The car is notified, and the notification says so. */
    public function testAnUnstatedSizeIsLetThroughAndFlagged(): void
    {
        $verdict = $this->judge($this->shipped(), 'Renault Captur Tce 90 Techno', null);

        self::assertSame(VehicleOutcome::MATCH, $verdict->outcome);
        self::assertContains('cylindrée inconnue', $verdict->reasons);
    }

    /**
     * THE FLAG IS ON EVERY SURFACE THAT ANNOUNCES THE CAR: the push title, each rollup line and the
     * price-drop title share one headline, and the push does not repeat it as a reason line.
     */
    public function testTheUnknownFlagAndAStatedSizeReachEveryAnnouncement(): void
    {
        $f = new VehicleFormatter();
        $unknown = $this->car('Renault Captur Tce 90 Techno', null);
        $verdict = $this->judge($this->shipped(), 'Renault Captur Tce 90 Techno', null);

        self::assertStringContainsString('cylindrée inconnue', $f->match($unknown, $verdict)->title);
        self::assertNotContains('cylindrée inconnue', $f->match($unknown, $verdict)->reasons);
        self::assertStringContainsString('cylindrée inconnue', $f->rollup([['car' => $unknown, 'score' => 40]])->reasons[0]);
        self::assertStringContainsString('cylindrée inconnue', $f->priceDrop($unknown, 16000, 15000)->title);

        $known = $this->car('Peugeot 2008 1.2 PureTech 130', null);
        self::assertStringContainsString('· 1,2 L ·', $f->rollup([['car' => $known, 'score' => 40]])->reasons[0]);
        self::assertStringNotContainsString('cylindrée', $f->priceDrop($this->car('Tesla Model 3', null, 'electrique'), 16000, 15000)->title);
    }

    /** An electric car has no displacement to state, so nothing is unknown about it. */
    public function testAnElectricCarIsNeitherRejectedNorFlagged(): void
    {
        $verdict = $this->judge($this->shipped(), 'Tesla Model 3 Grande Autonomie', null, fuel: 'electrique');

        self::assertSame(VehicleOutcome::MATCH, $verdict->outcome);
        self::assertNotContains('cylindrée inconnue', $verdict->reasons);
    }

    /**
     * Off means no reject and no reason line. The headline still states the card's size, because that is
     * a fact of the card, not a verdict: pinned so the docs cannot claim "off" hides it again.
     */
    public function testAnAbsentKeyMeansNoRejectAndNoReasonButTheTitleStillStatesTheSize(): void
    {
        $verdict = $this->judge($this->criteria(null), 'Volkswagen Polo 1.0 TSI 95', null);
        self::assertSame(VehicleOutcome::MATCH, $verdict->outcome);

        $unknown = $this->judge($this->criteria(null), 'Renault Captur Tce 90', null);
        self::assertNotContains('cylindrée inconnue', $unknown->reasons);
        self::assertStringContainsString('cylindrée inconnue', (new VehicleFormatter())->match($this->car('Renault Captur Tce 90', null), $unknown)->title);
        self::assertStringContainsString('· 1,0 L ·', (new VehicleFormatter())->match($this->car('Volkswagen Polo 1.0 TSI 95', null), $verdict)->title);
    }

    public function testTheShippedFileStatesTheKeyAtOneLitre(): void
    {
        $data = json_decode((string) file_get_contents(self::CRITERIA), true, 64, JSON_THROW_ON_ERROR);

        self::assertSame(1.0, $data['exclude_engine_up_to_l'] ?? null);
        self::assertArrayHasKey('_exclude_engine_up_to_l', $data);
    }

    /** @return iterable<string, array{mixed}> */
    public static function refused(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1.0];
        yield 'beyond any car' => [9.0];
        yield 'a string' => ['1.0'];
    }

    #[DataProvider('refused')]
    public function testANonsenseValueIsRefusedAtLoad(mixed $value): void
    {
        $this->expectException(ConfigError::class);
        $this->criteria($value);
    }

    private function shipped(): VehicleCriteria
    {
        return VehicleCriteriaLoader::load(self::CRITERIA);
    }

    private function criteria(mixed $engine): VehicleCriteria
    {
        $data = json_decode((string) file_get_contents(self::CRITERIA), true, 64, JSON_THROW_ON_ERROR);
        unset($data['exclude_engine_up_to_l'], $data['_exclude_engine_up_to_l']);
        if ($engine !== null) {
            $data['exclude_engine_up_to_l'] = $engine;
        }

        return VehicleCriteriaLoader::fromArray($data);
    }

    private function judge(VehicleCriteria $criteria, string $title, ?float $litres, string $fuel = 'essence'): VehicleVerdict
    {
        $car = $this->car($title, $litres, $fuel);

        return (new VehicleScorer())->judge($car, (new VehicleClassifier())->classify($car), $criteria, 2026, 11);
    }

    private function car(string $title, ?float $litres, string $fuel = 'essence'): VehicleListing
    {
        return new VehicleListing(
            sourceName: 'paruvendu',
            externalId: 'x1',
            title: $title,
            make: 'toyota',
            model: 'yaris',
            priceEur: 15000,
            year: 2023,
            month: 1,
            mileageKm: 30000,
            fuel: $fuel,
            gearbox: 'automatique',
            body: 'suv',
            engineLitres: $litres,
        );
    }
}
