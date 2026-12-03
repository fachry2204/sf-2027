<?php

namespace App\Jobs\Publishing;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Services\SigningService;

class InvalidateExpiredRequest implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job. Closes the request's signing round (if any) and unlocks
     * its split sheet, so an ignored request does not lock a shared sheet forever.
     */
    public function handle(SigningService $signing): void
    {
        $publishings = Publishing::where('status', 'pending')
            ->where('due_date', '<', now()->startOfDay())
            ->get();

        foreach ($publishings as $publishing) {
            DB::transaction(fn () => $signing->close($publishing, 'expired'));

            Log::info('Publishing request ID ' . $publishing->id . ' has been invalidated by System');
        }
    }
}
