<?php

namespace App\Payment\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Application\AdminScope;
use App\Payment\Infrastructure\Doctrine\Repository\InvoiceRepository;
use App\Payment\Infrastructure\Pdf\InvoicePdfResponse;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /api/admin/invoices/{id}/pdf: the PDF of a document in scope (404 otherwise).
 *
 * @implements ProviderInterface<Response>
 */
final class AdminInvoicePdfProvider implements ProviderInterface
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly AdminScope $scope,
        private readonly InvoicePdfResponse $pdf,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Response
    {
        $id = PaginatedCollection::id($uriVariables);
        $invoice = $id !== null ? $this->invoices->findOneForAdmin($id, $this->scope->company()) : null;

        return $this->pdf->create($invoice ?? throw new NotFoundHttpException('Not Found'));
    }
}
