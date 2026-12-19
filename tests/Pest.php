<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use UAMSWeb\Aether\WordPressMigrationRedirects\Tests\TestCase;

pest()->extend(TestCase::class)->in('Integration');

require_once __DIR__.'/Support/MigrationRedirects.php';

/**
 * Narrow a value to an instance of a class, failing by name when it is not one.
 *
 * @template T of object
 *
 * @param  class-string<T>  $expected  The class the value must be an instance of
 * @param  mixed  $value  The value to narrow
 * @param  string  $subject  What the value is, for the failure message
 * @return T
 */
function mustBe(string $expected, mixed $value, string $subject): object
{
    if (! $value instanceof $expected) {
        throw new RuntimeException(sprintf('Expected %s to be a %s, got %s.', $subject, $expected, get_debug_type($value)));
    }

    return $value;
}

/**
 * Narrow a value to a string, failing by name when it is not one.
 *
 * @param  mixed  $value  The value to narrow
 * @param  string  $subject  What the value is, for the failure message
 */
function mustBeString(mixed $value, string $subject): string
{
    if (! is_string($value)) {
        throw new RuntimeException(sprintf('Expected %s to be a string, got %s.', $subject, get_debug_type($value)));
    }

    return $value;
}
