<?php

namespace App\V2\Domains\Aggregator\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\V2\Domains\Common\Traits\HandlesJsonResponses;

use App\V2\Domains\Aggregator\Services\TrackService;
use App\V2\Domains\Publishing\Services\SubjectResolver;
use App\V2\Domains\Aggregator\Requests\TrackChunkRequest;
use App\V2\Domains\Aggregator\Requests\TrackChunkMergeRequest;
use App\V2\Domains\Common\Services\AdminScope;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Exceptions\ErrorCheckingMediaDurationException;
use App\V2\Domains\Aggregator\Exceptions\InvalidAudioBitDepthException;
use App\V2\Domains\Aggregator\Exceptions\InvalidMediaDurationException;
use App\V2\Domains\Common\Exceptions\InvalidFileFormatException;
use Illuminate\Validation\ValidationException;

class TrackController extends Controller
{
    use HandlesJsonResponses;

    public function __construct(
        private readonly TrackService $service,
        private readonly AdminScope $scope,
    ) {
    }

    public function available(Request $request, SubjectResolver $subjects)
    {
        $user = current_user();

        $this->authorize('access', Release::class);

        // G4: cap q at 100 chars so `%`/`_` cannot force unbounded LIKE matches.
        // R2: profileid must be an integer — garbage is rejected, not cast to 0.
        $validated = $request->validate([
            'q' => 'nullable|string|max:100',
            'profileid' => 'nullable|integer',
        ]);

        // G5: admin-only profile scope — a customer's profileid param is ignored.
        // Both halves matter: the ADMIN SURFACE must be the one serving this
        // request (a staff member on their own customer pages is a customer),
        // and view-releases-all is the permission governing cross-customer reads.
        $isAdmin = $this->scope->allows('view-releases-all');
        $profileId = $isAdmin && isset($validated['profileid'])
            ? (int) $validated['profileid']
            : $user->profile?->id;

        // Staff on the admin surface may have no profile of their own, and the
        // publishing form asks before an owner is picked: nothing to list yet.
        if ($profileId === null) {
            return response()->json(['success' => true, 'data' => []]);
        }

        return response()->json([
            'success' => true,
            // The SUBJECT, not the caller. The query is scoped by profileId
            // already; this argument only decides who the embedded split sheet is
            // judged for, and the admin is neither owner nor member of any
            // customer's sheet — every track would report itself unusable.
            'data' => $this->service->getAvailableTracks(
                $subjects->forProfile($profileId),
                $validated['q'] ?? null,
                profileId: $profileId,
            ),
        ]);
    }

    public function track_chunk_store(TrackChunkRequest $request)
    {
        try {
            $this->service->trackChunkStore($request->validated());

            return $this->jsonSuccess();
        } catch (ValidationException $e) {
            return $this->jsonValidationError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to store track chunk.');
        }
    }

    public function track_chunk_merge(TrackChunkMergeRequest $request)
    {
        try {
            $this->service->trackChunkMerge($request->validated());

            return $this->jsonSuccess();
        } catch (InvalidFileFormatException|InvalidAudioBitDepthException|ErrorCheckingMediaDurationException|InvalidMediaDurationException $e) {
            return $this->jsonDomainError($e, 'file', 'release');
        } catch (ValidationException $e) {
            return $this->jsonValidationError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to merge track chunk.');
        }
    }
}
