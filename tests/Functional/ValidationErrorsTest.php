<?php

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\Customer;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * #84: one shape for every 422 (`violations`), in the language of the request.
 */
final class ValidationErrorsTest extends AbstractApiTestCase
{
    private const NOT_BLANK = [
        'en' => 'This value should not be blank.',
        'fr' => 'Cette valeur ne doit pas être vide.',
        'de' => 'Dieser Wert sollte nicht leer sein.',
        'it' => 'Questo valore non dovrebbe essere vuoto.',
    ];

    /**
     * @param array<string, mixed>  $json
     * @param array<string, string> $headers
     */
    private function post(string $url, array $json, array $headers = [], ?string $token = null): ResponseInterface
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
        // The test client sends "en-us,en;q=0.5" by default, as Request::create() does.
        $headers += ['Accept-Language' => ''];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->client->request('POST', $url, ['headers' => ['Accept' => 'application/json'] + $headers, 'json' => $json]);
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

    private function customerWithLocale(string $locale): string
    {
        $customer = $this->createCustomer('locale-'.$locale.'@test.com');
        $customer->setLocale($locale);
        $this->em->flush();

        return $this->tokenFor($customer);
    }

    public function testMessagesFollowTheAcceptLanguageHeader(): void
    {
        foreach (['fr-FR,fr;q=0.9' => 'fr', 'de' => 'de', 'it-IT' => 'it', 'es-ES, it;q=0.5' => 'it', 'es' => 'en', 'en-GB' => 'en'] as $header => $locale) {
            $violations = self::violations($this->post('/api/register', [], ['Accept-Language' => $header]));
            self::assertSame(self::NOT_BLANK[$locale], $violations['firstname']['message'], $header);
        }

        // Without the header: English.
        self::assertSame(self::NOT_BLANK['en'], self::violations($this->post('/api/register', []))['firstname']['message']);
    }

    public function testMessagesFollowTheLocaleOfTheCustomerWithoutHeader(): void
    {
        $token = $this->customerWithLocale('de');
        $invalidToken = ['token' => 'not/valid', 'platform' => 'android'];

        $german = self::violations($this->post('/api/push-devices', $invalidToken, [], $token));
        self::assertSame('Dies ist kein gültiges Push-Token.', $german['token']['message']);

        // The header names the language displayed by the app: it wins.
        $french = self::violations($this->post('/api/push-devices', $invalidToken, ['Accept-Language' => 'fr'], $token));
        self::assertSame("Ce jeton de notification n'est pas valide.", $french['token']['message']);

        // A language the API does not speak falls back to the customer's.
        $fallback = self::violations($this->post('/api/push-devices', $invalidToken, ['Accept-Language' => 'es'], $token));
        self::assertSame('Dies ist kein gültiges Push-Token.', $fallback['token']['message']);
    }

    public function testTheLanguageDoesNotLeakToTheNextRequest(): void
    {
        self::violations($this->post('/api/register', [], ['Accept-Language' => 'it']));

        self::assertSame(self::NOT_BLANK['en'], self::violations($this->post('/api/register', []))['firstname']['message']);
    }

    public function testABusinessRuleIsReportedAsAViolationWithAStableCode(): void
    {
        $outdated = $this->post('/api/register', [
            'email' => 'new@test.com',
            'password' => 'password123',
            'firstname' => 'New',
            'lastname' => 'Customer',
            'acceptedLegalVersions' => ['terms_of_service' => '2000-01-01'] + $this->currentLegalVersions(),
        ], ['Accept-Language' => 'fr']);

        $violations = self::violations($outdated);
        self::assertSame([''], array_keys($violations));
        self::assertSame('invalid_legal_acceptance', $violations['']['code']);
        self::assertStringContainsString('terms_of_service', $violations['']['message']);
        // The detail is kept for the clients that read it.
        self::assertStringContainsString('terms_of_service', $outdated->toArray(false)['detail']);
    }

    public function testAFixedBusinessMessageIsTranslated(): void
    {
        $token = $this->customerWithLocale('it');

        $response = $this->client->request('PATCH', '/api/customers', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json', 'Accept-Language' => '', 'Content-Type' => 'application/merge-patch+json'],
            'body' => json_encode(['email' => 'elsewhere@test.com'], \JSON_THROW_ON_ERROR),
        ]);

        $violations = self::violations($response);
        self::assertSame('password_confirmation_required', $violations['']['code']);
        self::assertSame("Per cambiare l'indirizzo email è necessaria la password attuale.", $violations['']['message']);
    }

    public function testAValueOfTheWrongTypeIsAViolationOnItsField(): void
    {
        $violations = self::violations($this->post('/api/register', [
            'email' => ['not', 'a', 'string'],
            'password' => 12345678,
            'firstname' => 'New',
            'lastname' => 'Customer',
            'birthDate' => 'yesterday-ish',
            'acceptedLegalVersions' => $this->currentLegalVersions(),
        ]));

        self::assertEqualsCanonicalizing(['email', 'password', 'birthDate'], array_keys($violations));
        self::assertNull($this->em->getRepository(Customer::class)->findOneBy(['firstname' => 'New']));
    }

    public function testPasswordEdgeCases(): void
    {
        $register = fn (string $password): ResponseInterface => $this->post('/api/register', [
            'email' => 'edge-'.md5($password).'@test.com',
            'password' => $password,
            'firstname' => 'Edge',
            'lastname' => 'Case',
            'acceptedLegalVersions' => $this->currentLegalVersions(),
        ]);

        foreach (['', '        ', 'seven77', str_repeat('a', 4097)] as $refused) {
            self::assertSame(['password'], array_keys(self::violations($register($refused))), json_encode(\strlen($refused)));
        }
        foreach (['eight888', 'éééééééé', '  spaced out  ', str_repeat('a', 4096)] as $accepted) {
            self::assertSame(Response::HTTP_ACCEPTED, $register($accepted)->getStatusCode(), (string) \strlen($accepted));
        }
    }

    public function testMalformedJsonStaysABadRequest(): void
    {
        $response = $this->client->request('POST', '/api/register', [
            'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
            'body' => '{"email": ',
        ]);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }
}
