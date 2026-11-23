<?php

namespace App\Enums;

enum PlaceReportStatus: string
{
    case OPEN = 'OPEN';
    case RESOLVED = 'RESOLVED';
    case DISMISSED = 'DISMISSED';
}
