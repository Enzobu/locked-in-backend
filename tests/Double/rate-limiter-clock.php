<?php

// See App\Tests\Double\RateLimiterClock. Loaded by tests/bootstrap.php.

namespace Symfony\Component\RateLimiter\Policy {
    use App\Tests\Double\RateLimiterClock;

    function microtime(bool $asFloat = false): float|string
    {
        return $asFloat ? RateLimiterClock::now() : \microtime(false);
    }
}

namespace Symfony\Component\RateLimiter {
    use App\Tests\Double\RateLimiterClock;

    function microtime(bool $asFloat = false): float|string
    {
        return $asFloat ? RateLimiterClock::now() : \microtime(false);
    }
}
