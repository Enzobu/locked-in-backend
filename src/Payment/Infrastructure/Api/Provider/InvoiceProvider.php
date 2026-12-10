<?php

namespace App\Payment\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Infrastructure\Api\Resource\InvoiceResource;
use App\Payment\Infrastructure\Doctrine\Repository\InvoiceRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * GET /api/invoices and /api/invoices/{id}: the authenticated customer's
 * documents only (another customer's document is not found, 404).
 *
 * @implements ProviderInterface<InvoiceResource>
 */
final class InvoiceProvider implements ProviderInterface
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly Security $security,
        private readonly PaginatedCollection $paginatedCollection,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @return InvoiceResource|iterable<InvoiceResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $customer = $this->security->getUser();
        if (!$customer instanceof Customer) {
            return $operation instanceof CollectionOperationInterface ? [] : null;
        }

        $map = fn (Invoice $invoice): InvoiceResource => InvoiceResource::fromEntity(
            $invoice,
            $this->urls->generate('api_invoices_pdf', ['id' => $invoice->getId()]),
        );

        if ($operation instanceof CollectionOperationInterface) {
            $reservationId = PaginatedCollection::intFilter($context, 'reservationId');

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->invoices->paginateOwnedBy($customer, $reservationId, $offset, $limit),
                $map,
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $invoice = $id !== null ? $this->invoices->findOneOwnedBy($id, $customer) : null;

        return $invoice !== null ? $map($invoice) : null;
    }
}
