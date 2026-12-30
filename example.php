<?php

declare(strict_types = 1);

require __DIR__ . '/vendor/autoload.php';

use HydrateId\Identika\Error;
use HydrateId\Identika\KK;
use HydrateId\Identika\NIK;
use HydrateId\Identika\Regions;

$source = Regions::source();
echo "Region data: laravolt/indonesia {$source['tag']}\n\n";

// A NIK from user input: never throws, tells why it is rejected.
foreach (['3273016501990001', '1672023202000001', '9101011501900001', '9973012501990001', '12345'] as $number) {
    $errors = NIK::errors($number);

    if ([] !== $errors) {
        echo "$number invalid: " . implode(' ', array_map(static fn (Error $error): string => $error->message(), $errors)) . "\n";

        continue;
    }

    $nik = NIK::set($number);
    $region = $nik->getRegion();
    $city = $region?->city;

    printf(
        "%s valid: %s, born %s, %s, %s%s\n",
        $number,
        $nik->getGender(),
        $nik->getBirthDate()?->format('Y-m-d'),
        $nik->getSubDistrict(),
        $nik->getCity(),
        null !== $city && $city->retired ? " (old code, now {$city->replacedBy} {$city->successor()?->name})" : '',
    );
}

$kk = KK::generate(city: '3273');
echo "\nGenerated KK $kk: " . (KK::isValid($kk) ? 'valid' : 'invalid') . ', ' . KK::set($kk)->getCity() . "\n";

$start = hrtime(true);

for ($i = 0; 10000 > $i; $i++) {
    NIK::isValid('3273016501990001');
}

printf("10,000 validations in %.1f ms\n", (hrtime(true) - $start) / 1e6);
