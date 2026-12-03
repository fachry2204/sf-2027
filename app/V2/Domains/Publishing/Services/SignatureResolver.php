<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\File;
use App\V2\Domains\Publishing\Models\SigningRound;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use Illuminate\Support\Collection;

/**
 * Where a signee's signature actually is.
 *
 * Before approval the file hangs off the signee. ReviewService::recordEstablishment()
 * then re-owns it to the establishment record so it survives a later delete of the
 * request — which leaves `signee->signature` null on every signee of every approved
 * round. Anything reading signatures straight off the signee therefore reports
 * "none" for exactly the requests that hold the most evidence.
 *
 * One implementation, three callers: the admin detail page, the customer detail
 * page and the guest signature route.
 */
class SignatureResolver
{
    /**
     * round id => (signee id => File), for a whole request in one pass.
     *
     * @param  Collection<int, SigningRound>  $rounds
     * @return array<int, array<int, File>>
     */
    public function forRounds(Collection $rounds): array
    {
        $map = [];

        foreach ($rounds as $round) {
            $map[(int) $round->id] = $this->forRound($round);
        }

        return $map;
    }

    /**
     * signee id => signature file, for one round.
     *
     * Keyed on `signing_round_id` and filtered to `kind: established` — NOT "latest
     * establishment for this sheet". An amendment row has no signing round and owns
     * no files; taking the latest row would shadow the real evidence with one that
     * has none.
     *
     * Requires `signees.signature` to be loaded; both detail controllers already
     * eager-load it.
     *
     * @return array<int, File>
     */
    public function forRound(SigningRound $round): array
    {
        $map = [];

        foreach ($round->signees as $signee) {
            if ($signee->signature) {
                $map[(int) $signee->id] = $signee->signature;
            }
        }

        $establishment = SplitSheetEstablishment::query()
            ->original()
            ->where('signing_round_id', $round->id)
            ->latest('id')
            ->first();

        if (! $establishment) {
            return $map;
        }

        // signee_id -> signature_file_id, for the ones not already resolved live.
        $wanted = collect($establishment->roster)
            ->filter(fn ($row) => ! empty($row['signature_file_id'])
                && ! isset($map[(int) ($row['signee_id'] ?? 0)]))
            ->pluck('signature_file_id', 'signee_id');

        if ($wanted->isEmpty()) {
            return $map;
        }

        $files = File::whereIn('id', $wanted->values())
            ->where('owner_type', SplitSheetEstablishment::class)
            ->where('owner_id', $establishment->id)
            ->where('type', 'signature')
            ->get()
            ->keyBy('id');

        foreach ($wanted as $signeeId => $fileId) {
            if ($file = $files->get($fileId)) {
                $map[(int) $signeeId] = $file;
            }
        }

        return $map;
    }
}
