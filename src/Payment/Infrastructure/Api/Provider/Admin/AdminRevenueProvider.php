<?php

namespace App\Payment\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\Company;
use App\Identity\Application\AdminScope;
use App\Payment\Application\Invoicing\InvoicingSettings;
use App\Payment\Domain\Entity\PayoutAccount;
use App\Payment\Infrastructure\Api\Dto\Admin\AdminCompanyReference;
use App\Payment\Infrastructure\Api\Resource\Admin\AdminRevenueResource;
use App\Payment\Infrastructure\Doctrine\Repository\InvoiceRepository;
use App\Payment\Infrastructure\Doctrine\Repository\PayoutAccountRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use App\Shared\Domain\Time\Utc;

/**
 * GET /api/admin/revenue (#98): an operator only gets its company's row.
 *
 * @implements ProviderInterface<AdminRevenueResource>
 */
final class AdminRevenueProvider implements ProviderInterface
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly PayoutAccountRepository $accounts,
        private readonly EntityManagerInterface $em,
        private readonly AdminScope $scope,
        private readonly InvoicingSettings $settings,
    ) {
    }

    /**
     * @return list<AdminRevenueResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $timezone = $this->settings->timezone();
        $from = $this->date($context, 'from', $timezone) ?? new \DateTimeImmutable('first day of this month 00:00', $timezone);
        $to = $this->date($context, 'to', $timezone) ?? $from->modify('last day of this month');
        if ($to < $from) {
            throw new BadRequestHttpException('"to" must not be before "from".');
        }

        $scope = $this->scope->company();
        $companyId = $scope?->getId() ?? PaginatedCollection::intFilter($context, 'companyId');
        // Calendar days in the display time zone, queried as UTC instants (#85).
        $revenue = $this->invoices->revenueByCompany(Utc::of($from), Utc::of($to->modify('+1 day')), $companyId);

        $ids = array_keys($revenue);
        $accounts = $this->accounts->findByCompanyIds($ids);
        $companies = [];
        if ($ids !== []) {
            foreach ($this->em->getRepository(Company::class)->findBy(['id' => $ids]) as $company) {
                $companies[(int) $company->getId()] = $company;
            }
        }

        $rows = [];
        foreach ($revenue as $id => $row) {
            $company = $companies[$id] ?? null;
            if ($company === null) {
                continue;
            }
            $rows[] = AdminRevenueResource::fromRevenue(
                $row,
                AdminCompanyReference::fromEntity($company),
                ($accounts[$id] ?? null)?->getCommissionRateBasisPoints() ?? PayoutAccount::DEFAULT_COMMISSION_BASIS_POINTS,
                $from->format('Y-m-d'),
                $to->format('Y-m-d'),
            );
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function date(array $context, string $name, \DateTimeZone $timezone): ?\DateTimeImmutable
    {
        $value = PaginatedCollection::stringFilter($context, $name);
        if ($value === null) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new BadRequestHttpException(sprintf('"%s" must be a date, YYYY-MM-DD.', $name));
        }

        return $date;
    }
}
