<?php

declare(strict_types = 1);

namespace HydrateId\Identika\Tests;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected static function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-30');
    }
}
