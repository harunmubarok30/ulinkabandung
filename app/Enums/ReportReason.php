<?php

namespace App\Enums;

enum ReportReason: string
{
    case SPAM = 'SPAM';
    case SARA = 'SARA';
    case FAKE = 'FAKE';
    case OTHER = 'OTHER';
}
