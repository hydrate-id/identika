<?php

declare(strict_types = 1);

namespace HydrateId\Identika;

/**
 * Why a NIK or KK number is not valid.
 */
enum Error: string
{
    case Length = 'length';
    case NotNumeric = 'not_numeric';
    case Province = 'province';
    case City = 'city';
    case District = 'district';
    case BirthDate = 'birth_date';
    case Serial = 'serial';

    public function message(): string
    {
        return match ($this) {
            self::Length => 'The number must be exactly 16 digits.',
            self::NotNumeric => 'The number must contain only digits.',
            self::Province => 'The province code is unknown.',
            self::City => 'The city code is unknown.',
            self::District => 'The district code is unknown.',
            self::BirthDate => 'The birth date is not a real date.',
            self::Serial => 'The serial number cannot be 0000.',
        };
    }
}
