<?php

namespace App\Payment\Application\CreatePayouts;

use App\Catalog\Domain\Repository\CompanyRepositoryInterface;
use App\Payment\Application\Invoicing\InvoicingSettings;
use App\Payment\Application\Payout\PayoutAccounts;
use App\Payment\Application\Payout\PayoutPeriod;
use App\Payment\Domain\Entity\Payout;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PayoutGatewayInterface;
use App\Payment\Domain\Repository\InvoiceRepositoryInterface;
use App\Payment\Domain\Repository\PayoutAccountRepositoryInterface;
use App\Payment\Domain\Repository\PayoutRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Pays each company its share of a month's sales (#98), run daily by
 * app:payouts:run for the last complete month:
 *
 * 1. For each company with invoices or credit notes issued in the month, and
 *    no payout for it yet, creates the payout: sales - refunds - commission
 *    + amount carried over from the previous payout. A refund issued after
 *    a payout is deducted from the next one.
 * 2. Transfers every payout still to transfer (any month) to the company's
 *    connected account, once that account is active. The transfer carries
 *    the payout's idempotency key: a retry never pays twice.
 *
 * Payouts are created in calendar order per company: a month before the
 * company's latest payout is skipped (its amounts went into later payouts).
 */
final class CreatePayouts
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly PayoutRepositoryInterface $payouts,
        private readonly PayoutAccountRepositoryInterface $accounts,
        private readonly PayoutAccounts $payoutAccounts,
        private readonly CompanyRepositoryInterface $companies,
        private readonly PayoutGatewayInterface $gateway,
        private readonly InvoicingSettings $settings,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(?PayoutPeriod $period = null): CreatePayoutsResult
    {
        $period ??= PayoutPeriod::previousMonth($this->clock->now(), $this->settings->timezone());

        $created = 0;
        foreach ($this->invoices->revenueByCompany($period->from, $period->to) as $companyId => $revenue) {
            $company = $this->companies->findById($companyId);
            if ($company === null) {
                continue;
            }

            $latest = $this->payouts->findLatest($company);
            if ($latest !== null && $latest->getPeriodStart()->format('Y-m-d') >= $period->start->format('Y-m-d')) {
                continue;
            }

            $this->payouts->save(new Payout(
                $company,
                $period->start,
                $period->end,
                $revenue,
                $this->payoutAccounts->of($company)->getCommissionRateBasisPoints(),
                $latest?->carriedOverToNext() ?? 0,
                $this->clock->now(),
            ));
            ++$created;
        }

        [$paid, $failed, $waiting] = [0, 0, 0];
        foreach ($this->payouts->findToTransfer() as $payout) {
            match ($this->transfer($payout)) {
                'paid' => ++$paid,
                'failed' => ++$failed,
                default => ++$waiting,
            };
        }

        return new CreatePayoutsResult($created, $paid, $failed, $waiting);
    }

    /**
     * @return 'paid'|'failed'|'waiting'
     */
    private function transfer(Payout $payout): string
    {
        $account = $this->accounts->findByCompany($payout->getCompany());
        if ($account === null || $account->getProviderAccountId() === null) {
            return 'waiting';
        }

        try {
            if (!$account->canReceiveTransfers()) {
                $this->payoutAccounts->refresh($account);
            }
            if (!$account->canReceiveTransfers()) {
                return 'waiting';
            }

            $transferId = $this->gateway->transfer(
                (string) $account->getProviderAccountId(),
                $payout->getAmountCents(),
                $payout->getCurrency(),
                $payout->transferKey(),
                [
                    'payout_id' => (string) $payout->getId(),
                    'company_id' => (string) $payout->getCompany()->getId(),
                    'period' => $payout->getPeriodStart()->format('Y-m'),
                ],
            );
        } catch (PaymentGatewayFailure $e) {
            $this->logger->error('Payout {id} could not be transferred: {error}', ['id' => $payout->getId(), 'error' => $e->getMessage()]);
            if ($e->providerUnavailable) {
                return 'waiting';
            }

            $payout->markFailed($e->providerCode ?? 'transfer_rejected');
            $this->payouts->save($payout);

            return 'failed';
        }

        $payout->markPaid($transferId, $this->clock->now());
        $this->payouts->save($payout);

        return 'paid';
    }
}
