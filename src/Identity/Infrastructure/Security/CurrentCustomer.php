<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\Entity\Customer;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * The customer authenticated by the API firewall (JWT). Never parse the token by hand.
 */
final class CurrentCustomer
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    /**
     * @throws UnauthorizedHttpException when the caller is not an authenticated customer
     */
    public function get(): Customer
    {
        $user = $this->security->getUser();

        if (!$user instanceof Customer) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized.');
        }

        return $user;
    }
}
