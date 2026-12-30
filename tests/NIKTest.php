<?php

declare(strict_types = 1);

namespace HydrateId\Identika\Tests;

use HydrateId\Identika\Base;
use HydrateId\Identika\Error;
use HydrateId\Identika\NIK;
use HydrateId\Identika\Region;
use HydrateId\Identika\Regions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @small
 */
#[CoversClass(NIK::class)]
#[CoversClass(Base::class)]
#[CoversClass(Error::class)]
#[CoversClass(Region::class)]
#[CoversClass(Regions::class)]
final class NIKTest extends TestCase
{
    public function testItParsesAValidMaleNik(): void
    {
        $nik = NIK::set('3273012501990001', self::today());

        $this->assertTrue($nik->validate());
        $this->assertSame([], $nik->getValidationErrors());
        $this->assertSame('LAKI-LAKI', $nik->getGender());
        $this->assertSame('1999-01-25', $nik->getBirthDate()?->format('Y-m-d'));
        $this->assertSame('25-01-1999', $nik->getBornDate()?->full);
        $this->assertSame('JAWA BARAT', $nik->getProvince());
        $this->assertSame('KOTA BANDUNG', $nik->getCity());
        $this->assertSame('SUKASARI', $nik->getSubDistrict());
        $this->assertSame('0001', $nik->getUniqueCode());
        $this->assertContains($nik->getPostalCode(), $nik->getPostalCodes());
    }

    public function testItReadsAWomansDayAsFortyMore(): void
    {
        $nik = NIK::set('3273016501990001', self::today());

        $this->assertTrue($nik->validate());
        $this->assertSame('PEREMPUAN', $nik->getGender());
        $this->assertSame('1999-01-25', $nik->getBirthDate()?->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function impossibleDates(): iterable
    {
        yield 'day 32' => ['1672023202000001'];
        yield 'day 00' => ['3273010001990001'];
        yield 'woman day 72' => ['3273017201990001'];
        yield 'month 13' => ['3273012513990001'];
        yield 'month 00' => ['3273012500990001'];
        yield '30 February' => ['3273013002990001'];
        yield '29 February 2001' => ['3273012902010001'];
        yield '31 April' => ['3273013104990001'];
    }

    #[DataProvider('impossibleDates')]
    public function testItRejectsADateThatDoesNotExist(string $number): void
    {
        $this->assertSame([Error::BirthDate], NIK::errors($number, self::today()));
    }

    public function testItAcceptsTwentyNinthFebruaryOfALeapYear(): void
    {
        $this->assertSame('2000-02-29', NIK::set('3273012902000001', self::today())->getBirthDate()?->format('Y-m-d'));
    }

    public function testItPicksTheCenturyThatIsNotInTheFuture(): void
    {
        $this->assertSame('2026-06-15', NIK::set('3273011506260001', self::today())->getBirthDate()?->format('Y-m-d'));
        $this->assertSame('1926-12-31', NIK::set('3273013112260001', self::today())->getBirthDate()?->format('Y-m-d'));
        $this->assertSame('1927-06-15', NIK::set('3273011506270001', self::today())->getBirthDate()?->format('Y-m-d'));
        $this->assertSame('2026-12-30', NIK::set('3273013012260001', self::today())->getBirthDate()?->format('Y-m-d'));
    }

    public function testItRejectsSerialZero(): void
    {
        $this->assertSame([Error::Serial], NIK::errors('3273012501990000', self::today()));
    }

    public function testItNamesTheRegionLevelThatIsUnknown(): void
    {
        $this->assertSame([Error::Province], NIK::errors('9973012501990001', self::today()));
        $this->assertSame([Error::City], NIK::errors('3299012501990001', self::today()));
        $this->assertSame([Error::District], NIK::errors('3273992501990001', self::today()));
    }

    public function testItReportsEveryProblemOfAWellFormedNumber(): void
    {
        $this->assertSame([Error::District, Error::BirthDate, Error::Serial], NIK::errors('3273993202990000', self::today()));
    }

    public function testItReportsAMalformedNumberWithoutThrowing(): void
    {
        $this->assertSame([Error::Length], NIK::errors('327301250199', self::today()));
        $this->assertSame([Error::NotNumeric], NIK::errors('32730125019900AB', self::today()));
        $this->assertSame([Error::NotNumeric], NIK::errors('', self::today()));
        $this->assertFalse(NIK::isValid('123', self::today()));
        $this->assertSame([Error::Length], NIK::errors('123'));
    }

    public function testSetThrowsOnAMalformedNumber(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('NIK must be exactly 16 digits');

        NIK::set('123456789012345');
    }

    public function testSetAcceptsAnIntegerAndTrimsSpaces(): void
    {
        $this->assertSame('3273012501990001', NIK::set(3273012501990001)->number);
        $this->assertSame('3273012501990001', NIK::set(' 3273012501990001 ')->number);
    }

    public function testANikFromBeforeARegionMovedStaysValid(): void
    {
        // Merauke was city 9101 in Papua until it moved to Papua Selatan as 9301 (2022).
        $nik = NIK::set('9101011501900001', self::today());

        $this->assertTrue($nik->validate());
        $this->assertSame('KABUPATEN MERAUKE', $nik->getCity());

        $region = $nik->getRegion();
        $this->assertNotNull($region);
        $this->assertFalse($region->province->retired);
        $this->assertTrue($region->city->retired);
        $this->assertSame('9301', $region->city->replacedBy);
        $this->assertSame('KABUPATEN MERAUKE', $region->city->successor()?->name);
        $this->assertSame('930101', $region->district->replacedBy);
        $this->assertSame([], $nik->getPostalCodes());
    }

    public function testItGivesTheAgeAndTheTimeToTheNextBirthday(): void
    {
        $nik = NIK::set('3273012501990001', self::today());

        $this->assertSame(['year' => 27, 'month' => 11, 'day' => 5], (array) $nik->getAge());
        $this->assertSame(['month' => 0, 'day' => 26], (array) $nik->getNextBirthday());
    }

    public function testALeapDayBirthdayFallsOnTheTwentyEighthInOtherYears(): void
    {
        $this->assertSame(['month' => 1, 'day' => 29], (array) NIK::set('3273012902000001', self::today())->getNextBirthday());
    }

    public function testABirthdayTodayIsAYearAway(): void
    {
        $this->assertSame(['month' => 12, 'day' => 0], (array) NIK::set('3273013012990001', self::today())->getNextBirthday());
    }

    public function testAnInvalidDateHasNoBirthFacts(): void
    {
        $nik = NIK::set('1672023202000001', self::today());

        $this->assertNull($nik->getBirthDate());
        $this->assertNull($nik->getBornDate());
        $this->assertNull($nik->getAge());
        $this->assertNull($nik->getNextBirthday());
        $this->assertSame(['valid' => false], (array) $nik->parse());
        $this->assertSame(['valid' => false], $nik->toArray());
    }

    public function testParseAndToArray(): void
    {
        $nik = NIK::set('3273016501990001', self::today());
        $array = $nik->toArray();

        $this->assertTrue($array['valid']);
        $this->assertSame('PEREMPUAN', $array['gender']);
        $this->assertSame(['date' => '25', 'month' => '01', 'year' => '1999', 'full' => '25-01-1999'], $array['born']);
        $this->assertSame(['year' => 27, 'month' => 11, 'day' => 5], $array['age']);
        $this->assertSame(['province' => 'JAWA BARAT', 'city' => 'KOTA BANDUNG', 'subDistrict' => 'SUKASARI'], $array['address']);
        $this->assertSame([
            'province' => ['code' => '32', 'name' => 'JAWA BARAT', 'retired' => false, 'replacedBy' => null, 'retiredAfter' => null],
            'city' => ['code' => '3273', 'name' => 'KOTA BANDUNG', 'retired' => false, 'replacedBy' => null, 'retiredAfter' => null],
            'district' => ['code' => '327301', 'name' => 'SUKASARI', 'retired' => false, 'replacedBy' => null, 'retiredAfter' => null],
        ], $array['region']);
        $this->assertSame($array, json_decode((string) json_encode($nik->parse()), true));
        $this->assertSame('3273-0165-0199-0001', $nik->getFormattedNumber());
    }

    public function testGenerateMakesValidNumbers(): void
    {
        for ($i = 0; 200 > $i; $i++) {
            $number = NIK::generate();

            $this->assertTrue(NIK::isValid($number), "$number: " . implode(', ', array_map(static fn (Error $e): string => $e->value, NIK::errors($number))));
        }
    }

    public function testGenerateHonoursItsArguments(): void
    {
        $number = NIK::generate(province: '32', gender: 'PEREMPUAN', birthDate: '250199');
        $nik = NIK::set($number);

        $this->assertStringStartsWith('32', $number);
        $this->assertSame('65', substr($number, 6, 2));
        $this->assertSame('PEREMPUAN', $nik->getGender());
        $this->assertSame('1999-01-25', $nik->getBirthDate()?->format('Y-m-d'));
        $this->assertStringStartsWith('327301', NIK::generate(subDistrict: '327301'));
    }

    public function testGenerateRejectsAnUnknownPrefixOrABadDate(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        NIK::generate(province: '99');
    }

    public function testGenerateRejectsABadBirthDate(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        NIK::generate(birthDate: '25-01-99');
    }

    public function testEveryErrorHasAMessage(): void
    {
        foreach (Error::cases() as $error) {
            $this->assertNotSame('', $error->message());
        }
    }
}
