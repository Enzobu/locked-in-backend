<?php

namespace App\Payment\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\AdminScope;
use App\Payment\Application\ResendInvoice\ResendInvoice;
use App\Payment\Domain\Exception\InvoiceRecipientUnavailable;
use App\Payment\Infrastructure\Api\Provider\Admin\AdminInvoiceProvider;
use App\Payment\Infrastructure\Api\Resource\Admin\AdminInvoiceResource;
use App\Payment\Infrastructure\Doctrine\Repository\InvoiceRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/admin/invoices/{id}/send (#91): emails a document in scope to its
 * customer again. No body.
 *
 * @implements ProcessorInterface<null, AdminInvoiceResource>
 */
final class ResendInvoiceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly AdminScope $scope,
        private readonly ResendInvoice $resendInvoice,
        private readonly AdminInvoiceProvider $provider,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminInvoiceResource
    {
        $id = PaginatedCollection::id($uriVariables);
        $invoice = $id !== null ? $this->invoices->findOneForAdmin($id, $this->scope->company()) : null;
        if ($invoice === null) {
            throw new NotFoundHttpException('Not Found');
        }

        try {
            ($this->resendInvoice)($invoice);
        } catch (InvoiceRecipientUnavailable $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }

        return $this->provider->resource($invoice);
    }
}
