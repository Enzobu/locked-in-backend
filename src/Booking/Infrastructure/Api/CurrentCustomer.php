<?php

namespace App\Booking\Infrastructure\Api;

use App\Identity\Domain\Entity\Customer;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * The customer authenticated by the API firewall (JWT).
 */
final class CurrentCustomer
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function find(): ?Customer
    {
        $user = $this->security->getUser();

        return $user instanceof Customer && !$user->isDeleted() ? $user : null;
    }

    /**
     * @throws UnauthorizedHttpException
     */
    public function get(): Customer
    {
        return $this->find() ?? throw new UnauthorizedHttpException('Bearer', 'Authenticated customer not found or disabled.');
    }
}
