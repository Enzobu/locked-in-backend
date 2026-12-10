<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Booking\Application\ApplyIncidentFallback\ApplyIncidentFallbackCommand;
use App\Identity\Domain\Entity\Customer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * POST /api/incidents/{id}/fallback (#99).
 */
final class IncidentFallbackInput
{
    // reassign: move to another free locker of the bay; refund: cancel with a full refund.
    #[Assert\NotBlank]
    #[Assert\Choice(choices: ApplyIncidentFallbackCommand::ACTIONS)]
    public ?string $action = null;

    public function toCommand(int $incidentId, Customer $customer): ApplyIncidentFallbackCommand
    {
        return new ApplyIncidentFallbackCommand($incidentId, $customer, (string) $this->action);
    }
}
