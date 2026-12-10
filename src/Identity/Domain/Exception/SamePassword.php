<?php

namespace App\Identity\Domain\Exception;

final class SamePassword extends \DomainException
{
    public function __construct()
    {
        parent::__construct('New password must be different from the current one.');
    }
}
