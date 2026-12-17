<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie eine UserSession entstanden ist.
 *
 * LEGACY: per Refresh-Token übernommene Sitzung aus der Zeit vor UserSession.
 */
enum AuthMethod: string
{
    case PASSWORD = 'password';
    case GOOGLE = 'google';
    case MIDATA = 'midata';
    case PASSKEY = 'passkey';
    /** Entsperren auf einem gekoppelten Lager-Gerät mit persönlichem PIN. */
    case DEVICE_PIN = 'device_pin';
    case LEGACY = 'legacy';
}
