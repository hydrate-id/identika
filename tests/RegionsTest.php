<?php

declare(strict_types = 1);

namespace HydrateId\Identika\Tests;

use HydrateId\Identika\NIK;
use HydrateId\Identika\Region;
use HydrateId\Identika\RegionData;
use HydrateId\Identika\Regions;
use HydrateId\Identika\RegionSource;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Guards the generated data: it runs on every laravolt sync before the release goes out.
 *
 * @small
 */
#[CoversClass(Regions::class)]
#[CoversClass(Region::class)]
#[CoversClass(NIK::class)]
final class RegionsTest extends TestCase
{
    protected function tearDown(): void
    {
        Regions::flushSources();
    }

    public function testTheSourceIsARecordedLaravoltRelease(): void
    {
        $source = Regions::source();

        $this->assertSame('https://github.com/laravolt/indonesia', $source['repository']);
        $this->assertMatchesRegularExpression('/^v\d+\.\d+(\.\d+)?$/', $source['tag']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $source['commit']);
        $this->assertContains('v0.30', $source['history']);
    }

    public function testTheDataIsComplete(): void
    {
        $data = self::data();

        $this->assertGreaterThanOrEqual(38, count($data['provinces']));
        $this->assertGreaterThanOrEqual(514, count($data['cities']));
        $this->assertGreaterThanOrEqual(7285, count($data['districts']));
        $this->assertGreaterThanOrEqual(620, count($data['retired']));
        $this->assertGreaterThanOrEqual(7000, count($data['postal_codes']));
    }

    public function testEveryRegionHasANameAndAKnownParent(): void
    {
        $data = self::data();

        foreach (['provinces' => 2, 'cities' => 4, 'districts' => 6] as $level => $length) {
            foreach ($data[$level] as $code => $name) {
                $code = (string) $code;
                $this->assertSame($length, strlen($code), $code);
                $this->assertNotSame('', trim($name), $code);

                if (2 < $length) {
                    $this->assertNotNull(Regions::find(substr($code, 0, $length - 2)), "$code has no parent");
                }
            }
        }
    }

    public function testEveryRetiredCodeIsRetiredAndPointsAtACurrentSuccessor(): void
    {
        $data = self::data();

        foreach ($data['retired'] as $code => [$name, $until, $replacedBy]) {
            $code = (string) $code;
            $level = [2 => 'provinces', 4 => 'cities', 6 => 'districts'][strlen($code)] ?? null;

            $this->assertNotNull($level, $code);
            $this->assertArrayNotHasKey($code, $data[$level], "$code is both current and retired");
            $this->assertContains($until, $data['source']['history'], $code);
            $this->assertNotSame('', $name);
            $this->assertNotNull(Regions::find(substr($code, 0, 2)), "$code has no province");

            if (null !== $replacedBy) {
                $this->assertArrayHasKey($replacedBy, $data[$level], "$code points at $replacedBy, which is not current");
            }
        }
    }

    public function testPostalCodesBelongToCurrentDistricts(): void
    {
        $data = self::data();

        foreach ($data['postal_codes'] as $district => $codes) {
            $this->assertArrayHasKey((string) $district, $data['districts']);
            $this->assertNotSame([], $codes);

            foreach ($codes as $code) {
                $this->assertMatchesRegularExpression('/^\d{5}$/', $code);
            }
        }
    }

    public function testFindKnowsCurrentAndRetiredCodes(): void
    {
        $this->assertSame((array) new Region('32', 'JAWA BARAT'), (array) Regions::find('32'));
        $this->assertSame((array) new Region('9101', 'KABUPATEN MERAUKE', true, '9301', Regions::find('9101')?->retiredAfter), (array) Regions::find('9101'));
        $this->assertNull(Regions::find('99'));
        $this->assertNull(Regions::find('327'));
        $this->assertNull(Regions::find('32a1'));
        $this->assertNull(Regions::find('32')?->successor());
    }

    public function testDistrictCodesCanBeFilteredByPrefix(): void
    {
        $this->assertContains('327301', Regions::districtCodes('3273'));
        $this->assertSame([], Regions::districtCodes('99'));
        $this->assertGreaterThanOrEqual(7285, count(Regions::districtCodes()));
    }

    public function testAnExtraSourceFillsTheGaps(): void
    {
        $this->assertFalse(NIK::isValid('3273992501990001', self::today()));

        Regions::extend(new class() implements RegionSource {
            public function name(string $code): ?string
            {
                return '327399' === $code ? 'KECAMATAN BARU' : null;
            }
        });

        $this->assertTrue(NIK::isValid('3273992501990001', self::today()));
        $this->assertSame('KECAMATAN BARU', NIK::set('3273992501990001')->getSubDistrict());
        $this->assertSame('SUKASARI', Regions::find('327301')?->name);
    }

    /**
     * @return array{
     *     source: array{repository: string, tag: string, commit: string, history: list<string>},
     *     provinces: array<int|string, string>,
     *     cities: array<int|string, string>,
     *     districts: array<int|string, string>,
     *     postal_codes: array<int|string, list<string>>,
     *     retired: array<int|string, array{0: string, 1: string, 2: string|null}>
     * }
     */
    private static function data(): array
    {
        return [
            'source' => RegionData::SOURCE,
            'provinces' => RegionData::PROVINCES,
            'cities' => RegionData::CITIES,
            'districts' => RegionData::DISTRICTS,
            'postal_codes' => RegionData::POSTAL_CODES,
            'retired' => RegionData::RETIRED,
        ];
    }
}
