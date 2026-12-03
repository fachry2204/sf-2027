<?php

namespace App\V2\Domains\Publishing\Requests;

use App\Models\User\User;
use App\V2\Domains\Common\Services\StatusOverrideService;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingTrack;
use App\V2\Domains\Publishing\Services\PublishingTrackService;
use App\V2\Domains\Publishing\Services\SubjectResolver;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * The customer's rules, judged against the record's OWNER, plus the two fields
 * only staff may send.
 *
 * This class used to replace the parent's rules wholesale with an all-nullable
 * set and an empty after(), on the stated position that admin edits were
 * deliberately unrestricted and the audit trail was the control. That is
 * reversed: staff are now held to the same bar as the customer, judged through
 * the owner. Draft stays permissive either way, so a partial correction can
 * still be parked.
 */
class AdminPublishingRequest extends PublishingRequest
{
    /** Resolved once: rules(), subject() and the isrc closure all ask for it. */
    private ?int $ownerProfileId = null;

    /** The record being edited, resolved once and shared with the controller. */
    private ?Publishing $record = null;

    /**
     * The customer request checks the CALLER's own feature_publishing and
     * canRequestPublishing(). Both are customer entitlements about the account
     * the record belongs to — staff have neither, and gating them on it would
     * deny every admin.
     *
     * Privilege for this route is the can: middleware on the route group; the
     * record's owner is validated by the profileid rule below.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Staff act through the record's owner, so every owner-relative rule in the
     * parent points at them rather than at the staff member. Without this the
     * parent's owner-first check would require the ADMIN to be a songwriter and
     * reject every staff save above draft.
     */
    protected function subject(): User
    {
        return app(SubjectResolver::class)->forProfile($this->ownerProfileId());
    }

    /** Null when profileid is missing or unknown — the rule for it reports that. */
    protected function subjectOrNull(): ?User
    {
        try {
            return $this->subject();
        } catch (ModelNotFoundException|RuntimeException $e) {
            return null;
        }
    }

    /**
     * Resolve the record before any rule runs, so editing a deleted request is a
     * plain 404 rather than a 422 listing fields that were never the problem.
     *
     * ownerProfileId() would otherwise first be reached from subject(), which
     * only runs once the field rules have passed.
     */
    protected function prepareForValidation(): void
    {
        if ($this->route('id')) {
            $this->ownerProfileId();
        }

        parent::prepareForValidation();
    }

    /**
     * On create the owner comes from the payload; on update it comes from the
     * record, because profileid is ignored there — a request cannot be
     * reassigned.
     */
    protected function ownerProfileId(): int
    {
        if ($this->ownerProfileId !== null) {
            return $this->ownerProfileId;
        }

        if ($this->route('id')) {
            // findOrFail, not value(): a deleted id would otherwise yield null,
            // cast to profile 0, and surface as a confusing not-found thrown from
            // inside validation rather than from the record lookup.
            return $this->ownerProfileId = (int) $this->record()->profileid;
        }

        return $this->ownerProfileId = (int) $this->input('profileid');
    }

    /**
     * The record this request edits, or null on create.
     *
     * Shared with the controller so the row is fetched once per save:
     * prepareForValidation() already resolves it to produce an early 404, and
     * persist() needs the same row to read the owner from.
     */
    public function record(): ?Publishing
    {
        if ($this->record !== null) {
            return $this->record;
        }

        return $this->record = ($id = $this->route('id'))
            ? Publishing::findOrFail($id)
            : null;
    }

    /**
     * NOTE the array order: the admin keys are on the LEFT of `+`, because `+`
     * keeps the left operand's keys on collision. `status` and `isrc` both exist
     * in the parent, so putting them on the right would silently discard them.
     */
    public function rules(): array
    {
        $admin = [
            // Required on create; ignored on update, where the owner is read from
            // the record. Validated here only so a create cannot omit it.
            'profileid' => [
                $this->isMethod('POST') ? 'required' : 'nullable',
                'integer',
                Rule::exists('user_profiles', 'id'),
            ],

            // Settable statuses, OR the one the record already has. Staff must be
            // able to edit a request in any state, and the edit form always sends
            // a status — without this, a completed request could never be
            // corrected. Re-sending the current value is a no-op.
            'status' => ['required', function ($attribute, $value, $fail) {
                if (in_array($value, StatusOverrideService::PUBLISHING, true)) {
                    return;
                }

                $current = ($id = $this->route('id'))
                    ? Publishing::whereKey($id)->value('status')
                    : null;

                if ($current === null || $value !== $current) {
                    $fail(__('That status cannot be set here.'));
                }
            }],

            // ISRC decides recording identity, so a duplicate must be caught
            // before it reaches the unique index. Compared on the NORMALISED
            // value, because that is what publishing_tracks stores and indexes —
            // a raw comparison would let "ID-A25-00001" past a row holding
            // "IDA2500001".
            'isrc' => ['nullable', 'string', 'max:100', function ($attribute, $value, $fail) {
                $normalised = PublishingTrack::normalizeIsrc($value);

                if ($normalised === '') {
                    return;
                }

                // Resolved from the route, not the payload: the server knows what
                // the request points at, and trusting the client here would let a
                // request report a clash against its own record.
                $own = ($id = $this->route('id'))
                    ? Publishing::whereKey($id)->value('publishing_track_id')
                    : null;

                // A pre-existing recording is fine when this owner may reuse it —
                // the same rule the completion-time link applies. Only a genuine
                // cross-profile claim of one ISRC is refused here.
                $existing = PublishingTrack::where('isrc', $normalised)
                    ->when($own, fn ($q, $recordId) => $q->whereKeyNot($recordId))
                    ->first();

                if ($existing && ! app(PublishingTrackService::class)->isLinkable(
                    $existing,
                    $this->ownerProfileId(),
                    $this->subjectOrNull(),
                )) {
                    $fail(__('This recording identifier is not available. Contact support.'));
                }
            }],
        ];

        return $admin + parent::rules();
    }

    public function messages(): array
    {
        return [
            'profileid.required' => __('Select the user this request belongs to.'),
            'profileid.exists' => __('That user no longer exists.'),
            'status.required' => __('Choose a status.'),
        ] + parent::messages();
    }

    /** The whitelisted status this request wants written, raw. */
    public function overrideStatus(): string
    {
        return (string) $this->validated('status');
    }
}
