<?php

namespace App\Identity\Domain\Enum;

/**
 * Legal documents a customer must accept (#92), each in its current version
 * (LegalDocumentCatalog).
 */
enum LegalDocument: string
{
    // Conditions générales d'utilisation (CGU).
    case TERMS_OF_SERVICE = 'terms_of_service';
    // Conditions générales de vente (CGV): prices, overtime, cancellation and refunds,
    // and the off-session charge of the overtime on the saved card.
    case TERMS_OF_SALE = 'terms_of_sale';
    // Politique de confidentialité (acknowledged rather than accepted).
    case PRIVACY_POLICY = 'privacy_policy';
}
