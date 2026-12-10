<?php

namespace App\Booking\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Booking\Infrastructure\Api\CurrentCustomer;
use App\Booking\Infrastructure\Api\Resource\ReservationResource;
use App\Booking\Infrastructure\Doctrine\Repository\ReservationRepository;

/**
 * GET /api/reservations: the authenticated customer's reservations, most
 * recent first, with the locker embedded. Paginated with the operation's
 * settings (page, itemsPerPage).
 *
 * @implements ProviderInterface<ReservationResource>
 */
final class ReservationCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly ReservationRepository $reservations,
        private readonly CurrentCustomer $currentCustomer,
        private readonly Pagination $pagination,
    ) {
    }

    /**
     * @return TraversablePaginator<ReservationResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): TraversablePaginator
    {
        [$page, $offset, $limit] = $this->pagination->getPagination($operation, $context);

        $customer = $this->currentCustomer->find();
        if ($customer === null) {
            return new TraversablePaginator(new \ArrayIterator([]), $page, $limit, 0);
        }

        $paginator = $this->reservations->paginateOwnedBy($customer, $offset, $limit);

        $items = [];
        foreach ($paginator as $reservation) {
            $items[] = ReservationResource::fromEntity($reservation);
        }

        return new TraversablePaginator(new \ArrayIterator($items), $page, $limit, \count($paginator));
    }
}
