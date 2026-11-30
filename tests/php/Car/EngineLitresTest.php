<?php

declare(strict_types=1);

namespace Scout\Tests\Car;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Scout\Car\VehicleFacts;
use Scout\Car\VehicleListing;
use Scout\Car\VehicleSnapshot;

/**
 * What engine size a car card STATES — the input of `exclude_engine_up_to_l` (developer rulings
 * 2026-11-30, `docs/plans/shared-housing-and-engine-filters.plan.md`).
 *
 * Hard rule 9 drives both halves. An unstated size is `null`, never small: the ruling lets it through
 * flagged. And a size is read only where a card STATES one: a structured field, a labelled
 * `Motorisation :` line, or an engine token in the TITLE. Never free prose, because a plug-in hybrid's
 * "1,0 l/100 km" would otherwise hard-reject a 2.0.
 *
 * Every title token below is one the live store carries [measured 2026-11-30 over 10 983 stored cars:
 * TSI 199, TCe 0.9 118, EcoBoost 113, TCe 1.0 96, T-GDi 77, VVT-i 53, SCe 47, VTi 28, DIG-T 15,
 * MPi 12, TFSI 11, then e-TSI, i-VTEC, GDi, Ptec].
 */
#[CoversClass(VehicleFacts::class)]
#[CoversClass(VehicleSnapshot::class)]
final class EngineLitresTest extends TestCase
{
    /** @return iterable<string, array{string, ?float}> */
    public static function titles(): iterable
    {
        yield 'TSI' => ['Volkswagen Polo 1.0 TSI IQ.Drive', 1.0];
        yield 'TCe 0.9' => ['Renault Captur 0.9 TCe Energy Zen', 0.9];
        yield 'EcoBoost mHEV' => ['Ford Puma 1.0 EcoBoost Hybrid mHEV ST Line X', 1.0];
        yield 'T-GDi' => ['Kia Ceed 1.0 T-gdi 120 Ch Bvm6 Gt Line', 1.0];
        yield 'VVT-i' => ['Toyota Aygo X 1.0 Vvt-i 72 Design', 1.0];
        yield 'SCe' => ['Renault Clio V (bja) 1.0 Sce 65ch Business -21', 1.0];
        yield 'DIG-T without its hyphen' => ['Nissan Juke 1.0 Digt 115 N-connecta 2wd Dct Bva', 1.0];
        yield 'e-TSI' => ['Volkswagen Golf Viii (8) Mk8 1.0 Etsi 110', 1.0];
        yield 'i-VTEC' => ['Honda Jazz 1.2 i-VTEC Trend', 1.2];
        yield 'leboncoin writes a comma and Ptec' => ['C4 1,2 Ptec 130 Feel pack', 1.2];
        yield 'PureTech' => ['Peugeot 2008 1.2 PureTech 130 S&S', 1.2];
        yield 'a bare litre mark' => ['Mazda 2 1.5L Skyactiv-G 90', 1.5];
        yield 'two decimals' => ['Ford Fiesta 1.25L Trend', 1.25];
        yield 'two decimals and a trim' => ['Ford Fiesta 1.25 Edition', 1.25];
        yield 'DCi' => ['Dacia Duster 1.5 Blue dCi 115', 1.5];
        yield 'TFSI' => ['Audi A3 Sportback 1.4 TFSI 150', 1.4];
        // ---- nothing stated: unknown, never small
        yield 'a version with no litre' => ['Renault Captur Tce 90 Techno', null];
        yield 'PureTech without a litre' => ['PEUGEOT 2008 2008 PURETECH 100 S&S BVM6 ACTIVE', null];
        yield 'a model number is not a size' => ['Peugeot 2008 Active', null];
        yield 'a battery is not a size' => ['Tesla Model 3 Performance Awd 75kwh 2021', null];
        // Autohero writes the size straight after the model, then the TRIM, not an engine name
        // [measured 2026-11-30: 208 such stored titles read as unknown under a token-only rule].
        yield 'Autohero: a size then a trim' => ['Kia Picanto 1.0 Active', 1.0];
        yield 'Autohero: Hybrid after the size' => ['Fiat 500 1.0 Hybrid BSG Dolcevita', 1.0];
        yield 'Autohero: EcoTSI' => ['Seat Arona 1.0 EcoTSI FR DSG7', 1.0];
        yield 'Autohero: TwinAir' => ['Fiat Panda 0.9 TwinAir 4x4 Cross', 0.9];
        yield 'a size at the end of the title' => ['Renault Clio 5 1.0', 1.0];
        yield 'a model number glued to a letter is not a size' => ['Peugeot e-208 GT', null];
        yield 'a version mark is not a size' => ['Logiciel v1.0 Clio', null];
        yield 'a power in kW is not a size' => ['Renault Zoe R110 0,8 kW charge', null];
        yield 'a percentage is not a size' => ['Peugeot 208 remise 0,5 %', null];
        yield 'horsepower is not a size' => ['Renault Clio 1,0 ch', null];
        yield 'consumption is not a size' => ['Peugeot 3008 Hybrid4 1,0 l/100 km', null];
    }

    #[DataProvider('titles')]
    public function testTheTitleStatesASizeAsAStandaloneLitreFigure(string $title, ?float $expected): void
    {
        self::assertSame($expected, VehicleFacts::titleLitres($title), $title);
    }

    /** @return iterable<string, array{?string, ?float}> */
    public static function structured(): iterable
    {
        yield 'Autohero JSON-LD, cubic centimetres' => ['1198 CMQ', 1.198];
        yield 'cm3' => ['998 cm3', 0.998];
        yield 'cm³' => ['1 598 cm³', 1.598];
        yield 'a bare cc number' => ['1499', 1.499];
        yield 'CapCar Motorisation, litres first' => ['1.0 EcoBoost 125', 1.0];
        yield 'litres with a comma' => ['1,5 dCi', 1.5];
        yield 'empty' => ['', null];
        yield 'absent' => [null, null];
        yield 'zero is unknown, not small (hard rule 9)' => ['0 CMQ', null];
        yield 'an electric motor states no displacement' => ['Électrique', null];
        yield 'an electric motor\'s battery is not a displacement (CapCar Ami)' => ['8 5.5 kWh', null];
        yield 'a power in kW is not a displacement' => ['100 kW', null];
        yield 'implausibly small' => ['49 cm3', null];
        yield 'implausibly large' => ['12000 cm3', null];
        // A bare 3-digit number is a POWER as often as a size (`TCe 90`, `V8 550`): read only with a
        // unit, or a 550 ch engine is a 0.55 L one and rejected (6C round 1, 2026-11-30).
        yield 'a bare 3-digit number is a power, not a size' => ['V8 550', null];
        yield 'a 3-digit number with its unit is a size' => ['998 cc', 0.998];
        yield 'CMQ in lower case' => ['999 cmq', 0.999];
        yield 'Autohero JSON-LD, a sub-litre engine (the target range is all 3-digit)' => ['998 CMQ', 0.998];
        yield 'cm 3 with a space' => ['875 cm 3', 0.875];
    }

    #[DataProvider('structured')]
    public function testAStructuredValueIsReadInCcOrLitres(?string $raw, ?float $expected): void
    {
        self::assertSame($expected, VehicleFacts::displacementLitres($raw), (string) $raw);
    }

    public function testAStructuredValueWinsOverTheTitle(): void
    {
        $car = new VehicleListing(sourceName: 'autohero', externalId: '1', title: 'Renault Clio 1.0 TCe', engineLitres: 0.999);
        self::assertSame(0.999, VehicleFacts::engineLitres($car));
    }

    public function testTheTitleAnswersWhenNoStructuredValueExists(): void
    {
        $car = new VehicleListing(sourceName: 'paruvendu', externalId: '1', title: 'Renault Clio 1.0 TCe 90');
        self::assertSame(1.0, VehicleFacts::engineLitres($car));
    }

    /** The rollup and the price-drop re-judge a car from its snapshot: the size must survive it. */
    public function testTheStructuredSizeSurvivesTheSnapshot(): void
    {
        $car = new VehicleListing(sourceName: 'autohero', externalId: '1', title: 'Renault Clio', engineLitres: 0.999);
        self::assertSame(0.999, VehicleSnapshot::decode(VehicleSnapshot::encode($car))->engineLitres);
    }

    /** A snapshot written before the field existed decodes as unknown, and the title still answers. */
    public function testAnOldSnapshotDecodesAsUnknown(): void
    {
        $old = '{"sourceName":"paruvendu","externalId":"1","title":"Renault Clio 1.0 TCe 90","fields":{}}';
        $car = VehicleSnapshot::decode($old);
        self::assertNull($car->engineLitres);
        self::assertSame(1.0, VehicleFacts::engineLitres($car));
    }

    /** The description is prose, and prose never states the size (a consumption figure would). */
    public function testTheDescriptionIsNeverRead(): void
    {
        $car = new VehicleListing(sourceName: 'paruvendu', externalId: '1', title: 'Peugeot 3008 Hybrid4', description: 'Moteur 1.0 TCe, conso 1,0 l/100 km');
        self::assertNull(VehicleFacts::engineLitres($car));
    }
}
