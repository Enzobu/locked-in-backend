<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\ResendEmailVerification\ResendEmailVerification;
use App\Identity\Infrastructure\Api\Dto\AcceptedRequestOutput;
use App\Identity\Infrastructure\Api\Dto\AccountEmailInput;

/**
 * POST /api/register/resend-verification: same answer whatever the address.
 *
 * @implements ProcessorInterface<AccountEmailInput, AcceptedRequestOutput>
 */
final class ResendEmailVerificationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ResendEmailVerification $resendEmailVerification,
    ) {
    }

    /**
     * @param AccountEmailInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AcceptedRequestOutput
    {
        ($this->resendEmailVerification)((string) $data->email);

        return new AcceptedRequestOutput('If this address has an account waiting for confirmation, a new link has been sent to it.');
    }
}
