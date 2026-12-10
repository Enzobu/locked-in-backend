<?php

namespace App\Tests\Unit\Payment\Infrastructure;

use App\Payment\Infrastructure\Stripe\InvalidStripeWebhook;
use App\Payment\Infrastructure\Stripe\StripeWebhookVerifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StripeWebhookVerifier::class)]
final class StripeWebhookVerifierTest extends TestCase
{
    private const SECRET = 'whsec_test';
    private const PAYLOAD = '{"id":"evt_1","type":"payment_intent.succeeded"}';

    private static function sign(string $payload, int $timestamp, string $secret = self::SECRET): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }

    public function testAValidSignatureReturnsTheDecodedEvent(): void
    {
        $header = sprintf('t=%d,v1=%s', time(), self::sign(self::PAYLOAD, time()));

        self::assertSame(['id' => 'evt_1', 'type' => 'payment_intent.succeeded'], (new StripeWebhookVerifier(self::SECRET))->verify(self::PAYLOAD, $header));
    }

    public function testAnySignatureOfTheHeaderMayMatchWhileTheSecretIsRolled(): void
    {
        $now = time();
        $header = sprintf('t=%d,v1=%s,v1=%s', $now, self::sign(self::PAYLOAD, $now, 'whsec_old'), self::sign(self::PAYLOAD, $now));

        self::assertSame('evt_1', (new StripeWebhookVerifier(self::SECRET))->verify(self::PAYLOAD, $header)['id']);
    }

    public function testAnEventSignedMoreThanFiveMinutesAgoIsRejected(): void
    {
        $then = time() - StripeWebhookVerifier::TOLERANCE_SECONDS - 10;

        $this->expectException(InvalidStripeWebhook::class);
        $this->expectExceptionMessage('Timestamp outside the tolerance zone');
        (new StripeWebhookVerifier(self::SECRET))->verify(self::PAYLOAD, sprintf('t=%d,v1=%s', $then, self::sign(self::PAYLOAD, $then)));
    }

    public function testATamperedPayloadIsRejected(): void
    {
        $header = sprintf('t=%d,v1=%s', time(), self::sign(self::PAYLOAD, time()));

        $this->expectException(InvalidStripeWebhook::class);
        (new StripeWebhookVerifier(self::SECRET))->verify('{"id":"evt_2"}', $header);
    }

    public function testAMissingHeaderIsRejected(): void
    {
        $this->expectException(InvalidStripeWebhook::class);
        (new StripeWebhookVerifier(self::SECRET))->verify(self::PAYLOAD, null);
    }

    public function testAMissingSecretRejectsEverything(): void
    {
        $this->expectException(InvalidStripeWebhook::class);
        (new StripeWebhookVerifier(''))->verify(self::PAYLOAD, sprintf('t=%d,v1=%s', time(), self::sign(self::PAYLOAD, time(), '')));
    }

    public function testAPayloadThatIsNotJsonIsRejected(): void
    {
        $header = sprintf('t=%d,v1=%s', time(), self::sign('not json', time()));

        $this->expectException(InvalidStripeWebhook::class);
        (new StripeWebhookVerifier(self::SECRET))->verify('not json', $header);
    }
}
