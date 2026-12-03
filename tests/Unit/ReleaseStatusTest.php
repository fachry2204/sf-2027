<?php

namespace Tests\Unit;

use App\V2\Domains\Aggregator\Enums\ReleaseStatus;
use PHPUnit\Framework\TestCase;

class ReleaseStatusTest extends TestCase
{
    public function test_draft_only_transitions_to_pending(): void
    {
        $this->assertTrue(ReleaseStatus::Draft->canTransitionTo(ReleaseStatus::Pending));
        $this->assertFalse(ReleaseStatus::Draft->canTransitionTo(ReleaseStatus::Review));
        $this->assertFalse(ReleaseStatus::Draft->canTransitionTo(ReleaseStatus::Released));
        $this->assertFalse(ReleaseStatus::Draft->canTransitionTo(ReleaseStatus::Rejected));
        $this->assertFalse(ReleaseStatus::Draft->canTransitionTo(ReleaseStatus::Revision));
    }

    public function test_rejected_transitions_to_revision_only(): void
    {
        $this->assertTrue(ReleaseStatus::Rejected->canTransitionTo(ReleaseStatus::Revision));
        $this->assertFalse(ReleaseStatus::Rejected->canTransitionTo(ReleaseStatus::Pending));
        $this->assertFalse(ReleaseStatus::Rejected->canTransitionTo(ReleaseStatus::Review));
        $this->assertFalse(ReleaseStatus::Rejected->canTransitionTo(ReleaseStatus::Uploading));
        $this->assertFalse(ReleaseStatus::Rejected->canTransitionTo(ReleaseStatus::Released));
    }

    public function test_revision_transitions_to_prior_processing_statuses(): void
    {
        foreach ([ReleaseStatus::Pending, ReleaseStatus::Review, ReleaseStatus::Uploading, ReleaseStatus::Rejected] as $target) {
            $this->assertTrue(ReleaseStatus::Revision->canTransitionTo($target), "revision should transition to {$target->value}");
        }

        $this->assertFalse(ReleaseStatus::Revision->canTransitionTo(ReleaseStatus::Released));
        $this->assertFalse(ReleaseStatus::Revision->canTransitionTo(ReleaseStatus::Draft));
    }

    public function test_pending_transitions_to_review_or_rejected(): void
    {
        $this->assertTrue(ReleaseStatus::Pending->canTransitionTo(ReleaseStatus::Review));
        $this->assertTrue(ReleaseStatus::Pending->canTransitionTo(ReleaseStatus::Rejected));
        $this->assertFalse(ReleaseStatus::Pending->canTransitionTo(ReleaseStatus::Uploading));
        $this->assertFalse(ReleaseStatus::Pending->canTransitionTo(ReleaseStatus::Released));
    }

    public function test_review_transitions_to_uploading_or_rejected(): void
    {
        $this->assertTrue(ReleaseStatus::Review->canTransitionTo(ReleaseStatus::Uploading));
        $this->assertTrue(ReleaseStatus::Review->canTransitionTo(ReleaseStatus::Rejected));
        $this->assertFalse(ReleaseStatus::Review->canTransitionTo(ReleaseStatus::Released));
    }

    public function test_uploading_transitions_to_released_or_rejected(): void
    {
        $this->assertTrue(ReleaseStatus::Uploading->canTransitionTo(ReleaseStatus::Released));
        $this->assertTrue(ReleaseStatus::Uploading->canTransitionTo(ReleaseStatus::Rejected));
        $this->assertFalse(ReleaseStatus::Uploading->canTransitionTo(ReleaseStatus::Review));
    }

    public function test_released_is_terminal(): void
    {
        foreach (ReleaseStatus::cases() as $target) {
            $this->assertFalse(ReleaseStatus::Released->canTransitionTo($target));
        }
    }
}
