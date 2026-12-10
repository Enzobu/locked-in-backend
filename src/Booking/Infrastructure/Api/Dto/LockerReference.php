<?php

namespace App\Booking\Infrastructure\Api\Dto;

/**
 * Reads a locker reference sent by a client: an IRI ("/api/lockers/12") or a bare id ("12").
 */
final class LockerReference
{
    public static function toId(?string $reference): ?int
    {
        if ($reference === null) {
            return null;
        }

        if (preg_match('#^(?:/api/lockers/)?([1-9]\d*)$#', trim($reference), $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }
}
