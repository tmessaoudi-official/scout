<?php

declare(strict_types=1);

namespace Scout\Rent\Core;

use Scout\Core\MalformedText;
use Scout\Core\Text;

/**
 * Shared housing — a colocation, a coliving, a room in a shared flat — is a HARD REJECT behind
 * `exclude_shared_housing` (developer rulings, 2026-11-30; `docs/plans/shared-housing-and-engine-filters.plan.md`).
 *
 * The vocabulary lives here, in code, rather than as three regexes in `exclude_patterns`, because those
 * three were wrong in both directions and nothing showed it:
 *
 * - **They let colocations through.** `\bcolocation\b` cannot match `colocations`, SeLoger's titles
 *   truncated mid-word (`COLOCAT...`), `Co Location` or the common misspelling `collocation`. Eight
 *   such cards were notified as MATCH or DIGEST, all passing every other hard filter [measured
 *   2026-11-30 over 10 463 stored rows].
 * - **They rejected whole flats.** In'li writes "Pas de colocation" and "Colocation non acceptée" on
 *   ordinary flats; the bare word matched nine of them and was the deciding reject for five.
 *
 * So: one widened stem, and a guard that keeps a listing which only says colocation is refused,
 * accepted or possible. EVERY occurrence must be guarded; a single unguarded one is a match, which is
 * the not-notifying direction for an ambiguous listing (a room advertised beside a stock phrase).
 *
 * The guard reads byte windows of the FOLDED text with ASCII-only patterns, so it needs no
 * variable-length lookbehind (CI's PCRE2 10.42 refuses one) and cannot fail on a window that cuts a
 * multibyte character.
 */
final class SharedHousing
{
    /**
     * The separator is a space or a hyphen and NEVER `\s`: a SeLoger card's description holds the alert
     * mail around it, and `… & Co` at the end of one line followed by `Location …` on the next must not
     * read as `co location`.
     */
    private const string STEM = '~\bco[ -]?l{1,2}ocat[a-z]*|\bco[ -]?loc\b|\bco[ -]?living\b~';

    /** A refusal, an absence or an acceptance written immediately BEFORE the word. */
    private const string GUARD_BEFORE = '~(?:\bpas\s+de|\bsans|\bnon|\baucune?|\binterdite?s?|\brefusee?s?|\brefuse|\bpossibilite\s+de|\baccepte(?:e|es|nt)?)(?:\s+(?:la|les|une?|de|d|en))*\s*$~';

    /** The same, written immediately AFTER the word: `colocation non acceptée`, `colocation possible`. */
    private const string GUARD_AFTER = '~^\s*(?:non\s+|pas\s+|est\s+|n\'est\s+pas\s+)?(?:acceptee?s?|possibles?|autorisee?s?|bienvenue?s?|refusee?s?|interdite?s?|exclue?s?|admise?s?|toleree?s?)\b~';

    private const int WINDOW_BEFORE = 40;
    private const int WINDOW_AFTER = 30;

    /**
     * The matched word (folded) when the listing is shared housing, `null` when it is not.
     *
     * Only the word, never its context: `SameFilterWarning` keys a rejection on its reason with the
     * digits folded, and quoting the surrounding text would give every card a key of its own.
     */
    public static function in(string $title, string $description): ?string
    {
        // Title and description together, so a mention in either counts; if the description cannot
        // be read, the title still is — an unreadable description is not a reason to stop reading.
        foreach ([$title . "\n" . $description, $title] as $text) {
            try {
                $folded = Text::fold($text);
            } catch (MalformedText) {
                continue;
            }

            return self::firstUnguarded($folded);
        }

        return null;
    }

    private static function firstUnguarded(string $folded): ?string
    {
        if (preg_match_all(self::STEM, $folded, $m, PREG_OFFSET_CAPTURE) === false) {
            // A PCRE failure is not "no colocation here": fail toward not notifying.
            return 'colocation (texte illisible : ' . preg_last_error_msg() . ')';
        }

        foreach ($m[0] as [$word, $offset]) {
            $start = max(0, $offset - self::WINDOW_BEFORE);
            $before = substr($folded, $start, $offset - $start);
            $after = substr($folded, $offset + strlen($word), self::WINDOW_AFTER);

            $guarded = preg_match(self::GUARD_BEFORE, $before) === 1
                || preg_match(self::GUARD_AFTER, $after) === 1;

            if (!$guarded) {
                return $word;
            }
        }

        return null;
    }
}
