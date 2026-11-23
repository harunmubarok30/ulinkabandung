<?php

namespace App\Enums;

enum PlaceReportKind: string
{
    case CLOSED = 'CLOSED';
    case WRONG_INFO = 'WRONG_INFO';
    case DUPLICATE = 'DUPLICATE';
    case OTHER = 'OTHER';
}
