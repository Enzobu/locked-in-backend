<?php

namespace App\Payment\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Infrastructure\Doctrine\Repository\InvoiceRepository;
use App\Payment\Infrastructure\Pdf\InvoicePdfResponse;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /api/invoices/{id}/pdf: the PDF of one of the authenticated customer's
 * documents (404 for anyone else's). API Platform sends the response as is.
 *
 * @implements ProviderInterface<Response>
 */
final class InvoicePdfProvider implements ProviderInterface
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly Security $security,
        private readonly InvoicePdfResponse $pdf,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Response
    {
        $customer = $this->security->getUser();
        $id = PaginatedCollection::id($uriVariables);
        $invoice = $customer instanceof Customer && $id !== null ? $this->invoices->findOneOwnedBy($id, $customer) : null;

        return $this->pdf->create($invoice ?? throw new NotFoundHttpException('Not Found'));
    }
}
