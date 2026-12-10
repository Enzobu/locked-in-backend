<?php

namespace App\Tests\Double;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;

/**
 * Records every email sent during a functional test. The kernel resets its
 * services between two requests, which empties Symfony's own message logger:
 * this recorder keeps the emails of all the requests of a test (reset in
 * AbstractApiTestCase::setUp()).
 */
final class SentEmailRecorder
{
    /** @var list<Email> */
    public static array $emails = [];

    #[AsEventListener]
    public function __invoke(MessageEvent $event): void
    {
        $message = $event->getMessage();
        // Queued and sent stages both dispatch the event: keep the first one.
        if ($message instanceof Email && $event->isQueued()) {
            self::$emails[] = $message;
        }
    }
}
