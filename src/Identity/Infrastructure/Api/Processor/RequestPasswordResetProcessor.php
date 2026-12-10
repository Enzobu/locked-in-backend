<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\RequestPasswordReset\RequestPasswordReset;
use App\Identity\Domain\Enum\AccountType;
use App\Identity\Infrastructure\Api\Dto\AcceptedRequestOutput;
use App\Identity\Infrastructure\Api\Dto\AccountEmailInput;

/**
 * POST /api/password/forgot and /api/admin/password/forgot (the account type
 * comes from the operation's `account_type` extra property). Same answer
 * whatever the address (#63).
 *
 * @implements ProcessorInterface<AccountEmailInput, AcceptedRequestOutput>
 */
final class RequestPasswordResetProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly RequestPasswordReset $requestPasswordReset,
    ) {
    }

    /**
     * @param AccountEmailInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AcceptedRequestOutput
    {
        ($this->requestPasswordReset)((string) $data->email, AccountTypeOfOperation::get($operation));

        return new AcceptedRequestOutput('If this address has an account, an email has been sent to it with a link to choose a new password.');
    }
}
