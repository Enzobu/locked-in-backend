<?php

namespace App\Booking\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\ReservationAvailabilityChecker;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<Reservation, Reservation>
 */
final class ReservationPostProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persistProcessor,
        private readonly Security $security,
        private readonly ReservationAvailabilityChecker $availabilityChecker,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param Reservation $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof Reservation) {
            return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
        }

        // The API firewall has already authenticated the JWT and loaded the customer.
        $customer = $this->security->getUser();

        if (!$customer instanceof Customer || $customer->isDeleted()) {
            throw new UnauthorizedHttpException('Bearer', 'Authenticated customer not found or disabled.');
        }

        $data->setCustomer($customer);

        $locker = $data->getLocker();
        if (!$locker instanceof Locker) {
            throw new UnprocessableEntityHttpException('locker is required.');
        }

        // A reservation always starts its life as PENDING; clients cannot self-assign another status.
        $data->setStatus(ReservationStatus::PENDING);

        // Lock the locker row + validate availability + persist atomically so two
        // concurrent requests cannot both book an overlapping slot.
        return $this->entityManager->wrapInTransaction(function () use ($data, $locker, $operation, $uriVariables, $context) {
            $this->availabilityChecker->lockLocker($locker);
            $this->availabilityChecker->assertBookable($locker, $data->getStartsAt(), $data->getEndsAt());

            return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
        });
    }
}
