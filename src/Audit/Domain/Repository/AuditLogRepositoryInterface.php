<?php

declare(strict_types=1);

namespace App\Audit\Domain\Repository;

use App\Audit\Domain\Entity\AuditLogEntry;

interface AuditLogRepositoryInterface
{
    /**
     * Persists and flushes the entry alone.
     */
    public function add(AuditLogEntry $entry): void;
}
