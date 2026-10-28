<?php

declare(strict_types = 1);

namespace PowerVending\LaravelApiQueryBuilder\Tests\Fixtures\Concerns;

/**
 * Lets a fixture prove that a method was never called.
 */
trait RecordsCalls
{
    /** @var array<int, string> */
    public static array $calls = [];

    protected static function recordCall(string $method): void
    {
        static::$calls[] = $method;
    }
}
