<?php

namespace App\Payment\Infrastructure\Doctrine\Repository;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Company;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Entity\Invoice;
use App\Payment\Domain\Enum\InvoiceType;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Repository\InvoiceRepositoryInterface;
use App\Payment\Domain\Service\CompanyRevenue;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use App\Shared\Domain\Time\Utc;

/**
 * Doctrine persistence of the invoices and credit notes (#91), and the read
 * queries of the customer and admin APIs.
 */
final class InvoiceRepository implements InvoiceRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function findById(int $id): ?Invoice
    {
        return $this->em->find(Invoice::class, $id);
    }

    public function lockReservation(Reservation $reservation): void
    {
        $connection = $this->em->getConnection();
        if (!$connection->isTransactionActive()) {
            throw new \LogicException('Documents are issued inside a transaction.');
        }

        $connection->executeQuery('SELECT id FROM reservation WHERE id = ? FOR UPDATE', [(int) $reservation->getId()], [Types::INTEGER]);
    }

    public function findByReservation(Reservation $reservation): array
    {
        /** @var list<Invoice> $documents */
        $documents = $this->em->createQueryBuilder()
            ->select('i')
            ->from(Invoice::class, 'i')
            ->andWhere('i.reservation = :reservation')
            ->setParameter('reservation', $reservation)
            ->orderBy('i.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $documents;
    }

    /**
     * Creates the series row if needed, then increments it. The UPDATE takes a
     * row lock held until the commit: a concurrent issue waits for it.
     * LAST_INSERT_ID(expr) returns the incremented value to this connection.
     */
    public function nextNumber(string $series): int
    {
        $connection = $this->em->getConnection();
        if (!$connection->isTransactionActive()) {
            throw new \LogicException('A document number is taken inside a transaction.');
        }

        $connection->executeStatement('INSERT IGNORE INTO invoice_sequence (series, last_number) VALUES (?, 0)', [$series]);
        $connection->executeStatement('UPDATE invoice_sequence SET last_number = LAST_INSERT_ID(last_number + 1) WHERE series = ?', [$series]);

        return (int) $connection->fetchOne('SELECT LAST_INSERT_ID()');
    }

    public function findNotEmailed(\DateTimeImmutable $issuedBefore, int $limit = 100): array
    {
        /** @var list<Invoice> $documents */
        $documents = $this->em->createQueryBuilder()
            ->select('i', 'c')
            ->from(Invoice::class, 'i')
            ->innerJoin('i.customer', 'c')
            ->andWhere('i.emailedAt IS NULL')
            ->andWhere('i.issuedAt <= :before')
            ->andWhere('c.anonymizedAt IS NULL')
            ->setParameter('before', $issuedBefore)
            ->orderBy('i.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $documents;
    }

    public function findInvoiceableReservationIds(\DateTimeImmutable $updatedSince, int $afterId = 0, int $limit = 100): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->em->createQueryBuilder()
            ->select('r.id')
            ->from(Reservation::class, 'r')
            ->andWhere('r.updatedAt >= :since')
            ->andWhere('r.id > :afterId')
            ->andWhere('r.paymentStatus = :succeeded OR r.overtimePaymentStatus = :succeeded OR r.refundStatus = :refunded')
            ->setParameter('since', $updatedSince)
            ->setParameter('afterId', $afterId)
            ->setParameter('succeeded', PaymentStatus::SUCCEEDED)
            ->setParameter('refunded', RefundStatus::SUCCEEDED)
            ->orderBy('r.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }

    public function revenueByCompany(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $companyId = null): array
    {
        $sql = <<<'SQL'
            SELECT company_id, MIN(currency) AS currency,
                   SUM(type = :invoice) AS invoices, SUM(type = :creditNote) AS credit_notes,
                   SUM(IF(type = :invoice, amount_excluding_tax_cents, 0)) AS sales_ht,
                   SUM(IF(type = :invoice, vat_amount_cents, 0)) AS sales_vat,
                   SUM(IF(type = :invoice, amount_including_tax_cents, 0)) AS sales_ttc,
                   SUM(IF(type = :creditNote, amount_excluding_tax_cents, 0)) AS refunds_ht,
                   SUM(IF(type = :creditNote, vat_amount_cents, 0)) AS refunds_vat,
                   SUM(IF(type = :creditNote, amount_including_tax_cents, 0)) AS refunds_ttc
            FROM invoice
            WHERE issued_at >= :from AND issued_at < :to
            SQL;
        $parameters = [
            'invoice' => InvoiceType::INVOICE->value,
            'creditNote' => InvoiceType::CREDIT_NOTE->value,
            // The columns hold UTC (#85).
            'from' => Utc::of($from)->format('Y-m-d H:i:s'),
            'to' => Utc::of($to)->format('Y-m-d H:i:s'),
        ];
        if ($companyId !== null) {
            $sql .= ' AND company_id = :companyId';
            $parameters['companyId'] = $companyId;
        }
        $sql .= ' GROUP BY company_id ORDER BY company_id';

        $revenue = [];
        foreach ($this->em->getConnection()->fetchAllAssociative($sql, $parameters) as $row) {
            $id = (int) $row['company_id'];
            $revenue[$id] = new CompanyRevenue(
                $id,
                (string) $row['currency'],
                (int) $row['invoices'],
                (int) $row['credit_notes'],
                (int) $row['sales_ht'],
                (int) $row['sales_vat'],
                (int) $row['sales_ttc'],
                (int) $row['refunds_ht'],
                (int) $row['refunds_vat'],
                (int) $row['refunds_ttc'],
            );
        }

        return $revenue;
    }

    public function save(Invoice $invoice): void
    {
        $this->em->persist($invoice);
        $this->em->flush();
    }

    // --- Read queries of the API ---------------------------------------------

    /**
     * The customer's documents, latest first.
     *
     * @return Paginator<Invoice>
     */
    public function paginateOwnedBy(Customer $customer, ?int $reservationId, int $offset, ?int $limit): Paginator
    {
        $qb = $this->readQuery()
            ->andWhere('i.customer = :customer')
            ->setParameter('customer', $customer);
        if ($reservationId !== null) {
            $qb->andWhere('IDENTITY(i.reservation) = :reservationId')->setParameter('reservationId', $reservationId);
        }

        return $this->paginate($qb, $offset, $limit);
    }

    public function findOneOwnedBy(int $id, Customer $customer): ?Invoice
    {
        /** @var Invoice|null $invoice */
        $invoice = $this->readQuery()
            ->andWhere('i.id = :id')
            ->andWhere('i.customer = :customer')
            ->setParameter('id', $id)
            ->setParameter('customer', $customer)
            ->getQuery()
            ->getOneOrNullResult();

        return $invoice;
    }

    /**
     * Documents of the reservations made on the lockers of the scope (all
     * companies for null), latest first.
     *
     * @return Paginator<Invoice>
     */
    public function paginateForAdmin(?Company $scope, ?int $companyId, ?int $reservationId, ?InvoiceType $type, int $offset, ?int $limit): Paginator
    {
        $qb = $this->adminQuery($scope);
        if ($companyId !== null) {
            $qb->andWhere('IDENTITY(i.company) = :companyId')->setParameter('companyId', $companyId);
        }
        if ($reservationId !== null) {
            $qb->andWhere('IDENTITY(i.reservation) = :reservationId')->setParameter('reservationId', $reservationId);
        }
        if ($type !== null) {
            $qb->andWhere('i.type = :type')->setParameter('type', $type);
        }

        return $this->paginate($qb, $offset, $limit);
    }

    public function findOneForAdmin(int $id, ?Company $scope): ?Invoice
    {
        /** @var Invoice|null $invoice */
        $invoice = $this->adminQuery($scope)
            ->andWhere('i.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        return $invoice;
    }

    private function adminQuery(?Company $scope): QueryBuilder
    {
        $qb = $this->readQuery();
        if ($scope !== null) {
            $qb->andWhere('i.company = :scope')->setParameter('scope', $scope);
        }

        return $qb;
    }

    private function readQuery(): QueryBuilder
    {
        return $this->em->createQueryBuilder()
            ->select('i', 'r', 'ci')
            ->from(Invoice::class, 'i')
            ->innerJoin('i.reservation', 'r')
            ->leftJoin('i.creditedInvoice', 'ci')
            ->orderBy('i.issuedAt', 'DESC')
            ->addOrderBy('i.id', 'DESC');
    }

    /**
     * @return Paginator<Invoice>
     */
    private function paginate(QueryBuilder $qb, int $offset, ?int $limit): Paginator
    {
        $qb->setFirstResult($offset)->setMaxResults($limit);

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }
}
