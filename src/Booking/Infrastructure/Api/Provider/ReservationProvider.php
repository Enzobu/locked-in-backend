<?php

namespace App\Booking\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Resource\ReservationResource;
use App\Booking\Infrastructure\Doctrine\Repository\ReservationRepository;

/**
 * GET /api/reservations/{id}: only the authenticated customer's own
 * reservations exist for them (404 otherwise).
 *
 * @implements ProviderInterface<ReservationResource>
 */
final class ReservationProvider implements ProviderInterface
{
    public function __construct(
        private readonly ReservationRepository $reservations,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?ReservationResource
    {
        $customer = $this->currentCustomer->find();
        $id = self::id($uriVariables);
        if ($customer === null || $id === null) {
            return null;
        }

        $reservation = $this->reservations->findOneOwnedBy($id, $customer);

        return $reservation !== null ? ReservationResource::fromEntity($reservation) : null;
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    public static function id(array $uriVariables): ?int
    {
        $id = $uriVariables['id'] ?? null;
        if (is_string($id) && ctype_digit($id)) {
            $id = (int) $id;
        }

        return is_int($id) && $id > 0 ? $id : null;
    }
}
