<?php

namespace App\Notification\Domain\Port;

/**
 * Push notification provider (#93). Implemented with Firebase Cloud
 * Messaging (FcmPushGateway); tests use an in-memory double.
 */
interface PushGatewayInterface
{
    public function send(PushMessage $message): PushDelivery;
}
