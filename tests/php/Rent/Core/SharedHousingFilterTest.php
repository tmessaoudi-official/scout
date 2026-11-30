<?php

declare(strict_types=1);

namespace Scout\Tests\Rent\Core;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Scout\Config\ConfigError;
use Scout\Rent\Config\ConfigLoader;
use Scout\Rent\Config\Criteria;
use Scout\Rent\Core\CriteriaEngine;
use Scout\Rent\Core\Outcome;
use Scout\Rent\Core\RawListing;
use Scout\Rent\Core\SourceProfile;
use Scout\Rent\Core\Tenure;
use Scout\Rent\Core\TenureClassifier;
use Scout\Rent\Core\Verdict;

/**
 * `exclude_shared_housing` end to end: the config key, the loader, and the hard reject it drives in
 * `CriteriaEngine` — with its OWN reason line, so a rejected colocation reads as one in `-v` output and
 * in the run log rather than as a pattern quote (developer ruling 2026-11-30: "clear and structured").
 *
 * The listing is otherwise a perfect match (LIBRE seloger, 78, 3 pièces, 70 m², 1 000 € CC), so the
 * ONLY thing that can reject it is the filter under test.
 */
#[CoversClass(CriteriaEngine::class)]
#[CoversClass(ConfigLoader::class)]
#[CoversClass(Criteria::class)]
final class SharedHousingFilterTest extends TestCase
{
    private const string CRITERIA = __DIR__ . '/../../../../config/rent/criteria.json';

    public function testTheShippedCriteriaRejectAColocationWithItsOwnReason(): void
    {
        $verdict = $this->judge($this->shipped(), 'L’ Appartement en colocations');

        self::assertSame(Outcome::REJECT, $verdict->outcome);
        self::assertStringStartsWith('colocation / logement partagé', (string) $verdict->disqualifier);
        self::assertStringContainsString('colocations', (string) $verdict->disqualifier);
    }

    /**
     * THE OVER-REJECTION THIS REPLACES. The three regexes it replaces rejected an In'li whole flat for
     * saying "Pas de colocation". Asserted through the SHIPPED criteria, so leaving the old
     * `\bcolocation\b` in `exclude_patterns` beside the new filter turns this red.
     */
    public function testTheShippedCriteriaKeepAWholeFlatThatRefusesColocation(): void
    {
        foreach (['Pas de colocation.', 'Colocation non acceptée.', 'Co location acceptée.', 'Pas de coloc.'] as $sentence) {
            $verdict = $this->judge($this->shipped(), 'Appartement 3 pièces', 'Chauffage individuel. ' . $sentence);
            self::assertSame(Outcome::MATCH, $verdict->outcome, $sentence . ' — ' . (string) $verdict->disqualifier);
        }
    }

    public function testTheSwitchOffLetsAColocationThrough(): void
    {
        $verdict = $this->judge($this->criteria(['exclude_shared_housing' => false]), 'L’ Appartement en colocations');

        self::assertSame(Outcome::MATCH, $verdict->outcome, (string) $verdict->disqualifier);
    }

    public function testAnAbsentKeyMeansOn(): void
    {
        self::assertTrue($this->criteria([])->excludeSharedHousing);
        self::assertSame(Outcome::REJECT, $this->judge($this->criteria([]), 'colocations')->outcome);
    }

    public function testANonBooleanIsRefusedAtLoad(): void
    {
        $this->expectException(ConfigError::class);
        $this->criteria(['exclude_shared_housing' => 'yes']);
    }

    /** The shipped file states the key: a filter nobody can see in config is not "clear". */
    public function testTheShippedFileStatesTheKeyAndItIsOn(): void
    {
        $data = json_decode((string) file_get_contents(self::CRITERIA), true, 64, JSON_THROW_ON_ERROR);

        self::assertTrue($data['exclude_shared_housing'] ?? null);
        self::assertArrayHasKey('_exclude_shared_housing', $data);
    }

    /** No `exclude_patterns` entry may duplicate the filter: two owners for one decision drift. */
    public function testNoExcludePatternStillCarriesTheColocationVocabulary(): void
    {
        foreach ($this->shipped()->excludePatterns as $pattern) {
            self::assertDoesNotMatchRegularExpression('~coloc|co\[|living~i', $pattern);
        }
    }

    private function shipped(): Criteria
    {
        return ConfigLoader::loadCriteria(self::CRITERIA);
    }

    /** @param array<string, mixed> $extra */
    private function criteria(array $extra): Criteria
    {
        return ConfigLoader::criteriaFromArray(['communes' => [], 'postcode_prefixes' => ['78']] + $extra);
    }

    private function judge(Criteria $criteria, string $title, string $description = 'Bel appartement proche gare.'): Verdict
    {
        $listing = new RawListing(
            sourceName: 'seloger',
            externalId: 'https://www.seloger.com/annonces/1',
            title: $title,
            description: $description,
            commune: 'Sartrouville',
            postcode: '78500',
            rentCc: 1000,
            surfaceM2: 70.0,
            rooms: 3,
        );
        $classification = (new TenureClassifier())->classify(
            $listing,
            new SourceProfile(name: 'seloger', defaultTenure: Tenure::LIBRE, mixedTenure: false),
        );

        return (new CriteriaEngine($criteria))->judge($listing, $classification);
    }
}
