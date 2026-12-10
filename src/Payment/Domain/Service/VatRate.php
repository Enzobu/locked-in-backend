<?php

namespace App\Payment\Domain\Service;

/**
 * VAT rates of the platform's sales (#91), in basis points (2000 = 20 %).
 *
 * Locker rental is a service taxed at the French standard rate (art. 278 of
 * the Code général des impôts). The rate in force is copied on each invoice
 * when it is issued: changing it here never alters a document already issued.
 */
final class VatRate
{
    public const LOCKER_RENTAL = 2000;

    private function __construct()
    {
    }
}
