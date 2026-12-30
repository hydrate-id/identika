# Identika

[![CI](https://github.com/hydrate-id/identika/actions/workflows/ci.yml/badge.svg)](https://github.com/hydrate-id/identika/actions/workflows/ci.yml)
[![Sync laravolt](https://github.com/hydrate-id/identika/actions/workflows/sync-laravolt.yml/badge.svg)](https://github.com/hydrate-id/identika/actions/workflows/sync-laravolt.yml)
[![Packagist](https://img.shields.io/packagist/v/hydrate-id/identika.svg)](https://packagist.org/packages/hydrate-id/identika)
[![PHP](https://img.shields.io/packagist/dependency-v/hydrate-id/identika/php.svg)](https://packagist.org/packages/hydrate-id/identika)
[![License](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

Validate and parse Indonesian identity numbers: **NIK** (Nomor Induk Kependudukan, on the KTP) and
**KK** (Kartu Keluarga).

- Checks the whole number: 16 digits, a birth date that exists (29 February only in a leap year),
  a serial that is not `0000`, and a province, city and district (kecamatan) that exist.
- Accepts NIKs issued **before a region was split or moved**. A NIK never changes (PP 40/2019 art.
  30(2)), so a KTP from Kabupaten Merauke issued before 2022 still starts with `9101`, the code
  Merauke had in the province of Papua before it moved to Papua Selatan as `9301`. Identika knows
  both codes and tells you which one replaced the other.
- Region data from [laravolt/indonesia](https://github.com/laravolt/indonesia) (Kemendagri codes),
  rebuilt every week by GitHub Actions and released automatically.
- No runtime dependencies, no network, no database. PHP 8.2 or newer.

## Installation

```bash
composer require hydrate-id/identika
```

## Quick start

### Check user input

`NIK::errors()` and `NIK::isValid()` never throw, so they suit form input:

```php
use HydrateId\Identika\Error;
use HydrateId\Identika\NIK;

NIK::isValid('3273016501990001'); // true

NIK::errors('1672023202000001'); // [Error::BirthDate] (day 32)
NIK::errors('3273012501990000'); // [Error::Serial]
NIK::errors('9973012501990001'); // [Error::Province]
NIK::errors('12345');            // [Error::Length]

foreach (NIK::errors($input) as $error) {
    echo $error->value;     // "birth_date", a stable key for your own translations
    echo $error->message(); // "The birth date is not a real date."
}
```

| `Error`      | Value         | Meaning                                                 |
| ------------ | ------------- | ------------------------------------------------------- |
| `NotNumeric` | `not_numeric` | Something other than digits (spaces around are trimmed) |
| `Length`     | `length`      | Not 16 digits                                           |
| `Province`   | `province`    | Digits 1–2 are no province                              |
| `City`       | `city`        | Digits 1–4 are no city (kabupaten/kota)                 |
| `District`   | `district`    | Digits 1–6 are no district (kecamatan)                  |
| `BirthDate`  | `birth_date`  | Digits 7–12 are no real date (NIK only)                 |
| `Serial`     | `serial`      | Digits 13–16 are `0000` (NIK only)                      |

Only the first unknown region level is reported. A well-formed NIK can have a region error, a
birth date error and a serial error together.

### Read a NIK

```php
$nik = NIK::set('3273016501990001'); // throws InvalidArgumentException unless 16 digits

$nik->validate();      // true
$nik->getGender();     // "PEREMPUAN" (the day is 25 + 40)
$nik->getBirthDate();  // DateTimeImmutable 1999-01-25, or null when the date does not exist
$nik->getBornDate();   // {date: "25", month: "01", year: "1999", full: "25-01-1999"}
$nik->getAge();        // {year: 27, month: 11, day: 5}
$nik->getNextBirthday(); // {month: 0, day: 26}
$nik->getProvince();   // "JAWA BARAT"
$nik->getCity();       // "KOTA BANDUNG"
$nik->getSubDistrict(); // "SUKASARI"
$nik->getPostalCodes(); // ["40151", "40152", "40153", "40154"]
$nik->getPostalCode(); // "40151"
$nik->getUniqueCode(); // "0001"
$nik->getFormattedNumber(); // "3273-0165-0199-0001"

$nik->parse();   // everything above as an object, or {valid: false}
$nik->toArray(); // the same as an array, or ['valid' => false]
```

The two-digit year takes the latest century that does not put the birth date after today: `26`
read on 30 December 2026 is 2026 for a birth date up to that day, and 1926 for a later one. Pass a
date as the last argument of `set()`, `isValid()` or `errors()` to read a number as of another day.

### Numbers from before a region change

```php
$nik = NIK::set('9101011501900001');

$nik->validate(); // true
$nik->getCity();  // "KABUPATEN MERAUKE"

$city = $nik->getRegion()->city;
$city->code;          // "9101"
$city->retired;       // true: laravolt dropped this code
$city->retiredAfter;  // "v0.36": the last laravolt release that had it
$city->replacedBy;    // "9301"
$city->successor()->name; // "KABUPATEN MERAUKE", now under PAPUA SELATAN
```

`getRegion()` returns `{province, city, district}`, each a `Region` with `code`, `name`, `retired`,
`replacedBy` and `retiredAfter`, or `null` when a level is unknown. A retired district has no postal
codes; look them up on its successor.

### KK

```php
use HydrateId\Identika\KK;

KK::isValid('3273011504150003'); // true
KK::errors('3273991504150003');  // [Error::District]

$kk = KK::set('3273011504150003');
$kk->getCity();          // "KOTA BANDUNG"
$kk->getFormattedNumber(); // "3273-0115-0415-0003"
```

A KK is checked on its format and region only. Its digits 7–12 are the issue date, but older family
cards do not always follow that, so they are not checked.

### Generate test numbers

```php
NIK::generate();                                    // any current district, random sex and date
NIK::generate(province: '32', gender: 'PEREMPUAN', birthDate: '250199');
NIK::generate(subDistrict: '327301');
KK::generate(city: '3273');
```

Generated numbers always use current codes and pass `isValid()`. They are random and may belong to
a real person, so keep them out of anything public.

### Regions

```php
use HydrateId\Identika\Regions;

Regions::find('3273');            // Region KOTA BANDUNG
Regions::find('9101')->retired;   // true
Regions::postalCodes('327301');   // ["40151", ...]
Regions::districtCodes('3273');   // current district codes of Kota Bandung
Regions::source();                // ['repository' => ..., 'tag' => 'v0.46', 'commit' => ..., 'history' => [...]]
```

### Your own regions

When a region is missing from laravolt (a brand-new kecamatan, say), add a source. It is consulted
only for codes the bundled data does not know:

```php
use HydrateId\Identika\Regions;
use HydrateId\Identika\RegionSource;

Regions::extend(new class implements RegionSource {
    public function name(string $code): ?string
    {
        return MyRegions::nameOf($code); // province (2), city (4) or district (6) code
    }
});
```

## Laravel

Identika does not need Laravel. A validation rule is a few lines:

```php
namespace App\Rules;

use Closure;
use HydrateId\Identika\NIK;
use Illuminate\Contracts\Validation\ValidationRule;

class Nik implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (NIK::errors((string) $value) as $error) {
            $fail(__('validation.nik.' . $error->value)); // or $error->message()
        }
    }
}
```

If the app seeded laravolt's tables (`indonesia_districts` and friends) with regions you added
yourself, `Regions::extend()` can read them, in a service provider's `boot()`.

## What a valid number means

`validate()` says the number can exist: its region, date and serial are possible. It cannot say the
number was issued, or that it belongs to the person typing it. Only Dukcapil can confirm that.

## Where the region data comes from

`src/RegionData.php` is generated from [laravolt/indonesia](https://github.com/laravolt/indonesia),
a maintained, community-kept list of Kemendagri region codes. Identika does **not** require the
laravolt package: it reads laravolt's git repository at build time, so your app gets the data
without Laravel or any other dependency.

- **Current regions** come from the newest laravolt release.
- **Retired codes** come from every older laravolt release that uses Kemendagri codes (v0.30,
  March 2021, onwards; earlier releases used BPS district codes and are skipped). A code that any of
  them had and the newest one lacks stays valid, with the release that last had it and, when the
  same name sits under the same or the new parent, the code that replaced it.
- **A reused code shows its current name.** When Kemendagri gives a code to another district, a
  NIK with that code stays valid but reads as the district that holds the code now.
- **Nothing is ever dropped.** A build keeps every code the previous `RegionData.php` knew, even if
  laravolt rewrote its history.

### How it stays up to date

The [Sync laravolt](.github/workflows/sync-laravolt.yml) workflow runs every Monday:

1. Clones laravolt and rebuilds `src/RegionData.php` from its newest tag.
2. Stops when nothing changed.
3. Otherwise adds the next patch version to [CHANGELOG.md](CHANGELOG.md) (the laravolt release and
   how many regions are new, retired and renamed) and opens a pull request listing each of them.
4. Runs the full [CI](.github/workflows/ci.yml) on it: tests on PHP 8.2–8.5, code style, PHPStan at
   max level, and a rebuild that must match the committed file byte for byte.
5. When everything is green, merges it and releases that version (`v3.0.1`, `v3.0.2`, ...), which
   Packagist picks up.

`composer update hydrate-id/identika` brings the new data; `^3.0` accepts every such release.

### When laravolt changes

Identika reads only three CSV files from laravolt (`provinces.csv`, `cities.csv`, `districts.csv`,
plus `villages/*.csv` for postal codes), never its PHP code. A change to laravolt's classes, models
or Laravel support therefore does not affect it.

If the files themselves change shape (moved, new column order, codes of another length, a city with
no province, far fewer rows), `scripts/build-regions.php` stops with the file and line it could not
read. The workflow then makes no pull request and no release, and opens an issue titled
"Laravolt sync failed". Your installed version keeps working with the last good data until the
script is adjusted.

### Building the data yourself

```bash
git clone --filter=blob:none --no-checkout https://github.com/laravolt/indonesia.git /tmp/laravolt
php scripts/build-regions.php --laravolt=/tmp/laravolt            # newest tag
php scripts/build-regions.php --laravolt=/tmp/laravolt --tag=v0.46
php scripts/build-regions.php --laravolt=/tmp/laravolt --check    # verify the committed file
```

Never edit `src/RegionData.php` by hand; CI rejects a file that does not match laravolt.

## Upgrading from 2.x (`korfra/identika`)

The package moved to the `hydrate-id` organisation:

```bash
composer remove korfra/identika
composer require hydrate-id/identika:^3.0
```

- Namespace `Korfra\Identika` → `HydrateId\Identika`.
- `validate()` now also rejects a birth date that does not exist and serial `0000`. In 2.x,
  `1672023202000001` (day 32) passed.
- A year equal to the current one is read as this century (2.x read `26` in 2026 as 1926).
- `src/assets/wilayah.json` and the `$wilayahPath` constructor argument are gone; use
  `Regions::extend()` for extra regions.
- `getValidationErrors()` returns `Error` enum cases instead of strings; call `->message()` for text.
- `getBornDate()`, `getAge()` and `getNextBirthday()` return `null` for a date that does not exist.
- `getPostalCode()` is the first of `getPostalCodes()`; postal codes now come from laravolt's
  villages.
- Region names follow laravolt (for example `KABUPATEN ACEH SELATAN`).
- PHP 8.2 is enough (2.x needed 8.4).

## Development

```bash
composer install
composer ci   # validate, lint, code style, PHPStan, tests, example
```

## License

MIT, see [LICENSE](LICENSE). Region data © the
[laravolt/indonesia](https://github.com/laravolt/indonesia) contributors (MIT), from Kemendagri
publications.
