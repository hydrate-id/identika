<?php

declare(strict_types = 1);

namespace HydrateId\Identika;

/**
 * What a NIK and a KK number share: 16 digits that start with the province, city and district
 * code of the office that issued them.
 */
abstract class Base
{
    public readonly string $number;

    protected readonly \DateTimeImmutable $today;

    final public function __construct(string | int $number, ?\DateTimeInterface $today = null)
    {
        $this->number = trim((string) $number);
        $this->today = \DateTimeImmutable::createFromInterface($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
    }

    /**
     * Whether a number is valid, without throwing on a malformed one.
     */
    public static function isValid(string | int $number, ?\DateTimeInterface $today = null): bool
    {
        return (new static($number, $today))->validate();
    }

    /**
     * Why a number is not valid (empty when it is), without throwing on a malformed one.
     *
     * @return list<Error>
     */
    public static function errors(string | int $number, ?\DateTimeInterface $today = null): array
    {
        return (new static($number, $today))->getValidationErrors();
    }

    public function validate(): bool
    {
        return [] === $this->getValidationErrors();
    }

    /**
     * @return list<Error>
     */
    public function getValidationErrors(): array
    {
        if (! ctype_digit($this->number)) {
            return [Error::NotNumeric];
        }

        if (16 !== strlen($this->number)) {
            return [Error::Length];
        }

        return $this->regionErrors();
    }

    /**
     * The province name, also for a retired code.
     */
    public function getProvince(): ?string
    {
        return $this->wellFormed() ? Regions::province($this->number)?->name : null;
    }

    /**
     * The city (kabupaten/kota) name, also for a retired code.
     */
    public function getCity(): ?string
    {
        return $this->wellFormed() ? Regions::city($this->number)?->name : null;
    }

    /**
     * The district (kecamatan) name, also for a retired code.
     */
    public function getSubDistrict(): ?string
    {
        return $this->wellFormed() ? Regions::district($this->number)?->name : null;
    }

    /**
     * The province, city and district with their codes, and whether a code is retired and which
     * code took it over; null when one of them is unknown.
     *
     * @return object{province: Region, city: Region, district: Region}|null
     */
    public function getRegion(): ?object
    {
        if (! $this->wellFormed()) {
            return null;
        }

        $province = Regions::province($this->number);
        $city = Regions::city($this->number);
        $district = Regions::district($this->number);

        if (null === $province || null === $city || null === $district) {
            return null;
        }

        return (object) ['province' => $province, 'city' => $city, 'district' => $district];
    }

    /**
     * The first postal code of the district, or null (a retired district has none).
     */
    public function getPostalCode(): ?string
    {
        return $this->getPostalCodes()[0] ?? null;
    }

    /**
     * Every postal code used in the district.
     *
     * @return list<string>
     */
    public function getPostalCodes(): array
    {
        return $this->wellFormed() ? Regions::postalCodes(substr($this->number, 0, 6)) : [];
    }

    /**
     * The number in groups of four ("1234-5678-9012-3456").
     */
    public function getFormattedNumber(): string
    {
        return implode('-', str_split($this->number, 4));
    }

    public function getRawNumber(): string
    {
        return $this->number;
    }

    /**
     * The region as plain arrays, for toArray().
     *
     * @return array<string, array{code: string, name: string, retired: bool, replacedBy: string|null, retiredAfter: string|null}>
     */
    protected function regionArray(): array
    {
        $region = $this->getRegion();

        if (null === $region) {
            return [];
        }

        return [
            'province' => (array) $region->province,
            'city' => (array) $region->city,
            'district' => (array) $region->district,
        ];
    }

    /**
     * @return list<Error>
     */
    protected function regionErrors(): array
    {
        return match (true) {
            null === Regions::province($this->number) => [Error::Province],
            null === Regions::city($this->number) => [Error::City],
            null === Regions::district($this->number) => [Error::District],
            default => [],
        };
    }

    protected function wellFormed(): bool
    {
        return 16 === strlen($this->number) && ctype_digit($this->number);
    }

    /**
     * A random current district code, optionally under a province, city or district prefix.
     */
    protected static function randomDistrict(?string $prefix): string
    {
        $codes = Regions::districtCodes($prefix);

        if ([] === $codes) {
            throw new \InvalidArgumentException("No district matches the code $prefix.");
        }

        return $codes[array_rand($codes)];
    }

    protected static function assertWellFormed(string $number, string $label): void
    {
        if (16 !== strlen($number) || ! ctype_digit($number)) {
            throw new \InvalidArgumentException("$label must be exactly 16 digits");
        }
    }
}
