<?php

namespace App\Enums;

enum FacilityStatus: string
{
    case AVAILABLE = 'AVAILABLE';
    case UNAVAILABLE = 'UNAVAILABLE';
    case UNKNOWN = 'UNKNOWN';
}
