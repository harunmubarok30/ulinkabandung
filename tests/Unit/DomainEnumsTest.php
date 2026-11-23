<?php

namespace Tests\Unit;

use App\Enums\CategoryCode;
use App\Enums\PlaceSource;
use App\Enums\PlaceStatus;
use App\Enums\ReviewStatus;
use App\Enums\SuitabilityTag;
use App\Enums\UserRole;
use PHPUnit\Framework\TestCase;

class DomainEnumsTest extends TestCase
{
    public function test_place_enums_match_database_checks(): void
    {
        $this->assertSame(['DRAFT', 'ACTIVE', 'CLOSED'], array_column(PlaceStatus::cases(), 'value'));
        $this->assertSame(['OSM', 'KOMUNITAS', 'ADMIN'], array_column(PlaceSource::cases(), 'value'));
    }

    public function test_review_and_user_enums_match_database_checks(): void
    {
        $this->assertSame(
            ['PUBLISHED', 'UNDER_MODERATION', 'HIDDEN'],
            array_column(ReviewStatus::cases(), 'value')
        );
        $this->assertSame(['USER', 'OWNER', 'ADMIN'], array_column(UserRole::cases(), 'value'));
    }

    public function test_master_data_enums_match_seed_plan(): void
    {
        $this->assertSame(
            ['cafe', 'kuliner', 'wisata', 'nongkrong'],
            array_column(CategoryCode::cases(), 'value')
        );
        $this->assertSame(
            ['KELUARGA', 'NUGAS', 'ROMBONGAN', 'PASANGAN'],
            array_column(SuitabilityTag::cases(), 'value')
        );
    }
}
