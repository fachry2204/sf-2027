<?php

namespace App\V2\Domains\Aggregator\Controllers;

use App\Http\Controllers\Controller;
use App\V2\Domains\Common\Traits\HandlesJsonResponses;
use Illuminate\Validation\ValidationException;

use App\V2\Domains\Aggregator\Exceptions\InvalidReleaseStatusTransitionException;
use App\V2\Domains\Aggregator\Requests\ReleaseRequest;
use App\V2\Domains\Aggregator\Services\ReleaseFormService;
use App\V2\Domains\Aggregator\Services\ReleaseService;
use App\V2\Domains\Aggregator\Models\Release;

class ReleaseController extends Controller
{
    use HandlesJsonResponses;

    public function __construct(
        private readonly ReleaseService $service,
        private readonly ReleaseFormService $form,
    ) {
    }

    /** GET /v2/session/releases/form[/{id}] — create/edit bootstrap. */
    public function get_form($id = null)
    {
        $this->authorize('access', Release::class);
        return response()->json($this->form->getForm($id));
    }

    /** GET /v2/session/releases/{id} — read-only release detail. */
    public function show(string $id)
    {
        $query = Release::query()->with(['tracks.splitSheet.members', 'histories.user']);

        if (! current_user()->hasPermission('view-releases-all')) {
            $query->where('profileid', current_user()->profile?->id)
                  ->whereNotIn('status', ['draft']);
        }

        $release = $query->findOrFail($id);
        $this->authorize('view', $release);

        return response()->json($this->service->show($release));
    }

    /** POST /v2/session/releases — create a draft. */
    public function store(ReleaseRequest $request)
    {
        $this->authorize('access', Release::class);
        $request->merge(['status' => 'draft']);
        try {
            $release = $this->service->store(new Release, current_user()->profile->id, 'draft', $request->validated());
            return $this->jsonSuccess($this->savedPayload($release));

        } catch (ValidationException $e) {
            return $this->jsonValidationError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to save release.');
        }
    }

    /** PUT /v2/session/releases/{id} — update a draft/rejected release. */
    public function update(ReleaseRequest $request, string $id)
    {
        $release = Release::query()->ownedBy(current_user()->profile->id)->findOrFail($id);
        $this->authorize('update', $release);

        // The effective status decides the tier — draft stays permissive; an
        // admin can move it straight to review/pending (strict).
        $request->merge(['status' => $request->input('status', $release->status)]);

        // This customer route always writes to the caller's own profile; the
        // aggregator is an admin field and is never accepted here. Staff use
        // the admin routes, which resolve the owner from the request.
        $request->merge(['aggregator' => null]);

        try {
            $release = $this->service->store(
                $release,
                current_user()->profile->id,
                $request->input('status'),
                $request->validated()
            );

            return $this->jsonSuccess($this->savedPayload($release));
        } catch (ValidationException $e) {
            return $this->jsonValidationError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to update release.');
        }
    }

    /** POST /v2/session/releases/{id}/submit — validate and submit for review. */
    public function submit(string $id)
    {
        $release = Release::query()->ownedBy(current_user()->profile->id)->findOrFail($id);
        $this->authorize('submit', $release);

        try {
            $this->service->submit($release);

            return $this->jsonSuccess();
        } catch (InvalidReleaseStatusTransitionException $e) {
            return $this->jsonDomainError($e, 'status', 'release');
        } catch (ValidationException $e) {
            return $this->jsonValidationError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to submit release.');
        }
    }

    /** DELETE /v2/session/releases/{id} — destroy a draft/rejected release. */
    public function destroy(string $id)
    {
        $release = Release::query()->ownedBy(current_user()->profile->id)->findOrFail($id);
        $this->authorize('delete', $release);

        try {
            $this->service->destroy($release);

            return $this->jsonSuccess();
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to delete release.');
        }
    }

    /** The store/update handshake payload (id + tracks + file refs). */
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
