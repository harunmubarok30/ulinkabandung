<?php

namespace App\Enums;

enum ReviewStatus: string
{
    case PUBLISHED = 'PUBLISHED';
    case UNDER_MODERATION = 'UNDER_MODERATION';
    case HIDDEN = 'HIDDEN';
}
