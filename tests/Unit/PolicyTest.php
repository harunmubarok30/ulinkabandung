<?php

namespace Tests\Unit;

use App\Models\ModerationCase;
use App\Models\Review;
use App\Models\User;
use App\Policies\ModerationCasePolicy;
use App\Policies\ReviewPolicy;
use PHPUnit\Framework\TestCase;

/** Kebijakan yang tidak butuh basis data (yang butuh ada di Feature\ReviewFlowTest). */
class PolicyTest extends TestCase
{
    private function user(int $id, string $role = 'USER'): User
    {
        // Tanpa basis data: dianggap selalu ada peninjau lain, jadi aturan "tidak meninjau milik sendiri" berlaku.
        return (new class extends User
        {
            public function isSoleReviewer(): bool
            {
                return false;
            }
        })->forceFill(['id' => $id, 'role' => $role]);
    }

    private function review(int $userId, string $status = 'PUBLISHED'): Review
    {
        return (new Review)->forceFill(['id' => 1, 'user_id' => $userId, 'status' => $status]);
    }

    public function test_only_author_can_update_a_published_review(): void
    {
        $policy = new ReviewPolicy;

        $this->assertTrue($policy->update($this->user(1), $this->review(1))->allowed());
        $this->assertFalse($policy->update($this->user(2), $this->review(1))->allowed());
    }

    public function test_review_under_moderation_or_hidden_cannot_be_updated(): void
    {
        $policy = new ReviewPolicy;

        $this->assertFalse($policy->update($this->user(1), $this->review(1, 'UNDER_MODERATION'))->allowed());
        $this->assertFalse($policy->update($this->user(1), $this->review(1, 'HIDDEN'))->allowed());
    }

    public function test_cannot_report_own_review(): void
    {
        $policy = new ReviewPolicy;

        $this->assertFalse($policy->report($this->user(1), $this->review(1))->allowed());
        $this->assertTrue($policy->report($this->user(2), $this->review(1))->allowed());
    }

    /** Pemilik Tempat butuh basis data (tempat yang ia kelola); diuji di Feature\PlaceOwnerRoleTest. */
    public function test_admin_cannot_moderate_own_review_and_users_cannot_moderate(): void
    {
        $policy = new ReviewPolicy;

        $this->assertFalse($policy->moderate($this->user(1, 'ADMIN'), $this->review(1))->allowed());
        $this->assertTrue($policy->moderate($this->user(3, 'ADMIN'), $this->review(1))->allowed());
        $this->assertFalse($policy->moderate($this->user(4, 'USER'), $this->review(1))->allowed());
    }

    public function test_only_place_owner_and_admin_open_case_list(): void
    {
        $policy = new ModerationCasePolicy;
        $case = new ModerationCase;

        $this->assertFalse($policy->viewAny($this->user(1, 'USER')));
        $this->assertFalse($policy->resolve($this->user(1, 'USER'), $case));

        $this->assertTrue($policy->viewAny($this->user(2, 'OWNER')));
        $this->assertTrue($policy->resolve($this->user(2, 'OWNER'), $case));

        $this->assertTrue($policy->viewAny($this->user(3, 'ADMIN')));
        $this->assertTrue($policy->resolve($this->user(3, 'ADMIN'), $case));
    }
}
