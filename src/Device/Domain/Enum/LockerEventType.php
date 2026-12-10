<?php

namespace App\Device\Domain\Enum;

/**
 * What a locker event records (#72, docs/locker-websocket.md).
 */
enum LockerEventType: string
{
    // Commands sent to a board and their outcome.
    case COMMAND_SENT = 'command_sent';
    case COMMAND_RESULT = 'command_result';
    case COMMAND_EXPIRED = 'command_expired';
    case COMMAND_UNDELIVERABLE = 'command_undeliverable';
    // Door sensor.
    case DOOR_OPENED = 'door_opened';
    case DOOR_CLOSED = 'door_closed';
    // Board presence.
    case DEVICE_OFFLINE = 'device_offline';
    case DEVICE_ONLINE = 'device_online';
    // Alerts: an opening no command explains, a door left open.
    case ALERT_DOOR_FORCED = 'alert_door_forced';
    case ALERT_DOOR_LEFT_OPEN = 'alert_door_left_open';

    /**
     * @return list<self>
     */
    public static function alerts(): array
    {
        return [self::ALERT_DOOR_FORCED, self::ALERT_DOOR_LEFT_OPEN];
    }
}
