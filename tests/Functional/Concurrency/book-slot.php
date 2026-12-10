<?php

/*
 * Books a slot through the CreateReservation use case in its own PHP process,
 * so ReservationConcurrencyTest can run two bookings truly in parallel.
 *
 * Usage (APP_ENV=test): php book-slot.php <customerId> <lockerId> <startsAt> <endsAt> <notBefore>
 * Waits until the <notBefore> unix time (float), then books. Prints "booked",
 * "conflict" (SlotAlreadyBooked), or the error.
 */

use App\Booking\Application\CreateReservation\CreateReservation;
use App\Booking\Application\CreateReservation\CreateReservationCommand;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Identity\Domain\Entity\Customer;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';
(new Dotenv())->bootEnv($root.'/.env');

$kernel = new Kernel('test', true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');

/** @var EntityManagerInterface $em */
$em = $container->get(EntityManagerInterface::class);
$customer = $em->find(Customer::class, (int) $argv[1]) ?? throw new RuntimeException('Unknown customer.');
/** @var CreateReservation $createReservation */
$createReservation = $container->get(CreateReservation::class);
$command = new CreateReservationCommand($customer, (int) $argv[2], new DateTimeImmutable($argv[3]), new DateTimeImmutable($argv[4]));

while (microtime(true) < (float) $argv[5]) {
    usleep(500);
}

try {
    $createReservation($command);
    echo 'booked';
} catch (SlotAlreadyBooked) {
    echo 'conflict';
} catch (Throwable $e) {
    echo get_class($e).': '.$e->getMessage();
    exit(1);
}
