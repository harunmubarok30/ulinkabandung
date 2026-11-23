<?php

namespace App\Enums;

enum PlaceSource: string
{
    case OSM = 'OSM';
    case KOMUNITAS = 'KOMUNITAS';
    case ADMIN = 'ADMIN';
}
