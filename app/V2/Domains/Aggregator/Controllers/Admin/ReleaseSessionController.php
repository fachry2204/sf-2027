<?php

namespace App\V2\Domains\Aggregator\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Requests\AdminReleaseRequest;
use App\V2\Domains\Aggregator\Services\ReleaseDeletionService;
use App\V2\Domains\Aggregator\Services\ReleaseFormService;
use App\V2\Domains\Aggregator\Services\ReleaseService;
use App\V2\Domains\Common\Services\StatusOverrideService;
use App\V2\Domains\Common\Traits\HandlesJsonResponses;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Admin writes for v2 releases.
 *
 * Privilege lives on the route (can: middleware in routes/web/v2/web.php), not
 * in here — that is the whole point of giving admin its own route group rather
 * than branching inside the customer controller. These methods differ from the
 * customer ones only in resolving the owner from the request instead of the
 * caller, and in never applying ownedBy().
 */
class ReleaseSessionController extends Controller
{
    use HandlesJsonResponses;

    public function __construct(
        private readonly ReleaseService $service,
        private readonly ReleaseFormService $form,
        private readonly StatusOverrideService $status,
    ) {
    }

    /** GET /v2/session/admin/releases/form[/{id}] */
    public function get_form(?string $id = null)
    {
        return response()->json($this->form->getForm($id ? (int) $id : null));
    }

    /** POST /v2/session/admin/releases */
    public function store(AdminReleaseRequest $request)
    {
        try {
            $release = $this->service->store(
                new Release,
                (int) $request->validated('profileid'),
                'draft',
                $request->validated(),
            );

            return $this->jsonSuccess($this->savedPayload($release));
        } catch (ValidationException $e) {
            return $this->jsonValidationError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to create release.');
        }
    }

    /** PUT /v2/session/admin/releases/{id} — any status (brainstorm decision 3). */
    public function update(AdminReleaseRequest $request, string $id)
    {
        $release = Release::findOrFail($id);
        $previousOwner = (int) $release->profileid;
        $owner = (int) ($request->validated('profileid') ?: $previousOwner);

        try {
            $release = $this->service->store($release, $owner, $release->status, $request->validated());

            $this->logReassignment($release, $previousOwner, $owner);

            if ($request->filled('status')) {
                $this->status->apply(
                    $release,
                    $request->validated('status'),
                    StatusOverrideService::RELEASE,
                    current_user()->id,
                );
            }

            return $this->jsonSuccess($this->savedPayload($release));
        } catch (ValidationException $e) {
            return $this->jsonValidationError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to update release.');
        }
    }

    /** GET /v2/session/admin/releases/{id}/delete-preview */
    public function deletePreview(string $id, ReleaseDeletionService $deletion)
    {
        return $this->jsonSuccess($deletion->preview(Release::findOrFail($id)));
    }

    /** DELETE /v2/session/admin/releases/{id} — hard delete, any status. */
    public function destroy(string $id, ReleaseDeletionService $deletion)
    {
        try {
            $deletion->delete(Release::findOrFail($id), current_user()->id);

            return $this->jsonSuccess();
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to delete release.');
        }
    }

    /**
     * Moving a record between customers is the most consequential thing this
     * surface can do, and nothing else records it.
     */
    protected function logReassignment(Release $release, int $from, int $to): void
    {
        if ($from === $to) {
            return;
        }

        Log::info('Admin reassigned record owner.', [
            'admin_id' => current_user()->id,
            'model_type' => Release::class,
            'model_id' => $release->id,
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * The store/update handshake payload (id + tracks + file refs). Mirrors
     * ReleaseController::savedPayload() so the admin form adopts persisted track
     * ids and file urls exactly like the customer wizard does.
     */
    protected function savedPayload(Release $release): array
    {
        $release->load('tracks.splitSheet.members');

        return [
            'id' => $release->id,
            'tracks' => $release->tracks->map(function ($track) {
                $full = $track->fullFile();
                $trimmed = $track->trimmedFile();

                return [
                    'id' => (int) $track->id,
                    'split_sheet_id' => $track->split_sheet_id ?? null,
                    'fullAudio' => [
                        'name' => $full?->original_name ?? '',
                        'size' => (int) ($full?->size ?? 0),
                        'url' => $full?->url ?? '',
                    ],
                    'trimmedAudio' => [
                        'name' => $trimmed?->original_name ?? '',
                        'size' => (int) ($trimmed?->size ?? 0),
                        'url' => $trimmed?->url ?? '',
                    ],
                ];
            })->all(),
            'cover' => [
                'name' => $release->cover?->original_name ?? '',
                'size' => (int) ($release->cover?->size ?? 0),
                'url' => $release->cover?->url ?? '',
            ],
            'ipl' => [
                'name' => $release->ipl?->original_name ?? '',
                'size' => (int) ($release->ipl?->size ?? 0),
                'url' => $release->ipl?->url ?? '',
            ],
        ];
    }
}
