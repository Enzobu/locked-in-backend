<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /** Time zone of PHP: every date is computed in UTC (#85), see App\Shared\Domain\Time\Utc. */
    public const TIMEZONE = 'UTC';

    public function boot(): void
    {
        // Also set by date.timezone in the PHP configuration of the images:
        // this keeps a PHP without that setting (CLI on a host, another
        // image) from computing in the time zone of the machine.
        date_default_timezone_set(self::TIMEZONE);

        parent::boot();
    }
}
