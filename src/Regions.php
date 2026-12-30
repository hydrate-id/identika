<?php

declare(strict_types = 1);

namespace HydrateId\Identika;

/**
 * The Indonesian region codes (Kemendagri) a NIK or KK starts with, generated from
 * laravolt/indonesia by scripts/build-regions.php.
 *
 * Current codes come from the newest laravolt release. Codes that an older release had and the
 * newest one dropped (a city moved to a new province, a renumbered district) stay known as retired:
 * a NIK never changes, so one issued before the change still carries the old code.
 */
final class Regions
{
    private const LEVELS = [2 => 'provinces', 4 => 'cities', 6 => 'districts'];

    /**
     * @var list<RegionSource>
     */
    private static array $sources = [];

    /**
     * The province, city or district with this code, current or retired, or null.
     */
    public static function find(string $code): ?Region
    {
        $level = self::LEVELS[strlen($code)] ?? null;

        if (null === $level || ! ctype_digit($code)) {
            return null;
        }

        $current = match ($level) {
            'provinces' => RegionData::PROVINCES,
            'cities' => RegionData::CITIES,
            'districts' => RegionData::DISTRICTS,
        };

        if (isset($current[$code])) {
            return new Region($code, $current[$code]);
        }

        if (isset(RegionData::RETIRED[$code])) {
            [$name, $until, $replacedBy] = RegionData::RETIRED[$code];

            return new Region($code, $name, true, $replacedBy, $until);
        }

        foreach (self::$sources as $source) {
            $name = $source->name($code);

            if (null !== $name) {
                return new Region($code, $name);
            }
        }

        return null;
    }

    public static function province(string $number): ?Region
    {
        return self::find(substr($number, 0, 2));
    }

    public static function city(string $number): ?Region
    {
        return self::find(substr($number, 0, 4));
    }

    public static function district(string $number): ?Region
    {
        return self::find(substr($number, 0, 6));
    }

    /**
     * The postal codes of a current district, from its villages.
     *
     * @return list<string>
     */
    public static function postalCodes(string $districtCode): array
    {
        return RegionData::POSTAL_CODES[$districtCode] ?? [];
    }

    /**
     * Current district codes, optionally those starting with a prefix.
     *
     * @return list<string>
     */
    public static function districtCodes(?string $prefix = null): array
    {
        $codes = array_map('strval', array_keys(RegionData::DISTRICTS));

        if (null === $prefix) {
            return $codes;
        }

        return array_values(array_filter($codes, static fn (string $code): bool => str_starts_with($code, $prefix)));
    }

    /**
     * Where the bundled data comes from: the laravolt repository, tag and commit, and the older
     * tags that fed the retired codes.
     *
     * @return array{repository: string, tag: string, commit: string, history: list<string>}
     */
    public static function source(): array
    {
        return RegionData::SOURCE;
    }

    /**
     * Look codes the bundled data lacks up in another source too.
     */
    public static function extend(RegionSource $source): void
    {
        self::$sources[] = $source;
    }

    /**
     * Forget the sources added with extend().
     */
    public static function flushSources(): void
    {
        self::$sources = [];
    }
}
