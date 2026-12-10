<?php

namespace App\Catalog\Infrastructure\Doctrine\Search;

/**
 * Search area: a point and a radius in kilometres (#94).
 */
final readonly class GeoCircle
{
    public const EARTH_RADIUS_KM = 6371.0;

    public function __construct(
        public float $latitude,
        public float $longitude,
        public float $radiusKm,
    ) {
    }

    /**
     * Latitude and longitude bounds of a box containing the circle, so the
     * query can use the (latitude, longitude) index before computing the exact
     * distance. Near the poles the longitude is not bounded.
     *
     * @return array{minLat: float, maxLat: float, minLng: float, maxLng: float}
     */
    public function boundingBox(): array
    {
        $latDelta = rad2deg($this->radiusKm / self::EARTH_RADIUS_KM);
        $cos = cos(deg2rad($this->latitude));
        $lngDelta = $cos > 0.01 ? min(180.0, $latDelta / $cos) : 180.0;

        return [
            'minLat' => max(-90.0, $this->latitude - $latDelta),
            'maxLat' => min(90.0, $this->latitude + $latDelta),
            'minLng' => max(-180.0, $this->longitude - $lngDelta),
            'maxLng' => min(180.0, $this->longitude + $lngDelta),
        ];
    }
}
