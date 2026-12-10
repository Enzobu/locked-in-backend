<?php

namespace App\Tests\Unit\Notification\Infrastructure;

use App\Notification\Domain\Port\PushDelivery;
use App\Notification\Domain\Port\PushMessage;
use App\Notification\Infrastructure\Push\FcmPushGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(FcmPushGateway::class)]
final class FcmPushGatewayTest extends TestCase
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    private static ?string $privateKey = null;
    private static ?string $publicKey = null;

    private static function keys(): void
    {
        if (self::$privateKey !== null) {
            return;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $private);
        self::$privateKey = $private;
        self::$publicKey = openssl_pkey_get_details($key)['key'] ?? null;
    }

    private static function credentials(): string
    {
        self::keys();

        return base64_encode((string) json_encode([
            'type' => 'service_account',
            'project_id' => 'locked-in-test',
            'client_email' => 'push@locked-in-test.iam.gserviceaccount.com',
            'private_key' => self::$privateKey,
            'token_uri' => 'https://oauth2.example.test/token',
        ]));
    }

    /**
     * @param list<array{int, array<string, mixed>}> $sendResponses status and JSON body of each FCM send response
     */
    private function gateway(array $sendResponses, ?string $credentials = null, ?ArrayAdapter $cache = null): FcmPushGateway
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$sendResponses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];
            if (str_contains($url, 'oauth2.example.test')) {
                return new MockResponse((string) json_encode(['access_token' => 'ya29.test', 'expires_in' => 3599]));
            }
            [$status, $body] = array_shift($sendResponses) ?? [500, []];

            return new MockResponse((string) json_encode($body), ['http_code' => $status]);
        });

        return new FcmPushGateway($client, $cache ?? new ArrayAdapter(), new NullLogger(), $credentials ?? self::credentials());
    }

    private function message(): PushMessage
    {
        return new PushMessage('fcm-token', 'Title', 'Body', ['type' => 'reservation.confirmed', 'reservationId' => '42']);
    }

    public function testWithoutCredentialsNothingIsSent(): void
    {
        self::assertSame(PushDelivery::DISABLED, $this->gateway([], '')->send($this->message()));
        self::assertSame([], $this->requests);
    }

    public function testSendsTheNotificationWithASignedServiceAccountToken(): void
    {
        $delivery = $this->gateway([[200, ['name' => 'projects/locked-in-test/messages/1']]])->send($this->message());

        self::assertSame(PushDelivery::SENT, $delivery);
        self::assertCount(2, $this->requests);

        // OAuth: JWT bearer grant signed with the service account key.
        [$oauth, $send] = $this->requests;
        self::assertSame('https://oauth2.example.test/token', $oauth['url']);
        parse_str((string) $oauth['options']['body'], $form);
        self::assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $form['grant_type']);
        [$header, $claims, $signature] = explode('.', (string) $form['assertion']);
        $decoded = json_decode((string) base64_decode(strtr($claims, '-_', '+/')), true);
        self::assertSame('push@locked-in-test.iam.gserviceaccount.com', $decoded['iss']);
        self::assertSame('https://www.googleapis.com/auth/firebase.messaging', $decoded['scope']);
        self::assertSame(1, openssl_verify($header.'.'.$claims, (string) base64_decode(strtr($signature, '-_', '+/')), (string) self::$publicKey, \OPENSSL_ALGO_SHA256));

        // FCM HTTP v1 send.
        self::assertSame('POST', $send['method']);
        self::assertSame('https://fcm.googleapis.com/v1/projects/locked-in-test/messages:send', $send['url']);
        self::assertContains('Authorization: Bearer ya29.test', $send['options']['headers']);
        $body = json_decode((string) $send['options']['body'], true);
        self::assertSame('fcm-token', $body['message']['token']);
        self::assertSame(['title' => 'Title', 'body' => 'Body'], $body['message']['notification']);
        self::assertSame(['type' => 'reservation.confirmed', 'reservationId' => '42'], $body['message']['data']);
    }

    public function testTheAccessTokenIsReused(): void
    {
        $gateway = $this->gateway([[200, []], [200, []]]);

        $gateway->send($this->message());
        $gateway->send($this->message());

        self::assertCount(1, array_filter($this->requests, static fn (array $r): bool => str_contains($r['url'], 'oauth2')));
    }

    public function testAnUnregisteredTokenIsReportedInvalid(): void
    {
        $delivery = $this->gateway([[404, ['error' => [
            'code' => 404,
            'message' => 'Requested entity was not found.',
            'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']],
        ]]]])->send($this->message());

        self::assertSame(PushDelivery::INVALID_TOKEN, $delivery);
    }

    public function testAMalformedTokenIsReportedInvalid(): void
    {
        $delivery = $this->gateway([[400, ['error' => [
            'code' => 400,
            'message' => 'The registration token is not a valid FCM registration token',
            'details' => [['errorCode' => 'INVALID_ARGUMENT']],
        ]]]])->send($this->message());

        self::assertSame(PushDelivery::INVALID_TOKEN, $delivery);
    }

    public function testAProviderErrorIsAFailureThatKeepsTheToken(): void
    {
        self::assertSame(PushDelivery::FAILED, $this->gateway([[503, ['error' => ['code' => 503, 'message' => 'Unavailable']]]])->send($this->message()));
    }

    public function testInvalidCredentialsAreAFailure(): void
    {
        self::assertSame(PushDelivery::FAILED, $this->gateway([], base64_encode('{"project_id": "x"}'))->send($this->message()));
        self::assertSame([], $this->requests);
    }
}
