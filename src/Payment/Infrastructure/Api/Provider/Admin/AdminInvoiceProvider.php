<?php

namespace App\Payment\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Application\AdminScope;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Enum\InvoiceType;
use App\Payment\Infrastructure\Api\Resource\Admin\AdminInvoiceResource;
use App\Payment\Infrastructure\Doctrine\Repository\InvoiceRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Reads the documents of the reservations made on the lockers inside the
 * user's scope (#61, #91).
 *
 * @implements ProviderInterface<AdminInvoiceResource>
 */
final class AdminInvoiceProvider implements ProviderInterface
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @return AdminInvoiceResource|iterable<AdminInvoiceResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();

        if ($operation instanceof CollectionOperationInterface) {
            $companyId = PaginatedCollection::intFilter($context, 'companyId');
            $reservationId = PaginatedCollection::intFilter($context, 'reservationId');
            $type = InvoiceType::tryFrom((string) PaginatedCollection::stringFilter($context, 'type'));

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->invoices->paginateForAdmin($company, $companyId, $reservationId, $type, $offset, $limit),
                $this->resource(...),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $invoice = $id !== null ? $this->invoices->findOneForAdmin($id, $company) : null;

        return $invoice !== null ? $this->resource($invoice) : null;
    }

    public function resource(Invoice $invoice): AdminInvoiceResource
    {
        return AdminInvoiceResource::fromEntity($invoice, $this->urls->generate('api_admin_invoices_pdf', ['id' => $invoice->getId()]));
    }
}
