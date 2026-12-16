<?php

namespace App\Enums;

/** Status postingan dan komentar Kabar Wargi: langsung tayang, atau disembunyikan Admin setelah dilaporkan. */
enum PostStatus: string
{
    case PUBLISHED = 'PUBLISHED';
    case HIDDEN = 'HIDDEN';
}
