<?php

declare(strict_types = 1);

namespace HydrateId\Identika;

/**
 * A NIK (Nomor Induk Kependudukan): district code (6 digits), birth date as ddmmyy with 40 added
 * to the day for a woman (6), and a serial number (4).
 */
class NIK extends Base
{
    /**
     * A NIK that must be 16 digits; anything else throws. Use isValid() or errors() to check
     * user input without catching.
     *
     * @throws \InvalidArgumentException
     */
    public static function set(string | int $number, ?\DateTimeInterface $today = null): self
    {
        $nik = new self($number, $today);
        self::assertWellFormed($nik->number, 'NIK');

        return $nik;
    }

    /**
     * A random valid NIK with a current district code.
     *
     * @param string|null $province 2-digit province code
     * @param string|null $city 4-digit city code
     * @param string|null $subDistrict 6-digit district code
     * @param string|null $gender 'LAKI-LAKI' or 'PEREMPUAN'
     * @param string|null $birthDate ddmmyy, e.g. '250199'
     */
    public static function generate(
        ?string $province = null,
        ?string $city = null,
        ?string $subDistrict = null,
        ?string $gender = null,
        ?string $birthDate = null,
    ): string {
        $district = self::randomDistrict($subDistrict ?? $city ?? $province);

        if (null === $birthDate) {
            $birthDate = date('dmy', random_int((int) strtotime('-70 years'), time()));
        }

        if (1 !== preg_match('/^\d{6}$/', $birthDate)) {
            throw new \InvalidArgumentException('The birth date must be ddmmyy.');
        }

        $gender ??= 0 === random_int(0, 1) ? 'LAKI-LAKI' : 'PEREMPUAN';
        $day = (int) substr($birthDate, 0, 2) + ('PEREMPUAN' === $gender ? 40 : 0);

        return $district
            . str_pad((string) $day, 2, '0', STR_PAD_LEFT)
            . substr($birthDate, 2)
            . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return list<Error>
     */
    public function getValidationErrors(): array
    {
        $errors = parent::getValidationErrors();

        if (in_array(Error::NotNumeric, $errors, true) || in_array(Error::Length, $errors, true)) {
            return $errors;
        }

        if (null === $this->getBirthDate()) {
            $errors[] = Error::BirthDate;
        }

        if ('0000' === $this->getUniqueCode()) {
            $errors[] = Error::Serial;
        }

        return $errors;
    }

    /**
     * The day as written in the NIK (41-71 for a woman).
     */
    public function getNIKDate(): int
    {
        return (int) substr($this->number, 6, 2);
    }

    public function getNIKMonth(): int
    {
        return (int) substr($this->number, 8, 2);
    }

    /**
     * The two-digit birth year.
     */
    public function getNIKYear(): int
    {
        return (int) substr($this->number, 10, 2);
    }

    public function getGender(): string
    {
        return 40 < $this->getNIKDate() ? 'PEREMPUAN' : 'LAKI-LAKI';
    }

    /**
     * The birth date, or null when the NIK holds no real date. The century is the latest one that
     * does not put the date after today, so a baby born this year is not a century old.
     */
    public function getBirthDate(): ?\DateTimeImmutable
    {
        if (! $this->wellFormed()) {
            return null;
        }

        $day = $this->getNIKDate();
        $day = 40 < $day ? $day - 40 : $day;
        $month = $this->getNIKMonth();
        $year = $this->getNIKYear();

        foreach ([2000, 1900] as $century) {
            if (! checkdate($month, $day, $century + $year)) {
                continue;
            }

            $date = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $century + $year, $month, $day));

            if ($date <= $this->today) {
                return $date;
            }
        }

        return null;
    }

    /**
     * The birth date as {date, month, year, full} strings ("dd-mm-yyyy"), or null.
     *
     * @return object{date: string, month: string, year: string, full: string}|null
     */
    public function getBornDate(): ?object
    {
        $date = $this->getBirthDate();

        if (null === $date) {
            return null;
        }

        return (object) [
            'date' => $date->format('d'),
            'month' => $date->format('m'),
            'year' => $date->format('Y'),
            'full' => $date->format('d-m-Y'),
        ];
    }

    /**
     * The age today as {year, month, day}, or null.
     *
     * @return object{year: int, month: int, day: int}|null
     */
    public function getAge(): ?object
    {
        $born = $this->getBirthDate();

        if (null === $born) {
            return null;
        }

        $diff = $born->diff($this->today);

        return (object) ['year' => $diff->y, 'month' => $diff->m, 'day' => $diff->d];
    }

    /**
     * How long until the next birthday as {month, day}, or null. A 29 February birthday falls on
     * 28 February in other years.
     *
     * @return object{month: int, day: int}|null
     */
    public function getNextBirthday(): ?object
    {
        $born = $this->getBirthDate();

        if (null === $born) {
            return null;
        }

        $year = (int) $this->today->format('Y');
        $next = $this->birthdayIn($born, $year);

        if ($next <= $this->today) {
            $next = $this->birthdayIn($born, $year + 1);
        }

        $diff = $this->today->diff($next);

        return (object) ['month' => $diff->y * 12 + $diff->m, 'day' => $diff->d];
    }

    /**
     * Everything the NIK tells, or {valid: false}.
     */
    public function parse(): object
    {
        if (! $this->validate()) {
            return (object) ['valid' => false];
        }

        return (object) [
            'number' => $this->number,
            'uniqueCode' => $this->getUniqueCode(),
            'gender' => $this->getGender(),
            'born' => $this->getBornDate(),
            'age' => $this->getAge(),
            'nextBirthday' => $this->getNextBirthday(),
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
     * Everything the NIK tells as an array, or ['valid' => false].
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
            'uniqueCode' => $this->getUniqueCode(),
            'gender' => $this->getGender(),
            'born' => (array) $this->getBornDate(),
            'age' => (array) $this->getAge(),
            'nextBirthday' => (array) $this->getNextBirthday(),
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

    /**
     * The last four digits.
     */
    public function getUniqueCode(): string
    {
        return substr($this->number, 12, 4);
    }

    private function birthdayIn(\DateTimeImmutable $born, int $year): \DateTimeImmutable
    {
        $month = (int) $born->format('n');
        $day = (int) $born->format('j');

        if (! checkdate($month, $day, $year)) {
            $day = 28;
        }

        return new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }
}
