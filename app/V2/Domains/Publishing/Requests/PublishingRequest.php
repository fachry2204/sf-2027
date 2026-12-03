<?php

namespace App\V2\Domains\Publishing\Requests;

use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\PublishingTrack;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\Models\User\User;
use App\V2\Domains\Publishing\Services\SplitSheetPresenter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PublishingRequest extends FormRequest
{
    /** The request owner always publishes through Soundfresh; the wizard locks the field too. */
    public const OWNER_PUBLISHER = 'Soundfresh';

    /**
     * The user this request is judged as.
     *
     * The caller, for a customer. AdminPublishingRequest overrides it with the
     * record's owner: staff are not songwriters and would fail every
     * owner-relative check below if judged as themselves — the owner-first rule
     * in after() would reject every staff save above draft.
     *
     * authorize() deliberately keeps reading current_user(): it asks whether the
     * CALLER may use this route, which is a different question.
     */
    protected function subject(): User
    {
        return current_user();
    }

    /**
     * The subject, or null when it cannot be resolved.
     *
     * Laravel runs after() callbacks even when earlier rules failed, so on a
     * create with a missing or unknown profileid the owner-first check below
     * would otherwise try to resolve a non-existent profile and turn a 422 into
     * a 404. There is nothing to check without an owner, and the profileid rule
     * is already reporting the real problem.
     */
    protected function subjectOrNull(): ?User
    {
        return $this->subject();
    }

    /** The subject's normalized email, used to exempt their own row from contact rules. */
    protected function ownerEmail(): ?string
    {
        $subject = $this->subjectOrNull();

        return $subject ? strtolower((string) $subject->email) : null;
    }

    /**
     * Overwrite the owner's contact fields with profile data, whatever was sent.
     *
     * The owner is found by email, as in after(): staff may place them on any row.
     * Name, email and phone come from the account, and the publisher is always
     * Soundfresh. The rules below then skip requiring these fields for this row.
     */
    protected function prepareForValidation(): void
    {
        $songwriters = $this->input('songwriters');
        if (! is_array($songwriters) || $songwriters === []) {
            return;
        }

        $subject = $this->subjectOrNull();
        if (! $subject) {
            return;
        }

        $email = strtolower((string) $subject->email);
        $fullName = (string) $subject->full_name;
        $phone = (string) ($subject->profile?->phone ?? '');

        foreach ($songwriters as $i => $s) {
            if (! is_array($s) || strtolower(trim((string) ($s['email'] ?? ''))) !== $email) {
                continue;
            }

            $songwriters[$i]['publisher'] = self::OWNER_PUBLISHER;
            $songwriters[$i]['name'] = $fullName;
            $songwriters[$i]['email'] = $email;
            $songwriters[$i]['phone'] = $phone;
        }

        $this->merge(['songwriters' => $songwriters]);
    }

    public function authorize(): bool
    {
        $profile = current_user()->profile;

        if (! $profile?->feature_publishing) {
            return false;
        }

        // Existing requests (update route has {id}) stay editable for company
        // profiles; only new requests need a personal profile.
        return $this->route('id') !== null || $profile->canRequestPublishing();
    }

    /**
     * A stored recording — a catalogue track or one described in an earlier
     * publishing request. Either way its data is copied by the service, so
     * nothing about it is validated here.
     */
    public function usesExistingTrack(): bool
    {
        return ($this->filled('track_id') || $this->filled('publishing_track_id'))
            && in_array($this->input('source'), ['existing_release', 'established_split'], true);
    }

    public function isInstrumental(): bool
    {
        if ($this->usesExistingTrack()) {
            return $this->filled('publishing_track_id')
                ? (bool) PublishingTrack::whereKey((int) $this->input('publishing_track_id'))->value('instrumental')
                : (bool) Track::whereKey((int) $this->input('track_id'))->value('instrumental');
        }

        return $this->boolean('instrumental');
    }

    /**
     * Composer-only applies to a list the user writes: a new one, or a sheet they
     * may edit. A sheet used as-is (established, or a ready sheet they don't own)
     * is allowed even with authors on an instrumental track — decision "allow for now".
     */
    protected function restrictsToComposers(): bool
    {
        if (! $this->isInstrumental()) {
            return false;
        }

        if (! $this->filled('split_sheet_id')) {
            return true;
        }

        $sheet = SplitSheet::with('members')->find((int) $this->input('split_sheet_id'));

        return $sheet && app(SplitSheetPresenter::class)->isEditable($sheet, $this->subject());
    }

    public function rules(): array
    {
        $base = [
            'release_id' => 'nullable|integer|exists:releases,id',
            'track_id' => 'nullable|integer|exists:tracks,id',
            'publishing_track_id' => 'nullable|integer|exists:publishing_tracks,id',
            'source' => 'required|in:established_split,existing_release,manual_entry',
            'split_sheet_id' => 'nullable|integer|exists:split_sheets,id',
            'note' => 'nullable|string|max:2000',
        ];

        if ($this->input('status') === 'draft') {
            return $base + [
                // publishings.title is NOT NULL; a catalog track supplies it in the service (#G2).
                'title' => $this->usesExistingTrack() ? 'nullable|string|max:255' : 'required|string|max:255',
                'other_title' => 'nullable|string|max:255',
                'sample' => 'nullable|url|max:255',
                'primaryartists' => 'nullable|array',
                'primaryartists.*.name' => 'nullable|string|max:100',
                'primaryartists.*.social' => 'nullable|url|starts_with:https://instagram.com,https://www.instagram.com',
                'primaryartists.*.spotify' => 'nullable|url|starts_with:https://open.spotify.com/',
                'instrumental' => 'nullable|boolean',
                'performer' => 'nullable|string|max:100',
                'duration_minute' => 'nullable|integer|max:99',
                'duration_second' => 'nullable|integer|max:59',
                'genre' => 'nullable|integer',
                'language' => 'nullable|string|max:3',
                'iswc' => 'nullable|string|max:100',
                'isrc' => 'nullable|string|max:100',
                'accept_terms' => 'nullable|string|in:on',
                'songwriters' => 'nullable|array',
                'songwriters.*.name' => 'nullable|string|max:255',
                'songwriters.*.email' => 'nullable|email|max:255',
                'songwriters.*.phone' => 'nullable|string|max:255',
                'songwriters.*.role' => 'nullable|in:author,composer,author_composer',
                'songwriters.*.publisher' => 'nullable|string|max:255',
                'songwriters.*.lmk' => 'nullable|string|max:255',
                'songwriters.*.share' => 'nullable|numeric|min:0|max:100',
            ];
        }

        $track = $this->usesExistingTrack() ? [] : [
            'title' => 'required|string|max:255',
            'other_title' => 'nullable|string|max:255',
            'sample' => 'required|url|max:255',
            'primaryartists' => 'required|array|min:1',
            'primaryartists.*.name' => 'required|string|max:100',
            'primaryartists.*.social' => 'required|url|starts_with:https://instagram.com,https://www.instagram.com',
            'primaryartists.*.spotify' => 'nullable|url|starts_with:https://open.spotify.com/',
            'instrumental' => 'nullable|boolean',
            'performer' => 'nullable|string|max:100',
            'duration_minute' => 'required|integer|max:99',
            'duration_second' => 'required|integer|max:59',
            'genre' => 'required|integer',
            'language' => 'required|string|max:3',
            'iswc' => 'nullable|string|max:100',
            'isrc' => 'required|string|max:100',
        ];

        $ownerEmail = $this->ownerEmail();

        $songwriterRules = [
            'songwriters' => 'required|array|min:1',
            'songwriters.*.name' => $ownerEmail !== null
                ? "required_unless:songwriters.*.email,{$ownerEmail}|string|max:255|distinct:ignore_case"
                : 'required|string|max:255|distinct:ignore_case',
            'songwriters.*.email' => $ownerEmail !== null
                ? "required_unless:songwriters.*.email,{$ownerEmail}|email|max:255|distinct:ignore_case"
                : 'required|email|max:255|distinct:ignore_case',
            'songwriters.*.phone' => $ownerEmail !== null
                ? "required_unless:songwriters.*.email,{$ownerEmail}|string|max:255"
                : 'required|string|max:255',
            'songwriters.*.role' => ['required', $this->restrictsToComposers()
                ? Rule::in(['composer'])
                : Rule::in(['author', 'composer', 'author_composer'])],
            'songwriters.*.publisher' => 'nullable|string|max:255',
            'songwriters.*.lmk' => 'nullable|string|max:255',
            'songwriters.*.share' => 'required|numeric|min:0.01|max:100',
        ];

        return $base + $track + [
            'accept_terms' => 'required|string|in:on',
        ] + $songwriterRules;
    }

    public function messages(): array
    {
        return [
            'songwriters.*.name.distinct' => __('Each songwriter can be listed only once.'),
            'songwriters.*.email.distinct' => __('Each songwriter email can be listed only once.'),
            'songwriters.*.role.in' => __('An instrumental track can only have composers.'),
            'songwriters.*.share.min' => __('Every songwriter needs a share above 0%.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'songwriters.*.name' => __('Songwriter #:position Name'),
            'songwriters.*.email' => __('Songwriter #:position Email'),
            'songwriters.*.phone' => __('Songwriter #:position Phone Number'),
            'songwriters.*.publisher' => __('Songwriter #:position Publisher'),
            'songwriters.*.lmk' => __('Songwriter #:position PRO / Society (LMK)'),
            'songwriters.*.share' => __('Songwriter #:position Share'),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->input('status') === 'draft') {
                    return;
                }

                $songwriters = (array) $this->input('songwriters', []);
                if ($songwriters === []) {
                    return;
                }

                if (! \App\V2\Domains\Common\Helpers\ShareHelper::totalEqualsHundred($songwriters)) {
                    $validator->errors()->add('songwriters', __('Total songwriter share must be 100%.'));
                }

                // A non-instrumental work needs both a lyricist and a composer —
                // or one writer covering both roles. Instrumental composers are
                // already guaranteed by the composer-only role rule above (or
                // exempted when a sheet is used as-is).
                if (! $this->isInstrumental()) {
                    $roles = collect($songwriters)->pluck('role')->all();
                    $hasAuthor = in_array('author', $roles, true);
                    $hasComposer = in_array('composer', $roles, true);
                    $hasBoth = in_array('author_composer', $roles, true);
                    if (! $hasBoth && ! ($hasAuthor && $hasComposer)) {
                        $validator->errors()->add('songwriters', __('A non-instrumental track needs both a lyricist and a composer, or one songwriter with both roles.'));
                    }
                }

                // The OWNER, not the actor. Staff submitting on a customer's
                // behalf are never songwriters; judged as themselves this would
                // reject every staff save above draft.
                $subject = $this->subjectOrNull();
                if (! $subject) {
                    return;
                }

                $email = strtolower((string) $subject->email);
                $listed = collect($songwriters)->contains(
                    fn ($s) => strtolower(trim((string) ($s['email'] ?? ''))) === $email
                );
                if (! $listed) {
                    $validator->errors()->add('songwriters', __('The account holder must be one of the songwriters.'));
                }
            },
        ];
    }
}
