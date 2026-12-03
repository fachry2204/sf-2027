<?php

namespace App\V2\Domains\Publishing\Controllers;

use App\Http\Controllers\Controller;
use App\V2\Domains\Common\Traits\HandlesJsonResponses;
use App\Exceptions\Publishing\InvalidRequestStatusException;
use App\V2\Domains\Publishing\Requests\PublishingRequest;
use App\V2\Domains\Publishing\Services\PublishingFormService;
use App\V2\Domains\Publishing\Services\PublishingService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class PublishingController extends Controller
{
    use HandlesJsonResponses;

    public function __construct(
        private readonly PublishingFormService $formService,
        private readonly PublishingService $service,
    ) {
    }

    public function get_form($id = null)
    {
        return response()->json($this->formService->getForm($id ? (int) $id : null));
    }

    public function store(PublishingRequest $request)
    {
        return $this->persist($request, null);
    }

    public function update(string $id, PublishingRequest $request)
    {
        return $this->persist($request, (int) $id);
    }

    protected function persist(PublishingRequest $request, ?int $id)
    {
        try {
            $publishing = $this->service->save($this->data($request), current_user(), $id);

            return $this->jsonSuccess([
                'id' => $publishing->id,
                'status' => $publishing->status,
                'redirect' => $publishing->status === 'draft'
                    ? route('v2.publishing.edit', $publishing->id)
                    : route('v2.publishing.show', $publishing->id),
            ]);
        } catch (InvalidRequestStatusException $e) {
            return $this->jsonDomainError($e, 'status', 'publishing');
        } catch (ValidationException $e) {
            return $this->jsonValidationError($e, 'publishing');
        } catch (ModelNotFoundException $e) {
            abort(404);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to save publishing request.');
        }
    }

    protected function data(PublishingRequest $request): array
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
            'status' => $request->input('status') === 'pending' ? 'pending' : 'draft',
            'source' => $request->input('source'),
            'songwriters' => $request->input('songwriters', []),
            'accept_terms' => $request->input('accept_terms') === 'on' ? 1 : 0,
        ];
    }
}
