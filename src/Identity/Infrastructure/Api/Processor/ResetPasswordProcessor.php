<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\ResetPassword\ResetPassword;
use App\Identity\Domain\Exception\InvalidAccountToken;
use App\Identity\Infrastructure\Api\Dto\ResetPasswordInput;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * POST /api/password/reset and /api/admin/password/reset.
 *
 * @implements ProcessorInterface<ResetPasswordInput, null>
 */
final class ResetPasswordProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ResetPassword $resetPassword,
    ) {
    }

    /**
     * @param ResetPasswordInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        try {
            ($this->resetPassword)($data->toCommand(AccountTypeOfOperation::get($operation)));
        } catch (InvalidAccountToken $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        return null;
    }
}
