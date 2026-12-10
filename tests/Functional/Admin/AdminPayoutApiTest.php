<?php

namespace App\Tests\Functional\Admin;

use App\Booking\Domain\Entity\Reservation;
use App\Payment\Domain\Entity\Payout;
use App\Payment\Domain\Enum\PayoutAccountStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Port\PayoutGatewayInterface;
use App\Tests\Double\Payment\InMemoryPayoutGateway;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payouts to the companies (#98): Stripe Connect onboarding, commission,
 * revenue report and monthly payouts, with the scope of each role.
 */
final class AdminPayoutApiTest extends AbstractAdminApiTestCase
{
    private InMemoryPayoutGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = new InMemoryPayoutGateway();
        static::getContainer()->set(PayoutGatewayInterface::class, $this->gateway);
    }

    public function testPayoutAccountsInScope(): void
    {
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/payout-accounts')->getStatusCode());

        $mine = $this->as($this->operatorA, 'GET', '/api/admin/payout-accounts')->toArray()['member'];
        self::assertSame([$this->companyA->getId()], array_column($mine, 'companyId'));
        self::assertSame('not_created', $mine[0]['status']);
        self::assertSame(1500, $mine[0]['commissionRateBasisPoints']);
        self::assertNull($mine[0]['providerAccountId']);

        self::assertCount(3, $this->as($this->admin, 'GET', '/api/admin/payout-accounts')->toArray()['member']);
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/payout-accounts/'.$this->companyB->getId())->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->as($this->admin, 'GET', '/api/admin/payout-accounts/'.$this->companyB->getId())->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->admin, 'GET', '/api/admin/payout-accounts/999999')->getStatusCode());
    }

    public function testTheOnboardingCreatesTheConnectedAccountOnce(): void
    {
        $url = '/api/admin/payout-accounts/'.$this->companyA->getId().'/onboarding-link';

        $first = $this->as($this->operatorA, 'POST', $url);
        $second = $this->as($this->operatorA, 'POST', $url);

        self::assertSame(Response::HTTP_OK, $first->getStatusCode());
        self::assertSame('https://connect.stripe.test/setup/acct_1', $first->toArray()['url']);
        self::assertArrayHasKey('expiresAt', $first->toArray());
        self::assertSame(Response::HTTP_OK, $second->getStatusCode());
        self::assertCount(1, $this->gateway->callsTo('createAccount'));
        self::assertSame(['Company 1', 'FR', 'payout-account-company-'.$this->companyA->getId()], $this->gateway->callsTo('createAccount')[0]);
        [, $refreshUrl, $returnUrl] = $this->gateway->callsTo('onboardingLink')[0];
        self::assertStringEndsWith('/companies/'.$this->companyA->getId().'/payouts?onboarding=refresh', $refreshUrl);
        self::assertStringEndsWith('/companies/'.$this->companyA->getId().'/payouts?onboarding=return', $returnUrl);

        $account = $this->as($this->operatorA, 'GET', '/api/admin/payout-accounts/'.$this->companyA->getId())->toArray();
        self::assertSame('onboarding', $account['status']);
        self::assertSame('acct_1', $account['providerAccountId']);

        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorB, 'POST', $url)->getStatusCode());
    }

    public function testTheStatusIsReadFromStripe(): void
    {
        $this->as($this->operatorA, 'POST', '/api/admin/payout-accounts/'.$this->companyA->getId().'/onboarding-link');
        $this->gateway->statuses['acct_1'] = PayoutAccountStatus::ACTIVE;

        $refreshed = $this->as($this->operatorA, 'POST', '/api/admin/payout-accounts/'.$this->companyA->getId().'/refresh');

        self::assertSame(Response::HTTP_OK, $refreshed->getStatusCode());
        self::assertSame('active', $refreshed->toArray()['status']);
    }

    public function testStripeUnavailableIsA503(): void
    {
        $this->gateway->failing = true;
        $this->gateway->unavailable = true;

        $response = $this->as($this->operatorA, 'POST', '/api/admin/payout-accounts/'.$this->companyA->getId().'/onboarding-link');

        self::assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode());
    }

    public function testARequestRefusedByStripeIsA502(): void
    {
        $this->gateway->failing = true;

        $response = $this->as($this->admin, 'POST', '/api/admin/payout-accounts/'.$this->companyA->getId().'/onboarding-link');

        self::assertSame(Response::HTTP_BAD_GATEWAY, $response->getStatusCode());
        self::assertStringNotContainsString('Insufficient', $response->getContent(false));
    }

    public function testOnlyAnAdminSetsTheCommission(): void
    {
        $url = '/api/admin/payout-accounts/'.$this->companyA->getId().'/commission';

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'PUT', $url, ['commissionRateBasisPoints' => 0])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PUT', $url, ['commissionRateBasisPoints' => 10001])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PUT', $url, [])->getStatusCode());
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->admin, 'PUT', $url, ['commissionRateBasisPoints' => 1000, 'status' => 'active'])->getStatusCode());

        $response = $this->as($this->admin, 'PUT', $url, ['commissionRateBasisPoints' => 1000]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(1000, $response->toArray()['commissionRateBasisPoints']);
        self::assertSame(1000, $this->as($this->operatorA, 'GET', '/api/admin/payout-accounts/'.$this->companyA->getId())->toArray()['commissionRateBasisPoints']);
    }

    public function testTheRevenueReport(): void
    {
        $this->invoiceSales();
        $from = (new \DateTimeImmutable('first day of this month', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');

        $all = $this->as($this->admin, 'GET', '/api/admin/revenue')->toArray()['member'];
        self::assertSame([$this->companyA->getId(), $this->companyB->getId()], array_column($all, 'companyId'));
        $rowA = $all[0];
        self::assertSame($from, $rowA['from']);
        self::assertSame(1, $rowA['invoiceCount']);
        self::assertSame(1, $rowA['creditNoteCount']);
        self::assertSame([2000, 400, 2400], [$rowA['salesExcludingTaxCents'], $rowA['salesVatCents'], $rowA['salesIncludingTaxCents']]);
        self::assertSame([833, 167, 1000], [$rowA['refundsExcludingTaxCents'], $rowA['refundsVatCents'], $rowA['refundsIncludingTaxCents']]);
        self::assertSame([1167, 233, 1400], [$rowA['netExcludingTaxCents'], $rowA['netVatCents'], $rowA['netIncludingTaxCents']]);
        self::assertSame([1500, 210, 1190], [$rowA['commissionRateBasisPoints'], $rowA['commissionCents'], $rowA['companyShareCents']]);

        $mine = $this->as($this->operatorB, 'GET', '/api/admin/revenue?companyId='.$this->companyA->getId())->toArray()['member'];
        self::assertSame([$this->companyB->getId()], array_column($mine, 'companyId'), 'An operator only sees its company.');

        self::assertSame([], $this->as($this->admin, 'GET', '/api/admin/revenue?from=2020-01-01&to=2020-01-31')->toArray()['member']);
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->admin, 'GET', '/api/admin/revenue?from=2026-02-30')->getStatusCode());
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->admin, 'GET', '/api/admin/revenue?from=2026-02-10&to=2026-02-01')->getStatusCode());
    }

    public function testTheMonthlyPayoutsAreTransferredOnceTheAccountIsActive(): void
    {
        $this->invoiceSales();
        $month = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m');
        $this->as($this->operatorA, 'POST', '/api/admin/payout-accounts/'.$this->companyA->getId().'/onboarding-link');

        // A's account is still onboarding, B has none: nothing transferred.
        $display = $this->runPayouts($month);
        self::assertStringContainsString('Created 2 payout(s); transferred 0, refused 0, waiting 2', $display);
        self::assertSame([], $this->gateway->callsTo('transfer'));

        $this->gateway->statuses['acct_1'] = PayoutAccountStatus::ACTIVE;
        $display = $this->runPayouts($month);
        self::assertStringContainsString('Created 0 payout(s); transferred 1, refused 0, waiting 1', $display);

        $payoutA = $this->payoutOf($this->companyA->getId());
        self::assertSame([2400, 1000, 1500, 210, 0, 1190], [
            $payoutA->getSalesCents(), $payoutA->getRefundsCents(), $payoutA->getCommissionRateBasisPoints(),
            $payoutA->getCommissionCents(), $payoutA->getCarriedOverCents(), $payoutA->getAmountCents(),
        ]);
        self::assertSame(['acct_1', 1190, 'eur', 'payout-'.$payoutA->getId()], \array_slice($this->gateway->callsTo('transfer')[0], 0, 4));
        self::assertSame('tr_payout-'.$payoutA->getId(), $payoutA->getTransferId());

        // Already paid: never transferred again.
        $this->runPayouts($month);
        self::assertCount(1, $this->gateway->callsTo('transfer'));

        $list = $this->as($this->operatorA, 'GET', '/api/admin/payouts')->toArray()['member'];
        self::assertCount(1, $list);
        self::assertSame(['paid', $month, 1190], [$list[0]['status'], $list[0]['period'], $list[0]['amountCents']]);
        self::assertCount(2, $this->as($this->admin, 'GET', '/api/admin/payouts')->toArray()['member']);
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorB, 'GET', '/api/admin/payouts/'.$payoutA->getId())->getStatusCode());
    }

    public function testARefusedTransferIsRetried(): void
    {
        $this->invoiceSales();
        $month = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m');
        $this->as($this->operatorA, 'POST', '/api/admin/payout-accounts/'.$this->companyA->getId().'/onboarding-link');
        $this->gateway->statuses['acct_1'] = PayoutAccountStatus::ACTIVE;
        $this->gateway->failing = true;

        self::assertStringContainsString('refused 1', $this->runPayouts($month));
        $payout = $this->payoutOf($this->companyA->getId());
        self::assertSame('failed', $payout->getStatus()->value);
        self::assertSame('balance_insufficient', $payout->getFailureReason());

        $this->gateway->failing = false;
        self::assertStringContainsString('transferred 1', $this->runPayouts($month));
        self::assertSame('paid', $this->payoutOf($this->companyA->getId())->getStatus()->value);
    }

    public function testAnInvalidMonthIsRefused(): void
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:payouts:run'));

        self::assertSame(2, $tester->execute(['--month' => '2026-13']));
    }

    /**
     * A: invoice of 24 € then credit note of 10 €. B: invoice of 24 €.
     */
    private function invoiceSales(): void
    {
        $this->pay($this->reservationA, 'pi_a');
        $this->pay($this->reservationB, 'pi_b');
        $this->sync();
        $this->reservationA->recordRefund(RefundStatus::SUCCEEDED, 're_a', 1000);
        $this->em->flush();
        $this->sync();
    }

    private function pay(Reservation $reservation, string $paymentId): void
    {
        $reservation->recordPayment($paymentId, PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $this->em->flush();
    }

    private function sync(): void
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:invoices:sync'));
        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
    }

    private function runPayouts(string $month): string
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:payouts:run'));
        self::assertSame(0, $tester->execute(['--month' => $month]), $tester->getDisplay());

        return preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '';
    }

    private function payoutOf(?int $companyId): Payout
    {
        $this->em->clear();
        $payout = $this->em->getRepository(Payout::class)->findOneBy(['company' => $companyId]);
        self::assertNotNull($payout);

        return $payout;
    }
}
