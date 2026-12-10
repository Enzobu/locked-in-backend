<?php

namespace App\Catalog\Infrastructure\Doctrine\Search;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Aggregated read of the locker bays (#94): per bay, the number of lockers,
 * how many are available, the price range, and the same per size. Plain SQL:
 * the aggregates, the distance and the filters run in the database, so a page
 * costs two queries (count, page) plus one for the sizes of the page, whatever
 * the number of lockers.
 *
 * The availability rules are not written here: the lockers holding a slot and
 * the unbookable statuses come from Booking through LockerAvailabilityInterface.
 * Only the duration bounds are expressed in SQL, as LockerBay::acceptsDuration().
 */
final class LockerBayCatalogQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * One page of bays, and the number of bays matching the search.
     *
     * @return array{0: list<array{id: int, totalLockers: int, availableLockers: int, minPriceCents: ?int, maxPriceCents: ?int, distanceKm: ?float}>, 1: int}
     */
    public function search(LockerBaySearch $search, int $offset, ?int $limit): array
    {
        $params = [];
        $types = [];
        $bookable = $this->bookable($search, $params, $types);
        $distance = $search->near !== null ? $this->distance($search->near, $params, $types) : 'NULL';

        $specification = $this->specificationFilter($search, $params, $types);
        $where = $this->bayFilters($search, $distance, $params, $types);

        $having = [];
        if (!$search->includeBaysWithoutLocker) {
            $having[] = 'COUNT(l.id) > 0';
        }
        if ($search->onlyAvailable) {
            $having[] = "SUM($bookable) > 0";
        }

        $grouped = <<<SQL
            SELECT b.id AS id,
                   COUNT(l.id) AS total_lockers,
                   COALESCE(SUM($bookable), 0) AS available_lockers,
                   MIN(l.price_cents) AS min_price_cents,
                   MAX(l.price_cents) AS max_price_cents,
                   $distance AS distance_km,
                   b.name AS name
            FROM locker_bay b
            INNER JOIN company c ON c.id = b.company_id
            LEFT JOIN (locker l INNER JOIN specification s ON s.id = l.specification_id$specification) ON l.locker_bay_id = b.id
            WHERE $where
            GROUP BY b.id, b.name, b.latitude, b.longitude
            SQL;
        if ($having !== []) {
            $grouped .= ' HAVING '.implode(' AND ', $having);
        }

        $total = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM ($grouped) matching", $params, $types);

        $order = $search->near !== null ? 'distance_km ASC, name ASC, id ASC' : 'name ASC, id ASC';
        $sql = "$grouped ORDER BY $order";
        if ($limit !== null) {
            $sql .= sprintf(' LIMIT %d OFFSET %d', $limit, $offset);
        }

        $rows = [];
        foreach ($this->connection->fetchAllAssociative($sql, $params, $types) as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'totalLockers' => (int) $row['total_lockers'],
                'availableLockers' => (int) $row['available_lockers'],
                'minPriceCents' => $row['min_price_cents'] !== null ? (int) $row['min_price_cents'] : null,
                'maxPriceCents' => $row['max_price_cents'] !== null ? (int) $row['max_price_cents'] : null,
                'distanceKm' => $row['distance_km'] !== null ? round((float) $row['distance_km'], 3) : null,
            ];
        }

        return [$rows, $total];
    }

    /**
     * The lockers of these bays grouped by size, smallest volume first.
     *
     * @param list<int> $lockerBayIds
     *
     * @return array<int, list<array{id: int, name: string, width: int, height: int, depth: int, material: string, rechargeable: bool, totalLockers: int, availableLockers: int, minPriceCents: int, maxPriceCents: int}>> keyed by bay id
     */
    public function sizes(LockerBaySearch $search, array $lockerBayIds): array
    {
        if ($lockerBayIds === []) {
            return [];
        }

        $params = ['lockerBayIds' => $lockerBayIds];
        $types = ['lockerBayIds' => ArrayParameterType::INTEGER];
        $bookable = $this->bookable($search, $params, $types);
        $specification = $this->specificationFilter($search, $params, $types);

        $sql = <<<SQL
            SELECT l.locker_bay_id AS locker_bay_id, s.id AS id, s.name AS name, s.width AS width,
                   s.height AS height, s.depth AS depth, s.material AS material, s.is_rechargeable AS rechargeable,
                   COUNT(l.id) AS total_lockers,
                   SUM($bookable) AS available_lockers,
                   MIN(l.price_cents) AS min_price_cents,
                   MAX(l.price_cents) AS max_price_cents
            FROM locker l
            INNER JOIN specification s ON s.id = l.specification_id$specification
            INNER JOIN locker_bay b ON b.id = l.locker_bay_id
            WHERE l.locker_bay_id IN (:lockerBayIds)
            GROUP BY l.locker_bay_id, s.id, s.name, s.width, s.height, s.depth, s.material, s.is_rechargeable
            ORDER BY s.width * s.height * s.depth ASC, s.id ASC
            SQL;

        $sizes = [];
        foreach ($this->connection->fetchAllAssociative($sql, $params, $types) as $row) {
            $sizes[(int) $row['locker_bay_id']][] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
                'depth' => (int) $row['depth'],
                'material' => (string) $row['material'],
                'rechargeable' => (bool) $row['rechargeable'],
                'totalLockers' => (int) $row['total_lockers'],
                'availableLockers' => (int) $row['available_lockers'],
                'minPriceCents' => (int) $row['min_price_cents'],
                'maxPriceCents' => (int) $row['max_price_cents'],
            ];
        }

        return $sizes;
    }

    /**
     * 1 when the locker "l" of the bay "b" can be booked over the window, else 0.
     *
     * @param array<string, mixed>                                    $params
     * @param array<string, int|string>                               $types
     */
    private function bookable(LockerBaySearch $search, array &$params, array &$types): string
    {
        $conditions = ['l.id IS NOT NULL'];

        if ($search->unbookableStatuses !== []) {
            $conditions[] = 'l.status NOT IN (:unbookableStatuses)';
            $params['unbookableStatuses'] = $search->unbookableStatuses;
            $types['unbookableStatuses'] = ArrayParameterType::STRING;
        }

        if ($search->heldLockerIds !== []) {
            $conditions[] = 'l.id NOT IN (:heldLockerIds)';
            $params['heldLockerIds'] = $search->heldLockerIds;
            $types['heldLockerIds'] = ArrayParameterType::INTEGER;
        }

        if ($search->durationMinutes !== null) {
            // LockerBay::acceptsDuration(): a null bound means no limit.
            $conditions[] = '(b.min_duration IS NULL OR b.min_duration <= :durationMinutes)';
            $conditions[] = '(b.max_duration IS NULL OR b.max_duration >= :durationMinutes)';
            $params['durationMinutes'] = $search->durationMinutes;
            $types['durationMinutes'] = ParameterType::INTEGER;
        }

        return 'CASE WHEN '.implode(' AND ', $conditions).' THEN 1 ELSE 0 END';
    }

    /**
     * Join conditions on the specification "s" of the locker "l".
     *
     * @param array<string, mixed>                                    $params
     * @param array<string, int|string>                               $types
     */
    private function specificationFilter(LockerBaySearch $search, array &$params, array &$types): string
    {
        $sql = '';

        if ($search->specificationId !== null) {
            $sql .= ' AND s.id = :specificationId';
            $params['specificationId'] = $search->specificationId;
            $types['specificationId'] = ParameterType::INTEGER;
        }

        if ($search->rechargeable !== null) {
            $sql .= ' AND s.is_rechargeable = :rechargeable';
            $params['rechargeable'] = $search->rechargeable;
            $types['rechargeable'] = ParameterType::BOOLEAN;
        }

        return $sql;
    }

    /**
     * @param array<string, mixed>                                    $params
     * @param array<string, int|string>                               $types
     */
    private function bayFilters(LockerBaySearch $search, string $distance, array &$params, array &$types): string
    {
        $conditions = ['1 = 1'];

        if ($search->lockerBayId !== null) {
            $conditions[] = 'b.id = :lockerBayId';
            $params['lockerBayId'] = $search->lockerBayId;
            $types['lockerBayId'] = ParameterType::INTEGER;
        }

        if ($search->text !== null) {
            // Case-insensitive through the column collation (utf8mb4_unicode_ci).
            $conditions[] = '(b.name LIKE :text OR c.name LIKE :text OR b.address_street LIKE :text'
                .' OR b.address_city LIKE :text OR b.address_postal_code LIKE :text)';
            $params['text'] = '%'.addcslashes($search->text, '%_\\').'%';
        }

        if ($search->city !== null) {
            $conditions[] = 'b.address_city = :city';
            $params['city'] = $search->city;
        }

        if ($search->near !== null) {
            $box = $search->near->boundingBox();
            $conditions[] = 'b.latitude BETWEEN :minLat AND :maxLat';
            $conditions[] = 'b.longitude BETWEEN :minLng AND :maxLng';
            $conditions[] = "$distance <= :radiusKm";
            foreach ($box as $name => $value) {
                $params[$name] = number_format($value, 7, '.', '');
            }
            $params['radiusKm'] = $search->near->radiusKm;
        }

        return implode(' AND ', $conditions);
    }

    /**
     * Great-circle distance in kilometres between the bay "b" and the point (haversine).
     *
     * @param array<string, mixed>                                    $params
     * @param array<string, int|string>                               $types
     */
    private function distance(GeoCircle $near, array &$params, array &$types): string
    {
        $params['originLat'] = $near->latitude;
        $params['originLng'] = $near->longitude;

        return sprintf(
            '(%F * 2 * ASIN(LEAST(1, SQRT(POW(SIN(RADIANS(b.latitude - :originLat) / 2), 2)'
            .' + COS(RADIANS(:originLat)) * COS(RADIANS(b.latitude)) * POW(SIN(RADIANS(b.longitude - :originLng) / 2), 2)))))',
            GeoCircle::EARTH_RADIUS_KM,
        );
    }
}
