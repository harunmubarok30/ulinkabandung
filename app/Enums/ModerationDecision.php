<?php

namespace App\Enums;

enum ModerationDecision: string
{
    case RESTORE = 'RESTORE';
    case TAKEDOWN = 'TAKEDOWN';
}
