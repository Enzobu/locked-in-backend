<?php

namespace App\DataFixtures;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\LockerBayAddress;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Enum\DoorState;
use App\Device\Domain\Entity\LockerEvent;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Identity\Domain\Entity\Address;
use App\Device\Domain\Enum\LockerActionType;
use App\Device\Domain\Enum\LockerEventType;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\LegalAcceptance;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Enum\LegalDocument;
use App\Payment\Domain\Enum\PaymentStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    // Doors driven by one locker board in the fixtures (#70).
    private const DOORS_PER_DEVICE = 8;
    public const DEV_DEVICE_IDENTIFIER = 'dev-device';
    // Secret of every fixture board: "<identifier>-fixture-secret" (#71).
    public const DEVICE_SECRET_SUFFIX = '-fixture-secret';

    private const CITIES = [
        ['name' => 'Paris', 'postalCode' => '75001', 'lat' => 48.8566130, 'lng' => 2.3522220],
        ['name' => 'Marseille', 'postalCode' => '13001', 'lat' => 43.2964820, 'lng' => 5.3697800],
        ['name' => 'Lyon', 'postalCode' => '69001', 'lat' => 45.7640430, 'lng' => 4.8356590],
        ['name' => 'Toulouse', 'postalCode' => '31000', 'lat' => 43.6046520, 'lng' => 1.4442090],
        ['name' => 'Nice', 'postalCode' => '06000', 'lat' => 43.7101730, 'lng' => 7.2619530],
        ['name' => 'Nantes', 'postalCode' => '44000', 'lat' => 47.2183710, 'lng' => -1.5536210],
        ['name' => 'Montpellier', 'postalCode' => '34000', 'lat' => 43.6107690, 'lng' => 3.8767160],
        ['name' => 'Strasbourg', 'postalCode' => '67000', 'lat' => 48.5734050, 'lng' => 7.7521110],
        ['name' => 'Bordeaux', 'postalCode' => '33000', 'lat' => 44.8377890, 'lng' => -0.5791800],
        ['name' => 'Lille', 'postalCode' => '59000', 'lat' => 50.6292500, 'lng' => 3.0572560],
    ];

    // Streets of the locker bays (#94: a bay has its own address).
    private const BAY_STREETS = ['Rue de la Gare', 'Place du Marché', 'Avenue de la République', 'Boulevard Victor Hugo', 'Rue du Port'];

    /**
     * @param array<string, array{version: string, url: string}> $legalDocuments the legal documents in force (#92)
     */
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%app.legal_documents%')]
        private readonly array $legalDocuments = [],
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $fakerFactoryClass = 'Faker\\Factory';
        if (!class_exists($fakerFactoryClass)) {
            throw new \RuntimeException('fakerphp/faker is required. Run: composer require --dev fakerphp/faker');
        }

        $faker = $fakerFactoryClass::create('fr_FR');
        $faker->seed(20260303);

        $profile = $this->resolveFixturesProfile();

        $specificationIds = $this->createSpecifications($manager);
        [$companyIds, $customerIds] = $this->createCompaniesUsersCustomers(
            $manager,
            $faker,
            $profile['companyCount'],
            $profile['customerCount'],
        );

        $this->createParksAndReservations(
            $manager,
            $faker,
            $companyIds,
            $customerIds,
            $specificationIds,
            $profile['minBayCount'],
            $profile['maxBayCount'],
            $profile['minLockerCount'],
            $profile['maxLockerCount'],
            $profile['minReservationCount'],
            $profile['maxReservationCount'],
        );
    }

    /**
     * @return int[]
     */
    private function createSpecifications(ObjectManager $manager): array
    {
        $specs = [
            ['name' => 'S - Compact', 'w' => 25, 'h' => 20, 'd' => 35, 'material' => 'Steel', 'rechargeable' => false],
            ['name' => 'M - Standard', 'w' => 35, 'h' => 30, 'd' => 45, 'material' => 'Steel', 'rechargeable' => false],
            ['name' => 'M+ - Recharge', 'w' => 40, 'h' => 35, 'd' => 50, 'material' => 'Steel', 'rechargeable' => true],
            ['name' => 'L - Cargo', 'w' => 50, 'h' => 45, 'd' => 60, 'material' => 'Aluminum', 'rechargeable' => true],
            ['name' => 'XL - Premium', 'w' => 60, 'h' => 60, 'd' => 70, 'material' => 'Composite', 'rechargeable' => true],
        ];

        $ids = [];
        foreach ($specs as $spec) {
            $entity = (new Specification())
                ->setName($spec['name'])
                ->setWidth($spec['w'])
                ->setHeight($spec['h'])
                ->setDepth($spec['d'])
                ->setMaterial($spec['material'])
                ->setIsRechargeable($spec['rechargeable']);

            $manager->persist($entity);
            $ids[] = $entity;
        }

        $manager->flush();

        return array_map(static fn (Specification $s): int => (int) $s->getId(), $ids);
    }

    /**
     * @return array{0: int[], 1: int[]}
     */
    private function createCompaniesUsersCustomers(ObjectManager $manager, object $faker, int $companyCount, int $customerCount): array
    {
        $companies = [];
        $customers = [];

        for ($i = 1; $i <= $companyCount; ++$i) {
            $city = self::CITIES[($i - 1) % count(self::CITIES)]['name'];

            $address = (new Address())
                ->setNumber((string) $faker->numberBetween(1, 220))
                ->setStreet($faker->streetName())
                ->setCity($city)
                ->setCountry('France')
                ->setComplement($faker->boolean(30) ? ('Batiment '.$faker->randomLetter().$faker->numberBetween(1, 9)) : null);

            $company = (new Company())
                ->setName(sprintf('Societe%02d', $i))
                ->setSiret(sprintf('%014d', 10000000000000 + $i))
                ->setSiren(sprintf('%09d', 100000000 + $i))
                ->setApe('6201Z')
                ->setJuridicForm($faker->randomElement(['SAS', 'SARL']))
                ->setPhone('+33'.sprintf('%09d', $faker->numberBetween(100000000, 999999999)))
                ->setAddress($address);

            $user = (new User())
                ->setEmail(sprintf('admin@societe%02d.com', $i))
                ->setFirstname('Admin')
                ->setLastname(sprintf('Societe%02d', $i))
                ->setRoles(['ROLE_USER'])
                ->setCompany($company);
            $user->setPassword($this->passwordHasher->hashPassword($user, 'password'));

            $manager->persist($address);
            $manager->persist($company);
            $manager->persist($user);

            $companies[] = $company;
        }

        $superAdmin = (new User())
            ->setEmail('superadmin@openinnov.com')
            ->setFirstname('Super')
            ->setLastname('Admin')
            ->setRoles(['ROLE_ADMIN', 'ROLE_USER'])
            ->setCompany($companies[0]);
        $superAdmin->setPassword($this->passwordHasher->hashPassword($superAdmin, 'password'));
        $manager->persist($superAdmin);

        for ($i = 1; $i <= $customerCount; ++$i) {
            $city = self::CITIES[array_rand(self::CITIES)]['name'];

            $customerAddress = (new Address())
                ->setNumber((string) $faker->numberBetween(1, 220))
                ->setStreet($faker->streetName())
                ->setCity($city)
                ->setCountry('France');

            $customer = (new Customer())
                ->setEmail(sprintf('customer%d@openinnov.com', $i))
                ->setFirstname($faker->firstName())
                ->setLastname($faker->lastName())
                ->setBirthDate(\DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-55 years', '-20 years')))
                ->setRoles(['ROLE_CUSTOMER'])
                ->setStripeCustomerId(null)
                ->markEmailVerified(new \DateTimeImmutable());

            $customer->addAddress($customerAddress);
            $customer->setPassword($this->passwordHasher->hashPassword($customer, 'password'));

            $manager->persist($customerAddress);
            $manager->persist($customer);

            // The fixture customers accepted the legal documents in force (#92).
            foreach (LegalDocument::cases() as $document) {
                $version = $this->legalDocuments[$document->value]['version'] ?? null;
                if ($version !== null) {
                    $manager->persist(new LegalAcceptance($customer, $document, $version, new \DateTimeImmutable()));
                }
            }

            $customers[] = $customer;
        }

        $manager->flush();

        return [
            array_map(static fn (Company $company): int => (int) $company->getId(), $companies),
            array_map(static fn (Customer $customer): int => (int) $customer->getId(), $customers),
        ];
    }

    /**
     * @param int[] $companyIds
     * @param int[] $customerIds
     * @param int[] $specificationIds
     */
    private function createParksAndReservations(
        ObjectManager $manager,
        object $faker,
        array $companyIds,
        array $customerIds,
        array $specificationIds,
        int $minBayCount,
        int $maxBayCount,
        int $minLockerCount,
        int $maxLockerCount,
        int $minReservationCount,
        int $maxReservationCount,
    ): void {
        if (!$manager instanceof EntityManagerInterface) {
            throw new \RuntimeException('EntityManagerInterface is required to load fixtures.');
        }

        $entityManager = $manager;
        $now = new \DateTimeImmutable();

        foreach ($companyIds as $index => $companyId) {
            $city = self::CITIES[$index % count(self::CITIES)];

            $bayCount = $faker->numberBetween($minBayCount, $maxBayCount);
            for ($bayIndex = 1; $bayIndex <= $bayCount; ++$bayIndex) {
                /** @var Company $company */
                $company = $entityManager->getReference(Company::class, $companyId);

                $lockerBay = (new LockerBay())
                    ->setName(sprintf('%s Hub %d', $city['name'], $bayIndex))
                    ->setCompany($company)
                    ->setLatitude(number_format($city['lat'] + ($faker->numberBetween(-800, 800) / 100000), 7, '.', ''))
                    ->setLongitude(number_format($city['lng'] + ($faker->numberBetween(-800, 800) / 100000), 7, '.', ''))
                    ->setMinDuration($faker->randomElement([15, 30, 60]))
                    ->setMaxDuration($faker->randomElement([720, 1440, 2880]))
                    ->setOvertimeSurchargePercent($faker->randomElement([0, 0, 10, 15, 20, 25]))
                    ->setAddress(new LockerBayAddress(
                        number: (string) (10 * $bayIndex + $index),
                        street: self::BAY_STREETS[($index + $bayIndex) % count(self::BAY_STREETS)],
                        postalCode: $city['postalCode'],
                        city: $city['name'],
                        country: 'FR',
                    ));

                $entityManager->persist($lockerBay);
                $entityManager->flush();

                $lockerBayId = (int) $lockerBay->getId();

                $lockerCount = $faker->numberBetween($minLockerCount, $maxLockerCount);
                $device = null;
                for ($lockerNumber = 1; $lockerNumber <= $lockerCount; ++$lockerNumber) {
                    // One board per DOORS_PER_DEVICE lockers; the very first board
                    // is "dev-device", the default of the fake device (docs/locker-websocket.md).
                    $channel = ($lockerNumber - 1) % self::DOORS_PER_DEVICE + 1;
                    if ($channel === 1) {
                        $boardIndex = intdiv($lockerNumber - 1, self::DOORS_PER_DEVICE) + 1;
                        $identifier = $index === 0 && $bayIndex === 1 && $boardIndex === 1
                            ? self::DEV_DEVICE_IDENTIFIER
                            : sprintf('board-c%02d-b%02d-%d', $index + 1, $bayIndex, $boardIndex);
                        /** @var LockerBay $deviceBay */
                        $deviceBay = $entityManager->getReference(LockerBay::class, $lockerBayId);
                        $device = new LockerDevice($identifier, $deviceBay);
                        $device->issueCredentials($identifier.self::DEVICE_SECRET_SUFFIX, $now);
                        $entityManager->persist($device);
                    }

                    $status = $this->randomLockerStatus($faker);
                    $specificationId = $specificationIds[array_rand($specificationIds)];
                    /** @var LockerBay $lockerBayRef */
                    $lockerBayRef = $entityManager->getReference(LockerBay::class, $lockerBayId);
                    /** @var Specification $specification */
                    $specification = $entityManager->getReference(Specification::class, $specificationId);

                    $locker = (new Locker())
                        ->setNumber($lockerNumber)
                        ->setSpecification($specification)
                        ->setPriceCents($faker->numberBetween(250, 2000))
                        ->setLockerBay($lockerBayRef)
                        ->setStatus($status)
                        ->setLastSeenAt($this->lastSeenForStatus($status, $now, $faker))
                        ->wireTo($device, $channel);
                    // Last door state reported by the board (#89): closed, unless in use.
                    $locker->recordDoorState(
                        $status === LockerStatus::OCCUPIED && $faker->boolean(20) ? DoorState::OPEN : DoorState::CLOSED,
                        $now->modify(sprintf('-%d minutes', $faker->numberBetween(1, 600))),
                    );

                    $entityManager->persist($locker);

                    $reservationCount = $faker->numberBetween($minReservationCount, $maxReservationCount);
                    for ($r = 0; $r < $reservationCount; ++$r) {
                        $customerId = $customerIds[array_rand($customerIds)];
                        /** @var Customer $customer */
                        $customer = $entityManager->getReference(Customer::class, $customerId);

                        [$startsAt, $endsAt, $reservationStatus] = $this->randomReservationWindow($now, $faker);

                        $reservation = (new Reservation())
                            ->setCustomer($customer)
                            ->setLocker($locker)
                            ->setStartsAt($startsAt)
                            ->setEndsAt($endsAt)
                            ->setCurrency('eur')
                            ->setPlannedAmountCents($this->computePlannedAmountCents((int) $locker->getPriceCents(), $startsAt, $endsAt));
                        // Booked with the consent to the off-session overtime charge (#92).
                        $reservation->recordOffSessionConsent($startsAt->modify('-1 day'), (string) ($this->legalDocuments[LegalDocument::TERMS_OF_SALE->value]['version'] ?? 'fixtures'));

                        $this->applyReservationStatus(
                            $reservation,
                            $reservationStatus,
                            sprintf('pi_fixture_%02d_%02d_%03d_%02d', $index + 1, $bayIndex, $lockerNumber, $r + 1),
                        );

                        $this->hydrateOvertimeFixtureData($reservation, $locker, $reservationStatus, $faker);

                        $entityManager->persist($reservation);

                        if ($faker->boolean(18)) {
                            $event = (new LockerEvent())
                                ->setLocker($locker)
                                ->setReservation($reservation)
                                ->setType($reservationStatus === ReservationStatus::ACTIVE ? LockerEventType::DOOR_OPENED : LockerEventType::DOOR_CLOSED)
                                ->setOccurredAt($startsAt)
                                ->setPayload(['status' => $reservationStatus->value]);
                            $entityManager->persist($event);
                        }

                        if ($faker->boolean(15)) {
                            $actionStatus = $faker->randomElement([
                                LockerActionStatus::SUCCESS,
                                LockerActionStatus::SENT,
                                LockerActionStatus::FAILED,
                            ]);

                            $action = (new LockerAction())
                                ->setLocker($locker)
                                ->setReservation($reservation)
                                ->setType(LockerActionType::OPEN)
                                ->setStatus($actionStatus)
                                ->setRequestedByCustomer($customer)
                                ->setProcessedAt($startsAt->modify('+1 minute'));

                            if ($actionStatus === LockerActionStatus::FAILED) {
                                $action->setErrorMessage('Temporary communication timeout.');
                            }

                            $entityManager->persist($action);
                        }
                    }
                }

                $entityManager->flush();
                $entityManager->clear();
            }
        }

        $entityManager->flush();
    }

    private function randomLockerStatus(object $faker): LockerStatus
    {
        $roll = $faker->numberBetween(1, 100);

        return match (true) {
            $roll <= 10 => LockerStatus::OFFLINE,
            $roll <= 18 => LockerStatus::OUT_OF_ORDER,
            $roll <= 45 => LockerStatus::OCCUPIED,
            $roll <= 62 => LockerStatus::RESERVED,
            default => LockerStatus::AVAILABLE,
        };
    }

    private function lastSeenForStatus(LockerStatus $status, \DateTimeImmutable $now, object $faker): \DateTimeImmutable
    {
        return match ($status) {
            LockerStatus::OFFLINE => $now->modify('-'.$faker->numberBetween(4, 48).' hours'),
            LockerStatus::OUT_OF_ORDER => $now->modify('-'.$faker->numberBetween(2, 12).' hours'),
            default => $now->modify('-'.$faker->numberBetween(1, 120).' minutes'),
        };
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: ReservationStatus}
     */
    private function randomReservationWindow(\DateTimeImmutable $now, object $faker): array
    {
        $bucketRoll = $faker->numberBetween(1, 100);

        if ($bucketRoll <= 60) {
            $startsAt = $now->modify('-'.$faker->numberBetween(2, 180).' days -'.$faker->numberBetween(0, 20).' hours');
            $endsAt = $startsAt->modify('+'.$faker->numberBetween(30, 360).' minutes');
            $status = $faker->randomElement([
                ReservationStatus::COMPLETED,
                ReservationStatus::COMPLETED,
                ReservationStatus::CANCELLED,
                ReservationStatus::EXPIRED,
            ]);

            return [$startsAt, $endsAt, $status];
        }

        if ($bucketRoll <= 90) {
            $startsAt = $now->modify('+'.$faker->numberBetween(1, 120).' days +'.$faker->numberBetween(0, 20).' hours');
            $endsAt = $startsAt->modify('+'.$faker->numberBetween(30, 300).' minutes');
            $status = $faker->boolean(75) ? ReservationStatus::CONFIRMED : ReservationStatus::PENDING;

            return [$startsAt, $endsAt, $status];
        }

        $startsAt = $now->modify('-'.$faker->numberBetween(5, 180).' minutes');
        $endsAt = $now->modify('+'.$faker->numberBetween(10, 240).' minutes');

        return [$startsAt, $endsAt, ReservationStatus::ACTIVE];
    }

    private function computePlannedAmountCents(int $priceCentsPerHour, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): int
    {
        $durationMinutes = max(1, (int) ceil(($endsAt->getTimestamp() - $startsAt->getTimestamp()) / 60));

        return (int) ceil(($durationMinutes * max(0, $priceCentsPerHour)) / 60);
    }

    private function mapPaymentStatusFromReservationStatus(ReservationStatus $reservationStatus): PaymentStatus
    {
        return match ($reservationStatus) {
            ReservationStatus::PENDING => PaymentStatus::REQUIRES_PAYMENT_METHOD,
            ReservationStatus::CONFIRMED, ReservationStatus::ACTIVE, ReservationStatus::COMPLETED => PaymentStatus::SUCCEEDED,
            ReservationStatus::CANCELLED => PaymentStatus::CANCELED,
            ReservationStatus::EXPIRED => PaymentStatus::FAILED,
        };
    }

    /**
     * Drives a new reservation to the target status through the entity
     * transitions, as the real flows do. A COMPLETED reservation is left
     * CONFIRMED: hydrateOvertimeFixtureData() closes it.
     */
    private function applyReservationStatus(Reservation $reservation, ReservationStatus $status, string $paymentIntentId): void
    {
        $paymentStatus = $this->mapPaymentStatusFromReservationStatus($status);

        match ($status) {
            ReservationStatus::PENDING => $reservation->recordPayment($paymentIntentId, $paymentStatus),
            ReservationStatus::CONFIRMED, ReservationStatus::COMPLETED => $this->confirm($reservation, $paymentIntentId),
            ReservationStatus::ACTIVE => $this->confirm($reservation, $paymentIntentId)->start(),
            ReservationStatus::CANCELLED => $reservation->failPayment($paymentStatus, $reservation->getStartsAt() ?? new \DateTimeImmutable()),
            ReservationStatus::EXPIRED => $reservation->expire(),
        };

        if (in_array($status, [ReservationStatus::CANCELLED, ReservationStatus::EXPIRED], true)) {
            $reservation->recordPayment($paymentIntentId, $paymentStatus);
        }
    }

    private function confirm(Reservation $reservation, string $paymentIntentId): Reservation
    {
        $reservation->recordPayment($paymentIntentId, PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $reservation->confirmPayment();

        return $reservation;
    }

    private function hydrateOvertimeFixtureData(Reservation $reservation, Locker $locker, ReservationStatus $reservationStatus, object $faker): void
    {
        if ($reservationStatus !== ReservationStatus::COMPLETED) {
            return;
        }

        $endsAt = $reservation->getEndsAt();
        if (!$endsAt instanceof \DateTimeImmutable) {
            return;
        }

        if (!$faker->boolean(35)) {
            $reservation->complete($endsAt, 0, 0);

            return;
        }

        $overtimeMinutes = $faker->numberBetween(6, 120);
        $actualEndsAt = $endsAt->modify(sprintf('+%d minutes', $overtimeMinutes));

        $billableMinutes = max(0, $overtimeMinutes - 5);
        if ($billableMinutes === 0) {
            $reservation->complete($actualEndsAt, $overtimeMinutes, 0);

            return;
        }

        $steps = (int) ceil($billableMinutes / 15);
        $stepPriceCents = (int) ceil(max(0, (int) $locker->getPriceCents()) / 4);
        $baseOvertimeAmountCents = $steps * $stepPriceCents;
        $surchargePercent = max(0, (int) ($locker->getLockerBay()?->getOvertimeSurchargePercent() ?? 0));
        $overtimeAmountCents = (int) ceil($baseOvertimeAmountCents * (100 + $surchargePercent) / 100);

        $reservation->complete($actualEndsAt, $overtimeMinutes, $overtimeAmountCents);
        $reservation->recordOvertimePayment(
            sprintf('pi_over_fixture_%d', $faker->numberBetween(100000, 999999)),
            $faker->boolean(85) ? PaymentStatus::SUCCEEDED : PaymentStatus::FAILED,
        );
    }

    /**
     * @return array{
     *     mode:string,
     *     companyCount:int,
     *     customerCount:int,
     *     minBayCount:int,
     *     maxBayCount:int,
     *     minLockerCount:int,
     *     maxLockerCount:int,
     *     minReservationCount:int,
     *     maxReservationCount:int
     * }
     */
    private function resolveFixturesProfile(): array
    {
        $modeRaw = $_SERVER['FIXTURES_MODE'] ?? $_ENV['FIXTURES_MODE'] ?? getenv('FIXTURES_MODE');
        $mode = is_string($modeRaw) ? strtolower(trim($modeRaw)) : '';
        if (!in_array($mode, ['full', 'light'], true)) {
            $mode = 'light';
        }

        if ($mode === 'light') {
            return [
                'mode' => 'light',
                'companyCount' => 2,
                'customerCount' => 2,
                'minBayCount' => 2,
                'maxBayCount' => 2,
                'minLockerCount' => 1,
                'maxLockerCount' => 2,
                'minReservationCount' => 0,
                'maxReservationCount' => 1,
            ];
        }

        return [
            'mode' => 'full',
            'companyCount' => 20,
            'customerCount' => 10,
            'minBayCount' => 3,
            'maxBayCount' => 6,
            'minLockerCount' => 10,
            'maxLockerCount' => 30,
            'minReservationCount' => 1,
            'maxReservationCount' => 20,
        ];
    }
}
