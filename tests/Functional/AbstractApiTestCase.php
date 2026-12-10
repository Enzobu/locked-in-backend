<?php

namespace App\Tests\Functional;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\LockerBayAddress;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Domain\Entity\LockerDevice;
use App\Identity\Application\Legal\LegalDocumentCatalog;
use App\Identity\Application\Legal\LegalTerms;
use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Tests\Double\InMemoryPaymentGateway;
use App\Tests\Double\RateLimiterClock;
use App\Tests\Double\SentEmailRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Base class for HTTP functional tests: boots the API Platform test client,
 * resets the test database before each test and offers small data factories.
 */
abstract class AbstractApiTestCase extends ApiTestCase
{
    protected Client $client;
    protected EntityManagerInterface $em;

    private static bool $schemaReady = false;
    private int $sequence = 0;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Keep one kernel/connection for the whole test so writes performed by API
        // requests are visible to the test's EntityManager (after clear()).
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->ensureSchemaExists();
        $this->resetDatabase();

        // Reset rate-limit counters so login/registration throttling state never
        // leaks between tests.
        static::getContainer()->get('cache.rate_limiter')->clear();
        SentEmailRecorder::$emails = [];
        RateLimiterClock::reset();
    }

    /**
     * Builds the test schema with the migrations, as in production: runs
     * doctrine:migrations:migrate once per process, which also applies the
     * migrations added since the last run.
     */
    private function ensureSchemaExists(): void
    {
        if (self::$schemaReady) {
            return;
        }

        $application = new Application(static::$kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        $exitCode = $application->run(new ArrayInput([
            'command' => 'doctrine:migrations:migrate',
            '--no-interaction' => true,
            '--allow-no-migration' => true,
        ]), $output);

        if (0 !== $exitCode) {
            throw new \RuntimeException("The migrations failed on the test database. Rebuild it with `make test-init`.\n".$output->fetch());
        }

        // A transactional migration with DDL is committed implicitly by MariaDB,
        // which leaves the DBAL transaction counter open: start from a clean
        // connection so the next flush does not use a missing savepoint.
        $this->em->getConnection()->close();

        self::$schemaReady = true;
    }

    private function resetDatabase(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            if ($table === 'doctrine_migration_versions') {
                continue;
            }
            $connection->executeStatement('TRUNCATE TABLE '.$connection->quoteIdentifier($table));
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS=1');
        $this->em->clear();
    }

    /**
     * @param bool $acceptLegalTerms the customer accepted the legal documents in force (#92)
     */
    protected function createCustomer(string $email = 'customer@test.com', string $password = 'password', bool $verified = true, bool $acceptLegalTerms = true): Customer
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $customer = (new Customer())
            ->setEmail($email)
            ->setFirstname('Test')
            ->setLastname('Customer')
            ->setBirthDate(new \DateTimeImmutable('1990-01-01'));
        if ($verified) {
            $customer->markEmailVerified(new \DateTimeImmutable());
        }
        $customer->setPassword($hasher->hashPassword($customer, $password));

        $this->em->persist($customer);
        $this->em->flush();

        if ($acceptLegalTerms) {
            static::getContainer()->get(LegalTerms::class)->accept($customer, $this->currentLegalVersions(), new \DateTimeImmutable());
        }

        return $customer;
    }

    /**
     * The version of each legal document in force, as the app sends them (#92).
     *
     * @return array<string, string>
     */
    protected function currentLegalVersions(): array
    {
        $versions = [];
        foreach (static::getContainer()->get(LegalDocumentCatalog::class)->all() as $document) {
            $versions[$document->document->value] = $document->version;
        }

        return $versions;
    }

    /**
     * @param list<string> $roles
     */
    protected function createBackOfficeUser(string $email = 'operator@test.com', string $password = 'password', array $roles = [], bool $deleted = false): User
    {
        ++$this->sequence;
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $address = (new Address())->setNumber('1')->setStreet('Main St')->setCity('Paris')->setCountry('FR');
        $company = (new Company())
            ->setName('Company '.$this->sequence)
            ->setSiret(str_pad((string) $this->sequence, 14, '0', STR_PAD_LEFT))
            ->setSiren(str_pad((string) $this->sequence, 9, '0', STR_PAD_LEFT))
            ->setApe('6201Z')
            ->setJuridicForm('SAS')
            ->setPhone('0102030405')
            ->setAddress($address);

        $user = (new User())
            ->setEmail($email)
            ->setFirstname('Test')
            ->setLastname('Operator')
            ->setRoles($roles)
            ->setCompany($company)
            ->setIsDeleted($deleted);
        $user->setPassword($hasher->hashPassword($user, $password));

        $this->em->persist($address);
        $this->em->persist($company);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function createLocker(
        LockerStatus $status = LockerStatus::AVAILABLE,
        int $minDuration = 60,
        int $maxDuration = 720,
        int $priceCents = 1200,
        int $surchargePercent = 0,
    ): Locker {
        ++$this->sequence;

        $address = (new Address())->setNumber('1')->setStreet('Main St')->setCity('Paris')->setCountry('FR');

        $company = (new Company())
            ->setName('Company '.$this->sequence)
            ->setSiret(str_pad((string) $this->sequence, 14, '0', STR_PAD_LEFT))
            ->setSiren(str_pad((string) $this->sequence, 9, '0', STR_PAD_LEFT))
            ->setApe('6201Z')
            ->setJuridicForm('SAS')
            ->setPhone('0102030405')
            ->setAddress($address);

        $bay = (new LockerBay())
            ->setName('Bay '.$this->sequence)
            ->setLatitude('48.8566000')
            ->setLongitude('2.3522000')
            ->setCompany($company)
            ->setMinDuration($minDuration)
            ->setMaxDuration($maxDuration)
            ->setOvertimeSurchargePercent($surchargePercent)
            ->setAddress(new LockerBayAddress('5', 'Station Sq', '75010', 'Paris', 'FR'));

        $specification = (new Specification())
            ->setName('Spec '.$this->sequence)
            ->setWidth(35)->setHeight(30)->setDepth(45)
            ->setMaterial('Steel')
            ->setIsRechargeable(false);

        $locker = (new Locker())
            ->setNumber($this->sequence)
            ->setPriceCents($priceCents)
            ->setSpecification($specification)
            ->setLockerBay($bay)
            ->setStatus($status);

        $this->em->persist($address);
        $this->em->persist($company);
        $this->em->persist($bay);
        $this->em->persist($specification);
        $this->em->persist($locker);
        $this->em->flush();

        return $locker;
    }

    /**
     * Wires the locker to a door of a device of its bay (#70), creating the
     * device when needed, with the secret "<identifier>-fixture-secret" (#71).
     */
    protected function wireLocker(Locker $locker, string $deviceIdentifier = 'device-1', int $channel = 1): LockerDevice
    {
        $device = $this->em->getRepository(LockerDevice::class)->findOneBy(['identifier' => $deviceIdentifier]);
        if ($device === null) {
            $device = new LockerDevice($deviceIdentifier, $locker->getLockerBay());
            $device->issueCredentials($deviceIdentifier.'-fixture-secret', new \DateTimeImmutable());
        }
        $locker->wireTo($device, $channel);
        $this->em->persist($device);
        $this->em->flush();

        return $device;
    }

    protected function tokenFor(UserInterface $account): string
    {
        return static::getContainer()->get(JWTTokenManagerInterface::class)->create($account);
    }

    /**
     * @param array<string, mixed> $json
     */
    protected function authedRequest(string $method, string $url, string $token, array $json = [], ?string $contentType = null): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        $options = ['headers' => ['Authorization' => 'Bearer '.$token]];
        if ($json !== []) {
            $options['json'] = $json;
        }
        if ($contentType !== null) {
            $options['headers']['Content-Type'] = $contentType;
        }

        return $this->client->request($method, $url, $options);
    }

    /**
     * Emails sent (queued) during the test, optionally only those to one address.
     *
     * @return list<Email>
     */
    protected function sentEmails(?string $to = null): array
    {
        return array_values(array_filter(
            SentEmailRecorder::$emails,
            static fn (Email $email): bool => $to === null || \in_array($to, array_map(static fn ($address) => $address->getAddress(), $email->getTo()), true),
        ));
    }

    protected function lastEmailTo(string $to): Email
    {
        $emails = $this->sentEmails($to);
        self::assertNotEmpty($emails, 'No email sent to '.$to);

        return $emails[array_key_last($emails)];
    }

    /**
     * Kind of an Identity email (header set by AccountMailer).
     */
    protected static function emailType(Email $email): ?string
    {
        return $email->getHeaders()->get('X-Locked-In-Email')?->getBodyAsString();
    }

    /**
     * The token of the link in an email.
     */
    protected static function tokenInEmail(Email $email): string
    {
        self::assertSame(1, preg_match('/[?&]token=([A-Za-z0-9_-]+)/', (string) $email->getHtmlBody(), $matches), 'No link with a token in the email.');

        return $matches[1];
    }

    /**
     * Posts a Stripe event to the webhook, signed with the test secret as
     * Stripe does. A new event id is generated unless one is given.
     *
     * @param array<string, mixed> $object the event's data.object
     * @param int|null              $signedAt timestamp of the signature; now when null
     */
    protected function postStripeEvent(string $type, array $object, ?string $eventId = null, ?int $signedAt = null, bool $validSignature = true): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        $payload = json_encode([
            'id' => $eventId ?? 'evt_'.bin2hex(random_bytes(8)),
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => $object],
        ], JSON_THROW_ON_ERROR);
        $timestamp = $signedAt ?? time();
        $signature = $validSignature
            ? hash_hmac('sha256', $timestamp.'.'.$payload, $_ENV['STRIPE_WEBHOOK_SECRET'] ?? 'whsec_dev_dummy_secret')
            : 'deadbeef';

        return $this->client->request('POST', '/api/stripe/webhook', [
            'headers' => ['Content-Type' => 'application/json', 'Stripe-Signature' => sprintf('t=%d,v1=%s', $timestamp, $signature)],
            'body' => $payload,
        ]);
    }

    /**
     * Replaces Stripe with the in-memory payment gateway for the rest of the test.
     */
    protected function useInMemoryPaymentGateway(): InMemoryPaymentGateway
    {
        $gateway = new InMemoryPaymentGateway();
        static::getContainer()->set(PaymentGatewayInterface::class, $gateway);

        return $gateway;
    }

    /**
     * Holds a slot the only way a customer can: POST /api/payments/intents
     * (#59). Needs useInMemoryPaymentGateway().
     */
    protected function holdSlot(string $token, int|string $locker, \DateTimeImmutable $start, \DateTimeImmutable $end): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', '/api/payments/intents', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
            'json' => ['locker' => (string) $locker, 'startsAt' => $this->iso($start), 'endsAt' => $this->iso($end), 'offSessionConsent' => true],
        ]);
    }

    protected function future(int $daysFromNow, int $hour = 10): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('today 00:00'))->modify(sprintf('+%d days', $daysFromNow))->setTime($hour, 0);
    }

    protected function iso(\DateTimeImmutable $dt): string
    {
        return $dt->format(\DateTimeInterface::ATOM);
    }
}
