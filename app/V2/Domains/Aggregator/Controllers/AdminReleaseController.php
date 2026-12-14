<?php

namespace App\V2\Domains\Aggregator\Controllers;

use App\Http\Controllers\Controller;
use App\V2\Domains\Common\Traits\HandlesJsonResponses;

use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Requests\ReviewReleaseRequest;
use App\V2\Domains\Aggregator\Requests\VerifyReleaseRequest;
use App\V2\Domains\Aggregator\Requests\RejectReleaseRequest;
use App\V2\Domains\Aggregator\Services\ReleaseService;
use App\V2\Domains\Aggregator\Exceptions\InvalidReleaseStatusTransitionException;

class AdminReleaseController extends Controller
{
    use HandlesJsonResponses;

    public function __construct(private readonly ReleaseService $service)
    {
    }

    /** PUT /v2/session/admin/releases/{id}/review — pending/revision → review. */
    public function review(ReviewReleaseRequest $request, string $id)
    {
        $release = Release::query()->findOrFail($id);
        $this->authorize('review', $release);

        try {
            $release = $this->service->adminReview($release, $request->validated('aggregator'));
            return $this->jsonSuccess(['status' => $release->status]);
        } catch (InvalidReleaseStatusTransitionException $e) {
            return $this->transitionError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to review release.');
        }
    }

    /** PUT /v2/session/admin/releases/{id}/uploading — review → uploading. */
    public function uploading(string $id)
    {
        $release = Release::query()->findOrFail($id);
        $this->authorize('upload', $release);

        try {
            $release = $this->service->adminUpload($release);
            return $this->jsonSuccess(['status' => $release->status]);
        } catch (InvalidReleaseStatusTransitionException $e) {
            return $this->transitionError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to move release to uploading.');
        }
    }

    /** PUT /v2/session/admin/releases/{id}/verify — uploading → released. */
    public function verify(VerifyReleaseRequest $request, string $id)
    {
        $release = Release::query()->findOrFail($id);
        $this->authorize('verify', $release);

        try {
            $release = $this->service->adminApprove($release, $request->validated());
            return $this->jsonSuccess(['status' => $release->status]);
        } catch (InvalidReleaseStatusTransitionException $e) {
            return $this->transitionError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to approve release.');
        }
    }

    /** PUT /v2/session/admin/releases/{id}/reject — pending/review/uploading → rejected. */
    public function reject(RejectReleaseRequest $request, string $id)
    {
        $release = Release::query()->findOrFail($id);
        $this->authorize('reject', $release);

        try {
            $release = $this->service->adminReject($release, $request->validated('reason'));
            return $this->jsonSuccess(['status' => $release->status]);
        } catch (InvalidReleaseStatusTransitionException $e) {
            return $this->transitionError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to reject release.');
        }
    }

    /** PUT /v2/session/admin/releases/{id}/accept — revision → previous status. */
    public function accept(string $id)
    {
        $release = Release::query()->findOrFail($id);
        $this->authorize('accept', $release);

        try {
            $release = $this->service->adminAcceptRevision($release);
            return $this->jsonSuccess(['status' => $release->status]);
        } catch (InvalidReleaseStatusTransitionException $e) {
            return $this->transitionError($e);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to accept release revision.');
        }
    }

    protected function transitionError(InvalidReleaseStatusTransitionException $e)
    {
        return response()->json([
            'success' => false,
            'message' => error_message($e),
            'part' => null,
            'position' => null,
            'errors' => [],
        ], 422);
    }
}
