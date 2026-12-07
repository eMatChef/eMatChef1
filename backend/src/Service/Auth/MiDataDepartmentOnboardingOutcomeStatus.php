<?php

declare(strict_types=1);

namespace App\Service\Auth;

enum MiDataDepartmentOnboardingOutcomeStatus: string
{
    /** Abteilung was newly created and the user became `mw`. */
    case CREATED = 'created';
    /** Abteilung already existed through its mapping and the user became `mw`. */
    case JOINED = 'joined';
    /** The user already had a membership; it was left unchanged. */
    case ALREADY_MEMBER = 'already_member';
    /** Abteilung does not exist yet: an admin decides with the verified MiData evidence. */
    case ADMIN_REQUESTED = 'admin_requested';
    /** Ordinary member: a join request confirmed by MiData waits for the department's mw or dc. */
    case REQUEST_SENT = 'request_sent';
    /** Ordinary member of an Abteilung without eMatChef department: the request follows once it exists. */
    case RESERVED = 'reserved';
    case DENIED = 'denied';
    case EXPIRED = 'expired';
    case CONFLICT = 'conflict';
    case UNSUPPORTED_STRUCTURE = 'unsupported_structure';
    case UNAVAILABLE = 'unavailable';
}
