<?php

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Entity\PushDevice;
use App\Notification\Domain\Enum\PushPlatform;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Tests\Double\InMemoryPaymentGateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * Push device tokens and notification preferences of the authenticated
 * customer (#93).
 */
final class PushNotificationApiTest extends AbstractApiTestCase
{
    private const TOKEN = 'test-device:fake_push_token-1';

    private function register(string $jwt, string $token = self::TOKEN, string $platform = 'android'): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', '/api/push-devices', [
            'headers' => ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json'],
            'json' => ['token' => $token, 'platform' => $platform],
        ]);
    }

    /**
     * @param array<string, mixed> $json
     */
    private function patchPreferences(string $jwt, array $json, string $contentType = 'application/merge-patch+json'): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('PATCH', '/api/notification-preferences', [
            'headers' => ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json', 'Content-Type' => $contentType],
            'json' => $json,
        ]);
    }

    /**
     * @return list<PushDevice>
     */
    private function devices(): array
    {
        $this->em->clear();

        return $this->em->getRepository(PushDevice::class)->findAll();
    }

    public function testACustomerRegistersTheTokenOfTheirDevice(): void
    {
        $customer = $this->createCustomer();

        $response = $this->register($this->tokenFor($customer));

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode(), $response->getContent(false));
        $body = $response->toArray();
        self::assertSame(self::TOKEN, $body['token']);
        self::assertSame('android', $body['platform']);
        self::assertArrayHasKey('registeredAt', $body);
        $devices = $this->devices();
        self::assertCount(1, $devices);
        self::assertSame($customer->getId(), $devices[0]->getCustomer()->getId());
    }

    public function testRegisteringAgainKeepsOneDeviceAndMovesItToTheNewAccount(): void
    {
        $first = $this->createCustomer('first@test.com');
        $second = $this->createCustomer('second@test.com');
        $this->register($this->tokenFor($first));

        $this->register($this->tokenFor($first), platform: 'ios');
        $response = $this->register($this->tokenFor($second), platform: 'ios');

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        $devices = $this->devices();
        self::assertCount(1, $devices);
        self::assertSame($second->getId(), $devices[0]->getCustomer()->getId());
        self::assertSame(PushPlatform::IOS, $devices[0]->getPlatform());
    }

    public function testInvalidRegistrationsAreRejected(): void
    {
        $jwt = $this->tokenFor($this->createCustomer());

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->register($jwt, '')->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->register($jwt, 'with/slash')->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->register($jwt, str_repeat('a', 513))->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->register($jwt, platform: 'windows')->getStatusCode());

        $extra = $this->client->request('POST', '/api/push-devices', [
            'headers' => ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json'],
            'json' => ['token' => self::TOKEN, 'platform' => 'android', 'customer' => '/api/customers/2'],
        ]);
        self::assertSame(Response::HTTP_BAD_REQUEST, $extra->getStatusCode());
        self::assertSame([], $this->devices());
    }

    public function testAnonymousRequestsAreRefused(): void
    {
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('POST', '/api/push-devices', ['json' => ['token' => self::TOKEN, 'platform' => 'ios']])->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('DELETE', '/api/push-devices/'.self::TOKEN)->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('GET', '/api/notification-preferences')->getStatusCode());
    }

    public function testUnregisteringIsIdempotentAndOnlyRemovesOwnTokens(): void
    {
        $owner = $this->createCustomer('owner@test.com');
        $other = $this->createCustomer('other@test.com');
        $this->register($this->tokenFor($owner));

        $foreign = $this->authedRequest('DELETE', '/api/push-devices/'.self::TOKEN, $this->tokenFor($other));
        self::assertSame(Response::HTTP_NO_CONTENT, $foreign->getStatusCode());
        self::assertCount(1, $this->devices());

        self::assertSame(Response::HTTP_NO_CONTENT, $this->authedRequest('DELETE', '/api/push-devices/'.self::TOKEN, $this->tokenFor($owner))->getStatusCode());
        self::assertSame([], $this->devices());
        self::assertSame(Response::HTTP_NO_CONTENT, $this->authedRequest('DELETE', '/api/push-devices/'.self::TOKEN, $this->tokenFor($owner))->getStatusCode());
    }

    public function testPreferencesDefaultToEverythingOnAndCanBeChanged(): void
    {
        $jwt = $this->tokenFor($this->createCustomer());

        $defaults = $this->client->request('GET', '/api/notification-preferences', ['headers' => ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json']]);
        self::assertSame(Response::HTTP_OK, $defaults->getStatusCode());
        self::assertSame(['reservationReminders' => true, 'reservationUpdates' => true], $defaults->toArray());

        $patch = $this->patchPreferences($jwt, ['reservationUpdates' => false]);
        self::assertSame(Response::HTTP_OK, $patch->getStatusCode());
        self::assertSame(['reservationReminders' => true, 'reservationUpdates' => false], $patch->toArray());

        $again = $this->patchPreferences($jwt, ['reservationReminders' => false], 'application/json');
        self::assertSame(['reservationReminders' => false, 'reservationUpdates' => false], $again->toArray());

        $invalid = $this->patchPreferences($jwt, ['reservationReminders' => 'nope']);
        self::assertContains($invalid->getStatusCode(), [Response::HTTP_BAD_REQUEST, Response::HTTP_UNPROCESSABLE_ENTITY]);
    }

    public function testDeletingTheAccountForgetsItsDevices(): void
    {
        static::getContainer()->set(PaymentGatewayInterface::class, new InMemoryPaymentGateway());
        $customer = $this->createCustomer('leaving@test.com', 'password');
        $jwt = $this->tokenFor($customer);
        $this->register($jwt);

        $response = $this->client->request('DELETE', '/api/customers/me', [
            'headers' => ['Authorization' => 'Bearer '.$jwt, 'Accept' => 'application/json'],
            'json' => ['password' => 'password'],
        ]);

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertSame([], $this->devices());
        self::assertTrue($this->em->find(Customer::class, $customer->getId())?->isAnonymized());
    }
}
