<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

/**
 * Latitudes and longitudes are stored as DECIMAL(10,7) strings.
 */
final class Coordinates
{
    public static function format(?float $degrees): ?string
    {
        return $degrees !== null ? number_format($degrees, 7, '.', '') : null;
    }
}
