<?php

namespace App\Identity\Domain\Exception;

/**
 * The versions accepted by the customer are not the ones in force: a document
 * is missing, unknown, or accepted in an outdated version (the app showed an
 * old text). Translated to HTTP 422.
 */
final class InvalidLegalAcceptance extends \DomainException
{
    /**
     * @param array<string, string> $expectedVersions current version of each document
     */
    public function __construct(
        string $message,
        public readonly array $expectedVersions,
    ) {
        parent::__construct($message);
    }
}
