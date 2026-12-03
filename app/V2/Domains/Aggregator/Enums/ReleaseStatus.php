<?php

namespace App\V2\Domains\Aggregator\Enums;

enum ReleaseStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Review = 'review';
    case Uploading = 'uploading';
    case Released = 'released';
    case Rejected = 'rejected';
    case Revision = 'revision';

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * The release status state machine, ported from the legacy
     * App\Services\Releases\ReleaseService::validateStatusTransition().
     *
     * @return self[]
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Pending],
            self::Pending => [self::Review, self::Rejected],
            self::Review => [self::Uploading, self::Rejected],
            self::Uploading => [self::Released, self::Rejected],
            self::Rejected => [self::Revision],
            self::Revision => [self::Pending, self::Review, self::Uploading, self::Rejected],
            self::Released => [],
        };
    }
}
