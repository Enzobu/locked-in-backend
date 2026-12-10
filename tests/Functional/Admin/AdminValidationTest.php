<?php

namespace App\Tests\Functional\Admin;

use App\Identity\Domain\Entity\User;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * #84: validation of the admin API inputs, edge cases.
 */
final class AdminValidationTest extends AbstractAdminApiTestCase
{
    /**
     * @param array<string, mixed> $json
     */
    private function send(User $user, string $method, string $url, array $json, ?string $language = null): ResponseInterface
    {
        $headers = [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->tokenFor($user),
            'Content-Type' => $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json',
        ];
        if ($language !== null) {
            $headers['Accept-Language'] = $language;
        }

        return $this->client->request($method, $url, ['headers' => $headers, 'body' => json_encode($json, \JSON_THROW_ON_ERROR)]);
    }

    /**
     * @return array<string, array{message: string, code: string|null}> by propertyPath
     */
    private static function violations(ResponseInterface $response): array
    {
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode(), $response->getContent(false));
        $violations = [];
        foreach ($response->toArray(false)['violations'] as $violation) {
            $violations[$violation['propertyPath']] = ['message' => $violation['message'], 'code' => $violation['code'] ?? null];
        }

        return $violations;
    }

    public function testBackOfficeUsersFollowThePasswordPolicy(): void
    {
        $user = [
            'email' => 'policy@test.com',
            'firstname' => 'Policy',
            'lastname' => 'Test',
            'companyId' => $this->companyA->getId(),
        ];

        foreach (['seven77', '        ', str_repeat('a', 4097)] as $password) {
            self::assertSame(['password'], array_keys(self::violations($this->send($this->admin, 'POST', '/api/admin/users', $user + ['password' => $password]))));
        }
        self::assertSame(['password'], array_keys(self::violations($this->send($this->admin, 'PATCH', '/api/admin/users/'.$this->operatorA->getId(), ['password' => 'short']))));
        self::assertSame(['password'], array_keys(self::violations($this->send($this->admin, 'PATCH', '/api/admin/customers/'.$this->customerA->getId(), ['password' => 'short']))));

        self::assertSame(Response::HTTP_CREATED, $this->send($this->admin, 'POST', '/api/admin/users', $user + ['password' => 'eight888'])->getStatusCode());
    }

    public function testTheBirthDateSetByAnAdminIsPlausible(): void
    {
        $url = '/api/admin/customers/'.$this->customerA->getId();

        foreach ([(new \DateTimeImmutable('+1 day'))->format('Y-m-d'), '1899-12-31'] as $birthDate) {
            self::assertSame(['birthDate'], array_keys(self::violations($this->send($this->admin, 'PATCH', $url, ['birthDate' => $birthDate]))), $birthDate);
        }
        self::assertSame(['birthDate'], array_keys(self::violations($this->send($this->admin, 'PATCH', $url, ['birthDate' => 'not-a-date']))));
        self::assertSame(Response::HTTP_OK, $this->send($this->admin, 'PATCH', $url, ['birthDate' => '1990-05-17'])->getStatusCode());
    }

    public function testABusinessRuleOfTheAdminApiIsAViolationInTheOperatorLanguage(): void
    {
        $url = '/api/admin/locker-bays/'.$this->lockerA->getLockerBay()?->getId().'/settings';
        $settings = ['minDuration' => 120, 'maxDuration' => 60, 'overtimeSurchargePercent' => 0];

        $english = self::violations($this->send($this->operatorA, 'PUT', $url, $settings));
        self::assertSame('invalid_duration_range', $english['']['code']);
        self::assertSame('maxDuration must be greater than or equal to minDuration.', $english['']['message']);

        $french = self::violations($this->send($this->operatorA, 'PUT', $url, $settings, 'fr'));
        self::assertSame('maxDuration doit être supérieur ou égal à minDuration.', $french['']['message']);
    }

    public function testCustomMessagesAreTranslated(): void
    {
        $company = [
            'name' => 'Acme',
            'siret' => '1234567890001',
            'siren' => '123456789',
            'ape' => '6201Z',
            'juridicForm' => 'SAS',
            'phone' => '0102030405',
            'address' => ['street' => 'Rue de la Paix', 'city' => 'Paris', 'country' => 'FR'],
        ];

        $violations = self::violations($this->send($this->admin, 'POST', '/api/admin/companies', $company, 'de'));
        self::assertSame('Die SIRET muss aus 14 Ziffern bestehen.', $violations['siret']['message']);
    }

    public function testNegativeOrWronglyTypedNumbersAreRefused(): void
    {
        $locker = '/api/admin/lockers/'.$this->lockerA->getId();

        self::assertSame(['priceCents'], array_keys(self::violations($this->send($this->admin, 'PATCH', $locker, ['priceCents' => -1]))));
        self::assertSame(['number'], array_keys(self::violations($this->send($this->admin, 'PATCH', $locker, ['number' => 0]))));
        self::assertSame(['outOfOrder'], array_keys(self::violations($this->send($this->admin, 'PATCH', $locker, ['outOfOrder' => 'yes']))));
        self::assertSame(['priceCents'], array_keys(self::violations($this->send($this->admin, 'PATCH', $locker, ['priceCents' => 9.9]))));
    }
}
