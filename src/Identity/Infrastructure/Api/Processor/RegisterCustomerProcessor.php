<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\RegisterCustomer\RegisterCustomer;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Exception\InvalidLegalAcceptance;
use App\Identity\Infrastructure\Api\Dto\AcceptedRequestOutput;
use App\Identity\Infrastructure\Api\Dto\RegisterCustomerInput;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * POST /api/register. Always 202 with the same body, whether the address
 * already has an account or not (#62); no token: the account must first be
 * confirmed with the link sent by email. Rate limiting happens before
 * deserialization, see PublicEndpointRateLimitListener.
 *
 * @implements ProcessorInterface<RegisterCustomerInput, AcceptedRequestOutput>
 */
final class RegisterCustomerProcessor implements ProcessorInterface
{
    public const MESSAGE = 'Check your mailbox: an email has been sent to confirm your address.';

    public function __construct(
        private readonly RegisterCustomer $registerCustomer,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * @param RegisterCustomerInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AcceptedRequestOutput
    {
        $preferred = $this->requestStack->getCurrentRequest()?->getPreferredLanguage(Customer::LOCALES);
        try {
            ($this->registerCustomer)($data->toCommand($preferred ?? Customer::DEFAULT_LOCALE));
        } catch (InvalidLegalAcceptance $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return new AcceptedRequestOutput(self::MESSAGE);
    }
}
