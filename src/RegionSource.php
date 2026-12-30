<?php

declare(strict_types = 1);

namespace HydrateId\Identika;

/**
 * An extra place to look a region code up when the bundled data does not know it, such as an
 * application's own region table. Register one with Regions::extend().
 */
interface RegionSource
{
    /**
     * The name of the province (2 digits), city (4) or district (6) with this code, or null.
     */
    public function name(string $code): ?string;
}
