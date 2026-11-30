<?php

declare(strict_types=1);

namespace Scout\Car;

use Scout\Core\MalformedText;
use Scout\Core\Text;

/**
 * The readers every car adapter shares — fuel and gearbox vocabularies, integers with French
 * thousands separators and unit suffixes, the `YYYY-MM` first registration. One implementation, so
 * a source cannot disagree with another about what "Boite de vitesse automatique" means.
 */
final class VehicleFacts
{
    /** essence | diesel | hybride | electrique | gpl | autre — or null when nothing was stated. */
    public static function fuel(?string $raw): ?string
    {
        $key = self::fold($raw);
        if ($key === null) {
            return null;
        }

        return match (true) {
            str_contains($key, 'hybride') || str_contains($key, 'hybrid') => 'hybride',
            str_contains($key, 'electrique') || str_contains($key, 'electric') => 'electrique',
            str_contains($key, 'diesel') || str_contains($key, 'gazole') => 'diesel',
            str_contains($key, 'essence') || str_contains($key, 'bioethanol') || str_contains($key, 'sans plomb') || str_contains($key, 'petrol') => 'essence',
            str_contains($key, 'gpl') || str_contains($key, 'lpg') => 'gpl',
            default => 'autre',
        };
    }

    /**
     * automatique | manuelle — from a stated transmission (`Boite de vitesse automatique`) or from the
     * tokens a French dealer puts in a TITLE (`Auto`, `BVA`, `EDC`, `DSG`, `CVT`, `EAT8`, `DCT` /
     * `BVM`, `Manuelle`). Null when nothing is said: hard rule 9, an unstated gearbox is not manual.
     */
    public static function gearbox(?string $raw): ?string
    {
        $key = self::fold($raw);
        if ($key === null) {
            return null;
        }
        if (preg_match('~\b(?:bvm|manuelle|manual|manuel)\b~', $key) === 1) {
            return 'manuelle';
        }
        if (preg_match('~\b(?:auto|automatique|automatic|bva|edc|dsg|cvt|dct|eat\d?|s-?tronic|steptronic|multitronic|powershift)\b~', $key) === 1) {
            return 'automatique';
        }

        return null;
    }

    /** `136 278 KMT`, `26 000 km`, `21 000€`, `7990` → the integer; null when there are no digits. */
    public static function int(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw;
        }
        if (is_float($raw)) {
            return (int) round($raw);
        }
        if (!is_string($raw)) {
            return null;
        }
        $clean = preg_replace('~[^\d]~u', '', $raw) ?? '';

        return $clean === '' ? null : (int) $clean;
    }

    /** `2015-09` → [2015, 9]; `2015` → [2015, null]; anything else → [null, null]. */
    public static function firstRegistered(?string $raw): array
    {
        if ($raw === null || preg_match('~^\s*(\d{4})(?:-(\d{1,2}))?~', $raw, $m) !== 1) {
            return [null, null];
        }
        $month = isset($m[2]) ? (int) $m[2] : null;

        return [(int) $m[1], $month !== null && $month >= 1 && $month <= 12 ? $month : null];
    }

    /**
     * What may FOLLOW a litre figure and make it something other than an engine size: a consumption
     * (`1,0 l/100`), a battery or power (`kWh`, `kW`), a horsepower (`ch`, `cv`), a percentage, a price,
     * a distance. Otherwise a car title's standalone `d.d` IS its displacement: Autohero writes
     * `Kia Picanto 1.0 Active`, ParuVendu `Renault Clio 1.0 Tce 90ch` [measured 2026-11-30 over the
     * stored car titles: an engine-token rule left 208 stated sizes unread, all but one Autohero].
     */
    private const string NOT_A_SIZE_AFTER = '\s*(?:l\s*/|kwh?\b|ch\b|cv\b|%|€|eur\b|km\b)';

    /**
     * The flag for a non-electric car stating no engine size: a scorer reason, shown by the formatter
     * on the headline instead (developer ruling 2026-11-30: let through, flagged).
     */
    public const string ENGINE_UNKNOWN = 'cylindrée inconnue';

    /** The plausible band, in litres: outside it a figure is a misread, so unknown (hard rule 9). */
    private const float MIN_LITRES = 0.5;
    private const float MAX_LITRES = 8.0;

    /**
     * The engine size a car card STATES, in litres, or null when it states none. Structured first
     * ({@see VehicleListing::$engineLitres}), then the TITLE. Never the description: prose carries
     * consumption figures (`1,0 l/100 km`) that would read as a 1.0 L engine.
     */
    public static function engineLitres(VehicleListing $car): ?float
    {
        return $car->engineLitres ?? self::titleLitres($car->title);
    }

    /** `1.0 TSI`, `0,9 TCe`, `1.5L`, `1.0 Active` in a title; null when no figure there is a size. */
    public static function titleLitres(string $title): ?float
    {
        $key = self::fold($title);
        if ($key === null) {
            return null;
        }
        if (preg_match('~(?<![\w.,])(\d)[.,](\d{1,2})(?![\d.,])(?!' . self::NOT_A_SIZE_AFTER . ')~u', $key, $m) !== 1) {
            return null;
        }

        return self::plausible((float) ($m[1] . '.' . $m[2]));
    }

    /**
     * A structured displacement: cubic centimetres (`1198 CMQ`, `998 cm3`, `1 598 cm³`, a bare `1499`)
     * or litres (`1.0 EcoBoost 125`, `1,5 dCi`). Null for empty, zero, electric or implausible.
     */
    public static function displacementLitres(?string $raw): ?float
    {
        $key = self::fold($raw);
        if ($key === null) {
            return null;
        }
        // An electric motor states a battery or a power, never a displacement: CapCar's Ami card reads
        // `8 5.5 kWh`, which would otherwise be a 5.5 L engine.
        if (preg_match('~\bkwh?\b|electri~', $key) === 1) {
            return null;
        }
        if (preg_match('~(?<![\w.,])(\d)[.,](\d{1,2})(?![\d.,])~', $key, $m) === 1) {
            return self::plausible((float) ($m[1] . '.' . $m[2]));
        }
        // Four digits are a displacement on their own; two or three are a POWER as often as a size
        // (`TCe 90`, `V8 550`), so they count only with a cc unit beside them.
        if (preg_match('~(?<![\w.,])(\d{1,2}(?:[ \x{00A0}\x{202F}]?\d{3}))(?![\d.,])|(?<![\w.,])(\d{2,3})\s*(?:cc|cmq|cm\s*(?:3|³))(?![a-z])~u', $key, $m) === 1) {
            $m[1] = $m[1] !== '' ? $m[1] : $m[2];
            $cc = (int) preg_replace('~\D~', '', $m[1]);

            return $cc === 0 ? null : self::plausible($cc / 1000);
        }

        return null;
    }

    private static function plausible(float $litres): ?float
    {
        return $litres >= self::MIN_LITRES && $litres <= self::MAX_LITRES ? $litres : null;
    }

    public static function fold(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        try {
            return Text::fold(trim($raw));
        } catch (MalformedText) {
            return null;
        }
    }
}
