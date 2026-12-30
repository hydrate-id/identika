<?php

declare(strict_types = 1);

namespace HydrateId\Identika;

/**
 * A KK (Kartu Keluarga) number: district code (6 digits), issue date as ddmmyy (6), and a serial
 * number (4). Only the format and the region are checked: older family cards do not always follow
 * the date part.
 */
class KK extends Base
{
    /**
     * A KK number that must be 16 digits; anything else throws. Use isValid() or errors() to
     * check user input without catching.
     *
     * @throws \InvalidArgumentException
     */
    public static function set(string | int $number, ?\DateTimeInterface $today = null): self
    {
        $kk = new self($number, $today);
        self::assertWellFormed($kk->number, 'KK number');

        return $kk;
    }

    /**
     * A random valid KK number with a current district code and an issue date in the last 20 years.
     */
    public static function generate(
        ?string $province = null,
        ?string $city = null,
        ?string $subDistrict = null,
    ): string {
        return self::randomDistrict($subDistrict ?? $city ?? $province)
            . date('dmy', random_int((int) strtotime('-20 years'), time()))
            . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Everything the number tells, or {valid: false}.
     */
    public function parse(): object
    {
        if (! $this->validate()) {
            return (object) ['valid' => false];
        }

        return (object) [
            'number' => $this->number,
            'address' => (object) [
                'province' => $this->getProvince(),
                'city' => $this->getCity(),
                'subDistrict' => $this->getSubDistrict(),
            ],
            'region' => $this->getRegion(),
            'postalCode' => $this->getPostalCode(),
            'valid' => true,
        ];
    }

    /**
     * Everything the number tells as an array, or ['valid' => false].
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if (! $this->validate()) {
            return ['valid' => false];
        }

        return [
            'number' => $this->number,
            'address' => [
                'province' => $this->getProvince(),
                'city' => $this->getCity(),
                'subDistrict' => $this->getSubDistrict(),
            ],
            'region' => $this->regionArray(),
            'postalCode' => $this->getPostalCode(),
            'valid' => true,
        ];
    }
}
