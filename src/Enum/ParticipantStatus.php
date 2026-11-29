<?php

namespace App\Enum;

enum ParticipantStatus: string
{
    /** En réserve, attend de remplacer un coéquipier. */
    case Queued = 'queued';
    /** En piste, face à son adversaire. */
    case Active = 'active';
    case Eliminated = 'eliminated';
}
