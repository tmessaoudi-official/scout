<?php

declare(strict_types=1);

namespace Scout\Tests\Rent\Core;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Scout\Rent\Core\SharedHousing;

/**
 * `exclude_shared_housing` — a colocation / room-in-a-shared-flat listing is a hard reject, a whole flat
 * that merely MENTIONS colocation is not (developer rulings, 2026-11-30,
 * `docs/plans/shared-housing-and-engine-filters.plan.md`).
 *
 * Every "rejected" row below is a title that REACHED THE DEVELOPER as a MATCH or DIGEST before this
 * filter existed, verbatim from the live store: `\bcolocation\b` missed the plural, SeLoger's truncated
 * titles, the two-word spelling and the double-l misspelling. Every "kept" row is a whole In'li flat the
 * old pattern REJECTED for saying it is not a colocation. Both halves are the finding; neither may go.
 */
#[CoversClass(SharedHousing::class)]
final class SharedHousingTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function leaks(): iterable
    {
        yield 'the plural (notified 2026-11-17)' => ['L’ Appartement en colocations', ''];
        yield 'the plural alone' => ['colocations', ''];
        yield 'a SeLoger title truncated mid-word (notified 2026-11-16)' => ["Nanterre - Chemin de l'île - Appartement - COLOCAT...", ''];
        yield 'two words (notified 2026-10-01)' => ['Co Location Corbeil-Essonnes - APL - Parking', ''];
        yield 'the double-l misspelling' => ['Collocation', ''];
        yield 'the double-l misspelling, mid-title' => ['Appartament en collocation', ''];
        yield 'the double-l misspelling, leading' => ['Collocation hyper-centre rosny-sous-bois', ''];
        yield 'the singular, still' => ['Chambre en colocation - Houilles', ''];
        yield 'coloc, truncated' => ['Grande coloc...', ''];
        yield 'coliving, hyphenated' => ['Co-living - grande suite parentale', ''];
        yield 'coliving, spaced' => ['Co living maison partagee', ''];
        yield 'a flatmate' => ['T4 Sartrouville', 'Recherche colocataire pour la chambre libre.'];
        yield 'the description carries it' => ['T4 Sartrouville 85m2', 'Proche du parc. Aucun rapport avec la colocation.'];
        yield 'a colocation marketed as ideal (ASSUMED: rejected)' => ['Colocation idéale - groupe', ''];
        yield 'for a colocation (ASSUMED: rejected)' => ['Chambres à louer pour une collocation', ''];
        yield 'for two (ASSUMED: rejected)' => ['Colocation pour deux', ''];
        yield 'an accept elsewhere does not clear an unguarded mention' => ['Chambre en colocation', 'Colocation acceptée.'];
    }

    #[DataProvider('leaks')]
    public function testASharedHousingListingIsMatched(string $title, string $description): void
    {
        self::assertNotNull(SharedHousing::in($title, $description), $title . ' / ' . $description);
    }

    /** @return iterable<string, array{string, string}> */
    public static function wholeFlats(): iterable
    {
        yield 'pas de colocation (In\'li, rejected before)' => ['Appartement de 65.2 m² à JUVISY SUR ORGE', 'Chauffage et eau chaude individuels. Pas de colocation. NB : Photos'];
        yield 'shouting' => ['Appartement de 85.41 m² à AUBERVILLIERS', 'chauffage collectif, eau individuelle. PAS DE COLOCATION NB : Photos'];
        yield 'pas de colocation possible' => ['Appartement de 69.8 m² à JUVISY SUR ORGE', 'Une place de parking.Pas de colocation possible NB'];
        yield 'colocation non acceptée' => ['Appartement de 60.5 m² à JUVISY SUR ORGE', 'Pas de parking. Colocation non acceptée NB'];
        yield 'co location acceptée' => ['Appartement de 84.7 m² à ST OUEN SUR SEINE', '1 stationnement en sous-sol. Co location acceptée. Accéder'];
        yield 'the double-l, negated' => ['Appartement T3', 'Pas de collocation NB'];
        yield 'colocation possible' => ['T4 Houilles 82 m²', 'Colocation possible.'];
        yield 'colocation autorisée' => ['T4 Houilles 82 m²', 'Colocation autorisée.'];
        yield 'colocataires bienvenus' => ['T4 Houilles 82 m²', 'Colocataires bienvenus.'];
        yield 'sans colocation' => ['T4 Houilles 82 m²', 'Location sans colocation.'];
        yield 'possibilité de colocation' => ['T4 Houilles 82 m²', 'Possibilité de colocation.'];
        yield 'accepte la colocation' => ['T4 Houilles 82 m²', 'Le propriétaire accepte la colocation.'];
        yield 'an ordinary flat' => ['Appartement lumineux proche RER', 'Trois chambres, cuisine équipée.'];
        yield 'a company called Co, then a new line' => ['T3 Bezons - Dupont & Co', "Location appartement 3 pièces"];
    }

    #[DataProvider('wholeFlats')]
    public function testAWholeFlatIsNotMatched(string $title, string $description): void
    {
        self::assertNull(SharedHousing::in($title, $description), $title . ' / ' . $description);
    }

    /**
     * THE NEWLINE. A SeLoger card's description carries the alert mail around it, so a title ending in
     * `& Co` and a next line starting `Location` would read as `co location` if the separator were
     * `\s`. The stem's separator is a space or a hyphen only.
     */
    public function testTheStemNeverSpansANewline(): void
    {
        self::assertNull(SharedHousing::in('Agence Martin & Co', "Location T4 Houilles"));
        self::assertNotNull(SharedHousing::in('Agence Martin', 'Co location T4 Houilles'));
    }

    /**
     * The reason names the WORD, not its context: `SameFilterWarning` keys on the reason with digits
     * folded, so a reason that quoted the surrounding text would give every card its own key.
     */
    public function testTheReasonQuotesTheMatchedWordOnly(): void
    {
        self::assertSame('colocations', SharedHousing::in('L’ Appartement en colocations 42 m²', ''));
        self::assertSame('co location', SharedHousing::in('Co Location Corbeil-Essonnes', ''));
    }

    /** An unreadable description is not a reason to stop reading the readable title. */
    public function testAnUnreadableDescriptionStillReadsTheTitle(): void
    {
        self::assertNotNull(SharedHousing::in('colocations', "Belle vue,&nbsp;calme."));
        self::assertNotNull(SharedHousing::in('colocations', "caf\xE9"));
    }
}
