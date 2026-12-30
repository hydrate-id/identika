<?php

declare(strict_types = 1);

namespace HydrateId\Identika\Tests;

use HydrateId\Identika\Base;
use HydrateId\Identika\Error;
use HydrateId\Identika\KK;
use HydrateId\Identika\Region;
use HydrateId\Identika\Regions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @small
 */
#[CoversClass(KK::class)]
#[CoversClass(Base::class)]
#[CoversClass(Region::class)]
#[CoversClass(Regions::class)]
final class KKTest extends TestCase
{
    public function testItValidatesTheRegion(): void
    {
        $kk = KK::set('3273011504150003', self::today());

        $this->assertTrue($kk->validate());
        $this->assertSame('KOTA BANDUNG', $kk->getCity());
        $this->assertSame([Error::District], KK::errors('3273991504150003', self::today()));
        $this->assertSame([Error::Province], KK::errors('9973011504150003', self::today()));
    }

    public function testItDoesNotCheckTheIssueDate(): void
    {
        $this->assertTrue(KK::isValid('3273019999999999', self::today()));
    }

    public function testSetThrowsOnAMalformedNumber(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('KK number must be exactly 16 digits');

        KK::set('32730115041500');
    }

    public function testItReportsAMalformedNumberWithoutThrowing(): void
    {
        $this->assertSame([Error::Length], KK::errors('32730115041500'));
        $this->assertSame([Error::NotNumeric], KK::errors('327301150415000X'));
    }

    public function testParseAndToArray(): void
    {
        $kk = KK::set('3273011504150003', self::today());

        $array = $kk->toArray();

        $this->assertSame(['province' => 'JAWA BARAT', 'city' => 'KOTA BANDUNG', 'subDistrict' => 'SUKASARI'], $array['address']);
        $this->assertSame($array, json_decode((string) json_encode($kk->parse()), true));
        $this->assertSame('3273-0115-0415-0003', $kk->getFormattedNumber());
        $this->assertSame('3273011504150003', $kk->getRawNumber());
        $this->assertSame(['valid' => false], (array) KK::set('9973011504150003')->parse());
        $this->assertSame(['valid' => false], KK::set('9973011504150003')->toArray());
    }

    public function testGenerateMakesValidNumbers(): void
    {
        for ($i = 0; 100 > $i; $i++) {
            $this->assertTrue(KK::isValid(KK::generate()));
        }

        $this->assertStringStartsWith('3273', KK::generate(city: '3273'));
    }
}
