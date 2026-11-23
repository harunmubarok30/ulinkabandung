<?php

namespace Tests\Unit;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\District;
use App\Models\Facility;
use App\Models\Favorite;
use App\Models\HelpfulVote;
use App\Models\MenuItem;
use App\Models\ModerationCase;
use App\Models\OpeningHour;
use App\Models\Place;
use App\Models\PlaceFacility;
use App\Models\PlaceOwnership;
use App\Models\PlacePrice;
use App\Models\PlaceReport;
use App\Models\PlaceSubmission;
use App\Models\PlaceSuitability;
use App\Models\Review;
use App\Models\ReviewPhoto;
use App\Models\ReviewReport;
use App\Models\ReviewSuitability;
use App\Models\ReviewVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Tests\TestCase;

class ModelRelationsTest extends TestCase
{
    public function test_place_relations_match_erd(): void
    {
        $place = new Place;

        $this->assertInstanceOf(BelongsTo::class, $place->category());
        $this->assertInstanceOf(BelongsTo::class, $place->district());
        $this->assertInstanceOf(HasMany::class, $place->reviews());
        $this->assertInstanceOf(BelongsToMany::class, $place->facilities());
        $this->assertInstanceOf(HasMany::class, $place->openingHours());
        $this->assertInstanceOf(HasOne::class, $place->price());
        $this->assertInstanceOf(HasMany::class, $place->menuItems());
        $this->assertInstanceOf(HasMany::class, $place->suitabilities());
        $this->assertInstanceOf(HasMany::class, $place->favorites());
        $this->assertInstanceOf(HasMany::class, $place->ownerships());
        $this->assertInstanceOf(HasMany::class, $place->reports());
        $this->assertInstanceOf(HasMany::class, $place->submissions());
    }

    public function test_review_relations_match_erd(): void
    {
        $review = new Review;

        $this->assertInstanceOf(BelongsTo::class, $review->place());
        $this->assertInstanceOf(BelongsTo::class, $review->user());
        $this->assertInstanceOf(HasMany::class, $review->photos());
        $this->assertInstanceOf(HasMany::class, $review->versions());
        $this->assertInstanceOf(HasMany::class, $review->suitabilities());
        $this->assertInstanceOf(HasMany::class, $review->helpfulVotes());
        $this->assertInstanceOf(HasMany::class, $review->reports());
        $this->assertInstanceOf(HasMany::class, $review->moderationCases());
    }

    public function test_contribution_relations_match_erd(): void
    {
        $this->assertInstanceOf(BelongsTo::class, (new PlaceSubmission)->submitter());
        $this->assertInstanceOf(BelongsTo::class, (new PlaceSubmission)->reviewer());
        $this->assertInstanceOf(BelongsTo::class, (new PlaceOwnership)->submission());
        $this->assertInstanceOf(BelongsTo::class, (new PlaceOwnership)->reviewer());
        $this->assertInstanceOf(BelongsTo::class, (new PlaceReport)->reporter());
        $this->assertInstanceOf(BelongsTo::class, (new PlaceReport)->handler());
        $this->assertInstanceOf(BelongsTo::class, (new ReviewReport)->reporter());
        $this->assertInstanceOf(BelongsTo::class, (new ReviewReport)->moderationCase());
        $this->assertInstanceOf(BelongsTo::class, (new ModerationCase)->moderator());
        $this->assertInstanceOf(HasMany::class, (new ModerationCase)->reports());
        $this->assertInstanceOf(BelongsTo::class, (new AuditLog)->actor());
        $this->assertInstanceOf(HasMany::class, (new Category)->places());
        $this->assertInstanceOf(HasMany::class, (new District)->places());
        $this->assertInstanceOf(HasMany::class, (new Facility)->placeFacilities());
        $this->assertInstanceOf(BelongsTo::class, (new PlaceFacility)->facility());
        $this->assertInstanceOf(BelongsTo::class, (new OpeningHour)->place());
        $this->assertInstanceOf(BelongsTo::class, (new PlacePrice)->place());
        $this->assertInstanceOf(BelongsTo::class, (new MenuItem)->place());
        $this->assertInstanceOf(BelongsTo::class, (new PlaceSuitability)->place());
        $this->assertInstanceOf(BelongsTo::class, (new Favorite)->user());
        $this->assertInstanceOf(BelongsTo::class, (new HelpfulVote)->review());
        $this->assertInstanceOf(BelongsTo::class, (new ReviewPhoto)->review());
        $this->assertInstanceOf(BelongsTo::class, (new ReviewVersion)->review());
        $this->assertInstanceOf(BelongsTo::class, (new ReviewSuitability)->review());
    }

    public function test_user_has_domain_relations(): void
    {
        $user = new User;

        $this->assertInstanceOf(HasMany::class, $user->reviews());
        $this->assertInstanceOf(HasMany::class, $user->favorites());
        $this->assertInstanceOf(HasMany::class, $user->helpfulVotes());
        $this->assertInstanceOf(HasMany::class, $user->submissions());
        $this->assertInstanceOf(HasMany::class, $user->ownerships());
        $this->assertInstanceOf(HasMany::class, $user->placeReports());
        $this->assertInstanceOf(HasMany::class, $user->reviewReports());
        $this->assertInstanceOf(HasMany::class, $user->moderatedCases());
    }

    public function test_place_average_rating_handles_empty_reviews(): void
    {
        $place = new Place;
        $place->rating_sum = 0;
        $place->review_count = 0;

        $this->assertNull($place->averageRating());

        $place->rating_sum = 45;
        $place->review_count = 10;

        $this->assertSame(4.5, $place->averageRating());
    }

    public function test_moderation_case_detects_overdue(): void
    {
        $open = (new ModerationCase)->forceFill([
            'status' => 'OPEN',
            'due_at' => now()->subHour()->toDateTimeString(),
        ]);

        $this->assertTrue($open->isOverdue());

        $fresh = (new ModerationCase)->forceFill([
            'status' => 'OPEN',
            'due_at' => now()->addHour()->toDateTimeString(),
        ]);

        $this->assertFalse($fresh->isOverdue());
    }
}
