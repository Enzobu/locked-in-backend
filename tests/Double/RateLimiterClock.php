<?php

namespace App\Tests\Double;

/**
 * Moves the clock of symfony/rate-limiter forward, to test that a blocked
 * client is let through again once the window is over.
 *
 * The rate limiter reads microtime() without a clock service: the functions
 * declared in rate-limiter-clock.php (loaded by tests/bootstrap.php, before
 * any limiter runs) shadow it in the limiter's namespaces and add this offset.
 */
final class RateLimiterClock
{
    public static float $offset = 0.0;

    public static function travel(int $seconds): void
    {
        self::$offset += $seconds;
    }

    public static function reset(): void
    {
        self::$offset = 0.0;
    }

    public static function now(): float
    {
        return \microtime(true) + self::$offset;
    }
}
