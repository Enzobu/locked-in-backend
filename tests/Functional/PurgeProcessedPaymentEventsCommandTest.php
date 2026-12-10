<?php

namespace App\Tests\Functional;

use App\Payment\Domain\Repository\ProcessedPaymentEventRepositoryInterface;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:payments:purge-processed-events (#82): the deduplication table of the
 * webhook keeps the events of the retention period only.
 */
final class PurgeProcessedPaymentEventsCommandTest extends AbstractApiTestCase
{
    private function runPurge(array $input = []): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:payments:purge-processed-events'));
        $tester->execute($input);

        return $tester;
    }

    /**
     * @return list<string>
     */
    private function remainingEventIds(): array
    {
        /** @var list<string> $ids */
        $ids = static::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT event_id FROM processed_payment_event ORDER BY event_id');

        return $ids;
    }

    public function testForgetsTheEventsOlderThanTheRetention(): void
    {
        $events = static::getContainer()->get(ProcessedPaymentEventRepositoryInterface::class);
        $events->markProcessed('evt_old', 'payment_intent.succeeded', new \DateTimeImmutable('-31 days'));
        $events->markProcessed('evt_recent', 'payment_intent.succeeded', new \DateTimeImmutable('-29 days'));
        $events->markProcessed('evt_today', 'charge.refunded', new \DateTimeImmutable());

        $tester = $this->runPurge();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Forgot 1 payment event(s) processed more than 30 days ago.', $tester->getDisplay());
        self::assertSame(['evt_recent', 'evt_today'], $this->remainingEventIds());

        // A forgotten event is no longer recognised; a kept one still is.
        self::assertFalse($events->markProcessed('evt_recent', 'payment_intent.succeeded', new \DateTimeImmutable()));
    }

    public function testALongerRetentionCanBeChosen(): void
    {
        static::getContainer()->get(ProcessedPaymentEventRepositoryInterface::class)
            ->markProcessed('evt_old', 'payment_intent.succeeded', new \DateTimeImmutable('-40 days'));

        $this->runPurge(['--older-than' => '60']);

        self::assertSame(['evt_old'], $this->remainingEventIds());
    }

    public function testARetentionShorterThanTheResendWindowIsRefused(): void
    {
        $tester = $this->runPurge(['--older-than' => '3']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('at least 30', $tester->getDisplay());
    }
}
