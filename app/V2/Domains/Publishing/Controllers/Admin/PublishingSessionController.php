<?php

namespace App\V2\Domains\Publishing\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\V2\Domains\Common\Services\StatusOverrideService;
use App\V2\Domains\Common\Traits\HandlesJsonResponses;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Requests\AdminPublishingRequest;
use App\V2\Domains\Publishing\Services\PublishingDeletionService;
use App\V2\Domains\Publishing\Services\PublishingFormService;
use App\V2\Domains\Publishing\Services\PublishingService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Admin writes for v2 publishing requests.
 *
 * Privilege lives on the route (can: middleware), not in here. These methods
 * differ from the customer ones only in resolving the owner from the request
 * instead of the caller, and in allowing any status to be edited.
 */
class PublishingSessionController extends Controller
{
    use HandlesJsonResponses;

    public function __construct(
        private readonly PublishingService $service,
        private readonly PublishingFormService $form,
        private readonly StatusOverrideService $status,
    ) {
    }

    /** GET /v2/session/admin/publishing/form[/{id}] */
    public function get_form(Request $request, ?string $id = null)
    {
        $profileId = $request->integer('profileid') ?: null;

        return response()->json($this->form->getForm($id ? (int) $id : null, $profileId));
    }

    /** POST /v2/session/admin/publishing */
    public function store(AdminPublishingRequest $request)
    {
        return $this->persist($request, null);
    }

    /** PUT /v2/session/admin/publishing/{id} — any status (brainstorm decision 3). */
    public function update(AdminPublishingRequest $request, string $id)
    {
        return $this->persist($request, (int) $id);
    }

    /** GET /v2/session/admin/publishing/{id}/delete-preview */
    public function deletePreview(string $id, PublishingDeletionService $deletion)
    {
        return $this->jsonSuccess($deletion->preview(Publishing::findOrFail($id)));
    }

    /** DELETE /v2/session/admin/publishing/{id} — hard delete, any status. */
    public function destroy(string $id, PublishingDeletionService $deletion)
    {
        try {
            $deletion->delete(Publishing::findOrFail($id), current_user()->id);

            return $this->jsonSuccess();
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to delete publishing request.');
        }
    }

    protected function persist(AdminPublishingRequest $request, ?int $id)
    {
        // From the request, which already resolved it to produce the early 404 —
        // one lookup per save rather than two.
        $existing = $id ? $request->record() : null;

        // A request cannot be reassigned. Ownership decides which split sheets,
        // tracks and releases are reachable and which roster is valid; moving it
        // would invalidate all of them at once with no path back. The owner comes
        // from the record, never from the payload.
        $owner = $existing
            ? (int) $existing->profileid
            : (int) $request->validated('profileid');

        try {
            // The status field here is the admin override, not a submit signal:
            // pass 'draft' to save() so it never triggers the signing round, then
            // apply the chosen status as a raw write afterwards.
            $data = $this->data($request) + [];
            $data['status'] = 'draft';

            $publishing = $this->service->save($data, current_user(), $id, $owner, editableOnly: false);

            $this->status->apply(
                $publishing,
                $request->overrideStatus(),
                StatusOverrideService::PUBLISHING,
                current_user()->id,
            );

            // A request created straight into a non-draft status has no signing
            // round to stamp these, so fill them here (mirroring submit()). A
            // draft stays empty; the round will stamp them once signing starts.
            if ($id === null && $publishing->status !== 'draft') {
                $pending = $publishing->status === 'pending';

                $publishing->forceFill([
                    'published_at' => now(),
                    'due_date' => $pending ? now()->addDays(5)->toDateString() : null,
                    'finished_at' => $pending ? null : now(),
                    'contract_expired_at' => now()->addYears(5),
                    'contract_auto_renew' => false,
                ])->save();
            }

            return $this->jsonSuccess([
                'id' => $publishing->id,
                'status' => $publishing->status,
            ]);
        } catch (ValidationException $e) {
            return $this->jsonValidationError($e, 'publishing');
        } catch (ModelNotFoundException $e) {
            abort(404);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to save publishing request.');
        }
    }

    protected function data(AdminPublishingRequest $request): array
    {
        return [
            'release_id' => $request->input('release_id'),
            'track_id' => $request->input('track_id'),
            'publishing_track_id' => $request->input('publishing_track_id'),
            'split_sheet_id' => $request->input('split_sheet_id'),
            'title' => $request->input('title'),
            'other_title' => $request->input('other_title'),
            'primaryartists' => $request->input('primaryartists', []),
            'instrumental' => $request->boolean('instrumental'),
            'sample' => $request->input('sample'),
            'performer' => $request->input('performer'),
            'duration_minute' => $request->input('duration_minute'),
            'duration_second' => $request->input('duration_second'),
            'genre' => $request->input('genre'),
            'language' => $request->input('language'),
            'iswc' => $request->input('iswc'),
            'isrc' => $request->input('isrc'),
            'source' => $request->input('source'),
            'songwriters' => $request->input('songwriters', []),
            'accept_terms' => $request->input('accept_terms') === 'on' ? 1 : 0,
        ];
    }
}
