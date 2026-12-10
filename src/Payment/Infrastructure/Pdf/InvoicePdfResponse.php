<?php

namespace App\Payment\Infrastructure\Pdf;

use App\Payment\Domain\Entity\Invoice;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * HTTP response carrying the PDF of a document (#91), downloaded as
 * "<number>.pdf". Private and not cached: it holds personal data.
 */
final class InvoicePdfResponse
{
    public function __construct(
        private readonly InvoicePdfRenderer $renderer,
    ) {
    }

    public function create(Invoice $invoice): Response
    {
        $response = new Response($this->renderer->render($invoice), Response::HTTP_OK, ['Content-Type' => 'application/pdf']);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->renderer->filename($invoice)));
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
