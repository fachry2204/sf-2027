<?php

namespace App\V2\Domains\Aggregator\Requests;

use App\V2\Domains\Common\Services\AdminScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

use App\V2\Domains\Common\Models\ContributorRole;
use App\V2\Domains\Common\Models\Genre;
use App\V2\Domains\Common\Models\ProductionRole;
use App\V2\Domains\Common\Models\Subgenre;
use App\V2\Domains\Common\Models\Version;
use App\V2\Domains\Common\Helpers\ShareHelper;
use App\V2\Domains\Aggregator\Services\ReleaseService;
use App\V2\Domains\Aggregator\Rules\PreReleaseWindow;

class ReleaseRequest extends FormRequest
{
    /** @var bool True once the strict (submit) tier is active. */
    protected bool $strict = false;
    protected bool $single = false;

    /**
     * Set the mode switches for this validation run.
     *
     * - $status: 'draft' = loose tier (save half-filled), anything else = strict
     *   (submit requires everything complete).
     * - $single: true means release metadata comes from track 0, so the
     *   release-level version/genre rules are relaxed for singles.
     *
     * Used by the HTTP path (prepareForValidation) and the submit path, which
     * validates a persisted model instead of an HTTP request.
     */
    public function configure(string $status, bool $single): void
    {
        $this->merge(['status' => $status]);
        $this->strict = $status !== 'draft';
        $this->single = $single;
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * The v2 endpoints are JSON APIs consumed by React. A FormRequest failure is
     * thrown before the controller body runs, so the controller's try/catch
     * cannot see it — emit the shared JSON envelope here instead of Laravel's
     * default web redirect / {message, errors} shape.
     */
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new \Illuminate\Http\Exceptions\HttpResponseException(
            \App\V2\Domains\Common\Helpers\ResponseBuilder::validationError(
                new \Illuminate\Validation\ValidationException($validator)
            )
        );
    }

    protected function prepareForValidation(): void
    {
        // Decide the mode switches: draft = loose, anything else = strict;
        // type=single relaxes the release-level metadata rules.
        $this->configure(
            $this->input('status') ?? 'draft',
            $this->input('type') === 'single'
        );

        // Convert from JSON string to PHP array for release primary artists and tracks
        foreach (['primaryartists', 'tracks'] as $key) {
            $value = [];
            $raw = $this->input($key);
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $value = $decoded;
                }
            } elseif (is_array($this->input($key))) {
                $value = $this->input($key);
            }
            $this->merge([$key => $value]);
        }

        // Convert integer to boolean for released
        $this->merge([
            'released' => in_array($this->input('released'), ['1', 1, 'true', true], true) ? '1' : '0',
        ]);

        // If release is single, use 1st track metadata as release metadata
        if ($this->single && $this->input('tracks')) {
            // Except version: the single form picks it (with its IPL) at release
            // level and has no track version field, so push it down to track 0.
            $tracks = $this->input('tracks');
            if ($this->filled('version')) {
                $tracks[0]['version'] = $this->input('version');
            }
            $this->merge([
                'tracks' => $tracks,
                'title' => $tracks[0]['title'],
                'titlelang' => $tracks[0]['titlelang'],
                'version' => $tracks[0]['version'],
                'genre' => $tracks[0]['genre'],
                'subgenre' => $tracks[0]['subgenre'],
                'primaryartists' => $tracks[0]['primaryartists'],
            ]);
        }
    }

    public function rules(): array
    {
        $strict = $this->strict;
        $single = $this->single;
        // Staff who may move a release through its lifecycle are not held to the
        // customer's 14-day lead time. `is_admin` was a dropped column, so this
        // had been applying the customer rule to everyone.
        $isAdmin = app(AdminScope::class)->allows('manage-releases-status');

        $rules = [
            /* ---------------------------------------------------------- */
            /* Release-level                                              */
            /* ---------------------------------------------------------- */
            'title' => 'required|string|max:255',
            'titlelang' => $strict ? 'required|string|max:255' : 'nullable|string|max:255',
            'recordlabel' => $strict ? 'required|string|max:100' : 'nullable|string|max:100',
            'upc' => $strict ? 'nullable|required_if:released,1|string|max:15' : 'nullable|string|max:15',
            'released' => 'required|boolean',
            'releaseddate' => $strict ? 'nullable|required_if:released,1|date' : 'nullable|date',
            'releaseon' => $strict
                ? ($isAdmin
                    ? 'required|date'
                    : ['required', 'date', $this->releaseDateRule()])
                : 'nullable|date',
            'tiktok_ytmusic_rerelease_date' => ['bail', 'nullable', 'date', new PreReleaseWindow()],

            // Overlap with single track. Get value from track instead
            'type' => $strict && $single ? 'required|string|in:single,album' : 'nullable|string|in:single,album',
            'version' => $strict && $single ? ['required', 'integer', $this->legacyRule('version')] : 'nullable|integer',
            'genre' => $strict && $single ? ['required', 'integer', $this->legacyRule('genre')] : 'nullable|integer',
            'subgenre' => $strict && $single ? ['nullable', 'integer', $this->legacyRule('subgenre')] : 'nullable|integer',

            // Overlap with single track. Use this value instead of track's primary artists
            'primaryartists' => $strict && !$single ? 'required|array|min:1' : 'nullable|array',
            'primaryartists.*.name' => 'nullable|string|max:100',
            'primaryartists.*.social' => 'nullable|url|starts_with:https://instagram.com,https://www.instagram.com',
            'primaryartists.*.spotify' => 'nullable|url|starts_with:https://open.spotify.com/',

            'cover' => $strict ? 'nullable|file|image|mimes:jpeg,jpg|max:10240' : 'nullable|file|image|max:10240',
            'ipl' => 'nullable|file|mimes:pdf,jpeg,jpg,png|max:10240',
            'cover_url' => 'nullable|string',
            'ipl_url' => 'nullable|string',

            /* ---------------------------------------------------------- */
            /* Tracks                                                     */
            /* ---------------------------------------------------------- */
            'tracks' => $strict ? 'required|array|min:1' : 'nullable|array',
        ];

        // Attached existing tracks only need their linkage validated — their
        // metadata/audio/roster is already persisted on the catalog row.
        $tracks = $this->input('tracks', []);
        if (is_array($tracks)) {
            foreach ($tracks as $index => $track) {
                $existing = (bool) ($track['isExisting'] ?? false);
                $instrumental = (bool) ($track['instrumental'] ?? false);
                $rules = array_merge(
                    $rules,
                    $existing
                        ? $this->existingTrackRules((int) $index)
                        : $this->trackRules((int) $index, $strict, $instrumental),
                );
            }
        }

        return $rules;
    }

    protected function existingTrackRules(int $index): array
    {
        return [
            "tracks.{$index}.id" => 'nullable|integer',
            "tracks.{$index}.isExisting" => 'nullable|boolean',
            "tracks.{$index}.existingTrackId" => 'nullable|integer',
            "tracks.{$index}.split_sheet_id" => 'nullable|integer',
        ];
    }

    protected function trackRules(int $index, bool $strict, bool $instrumental): array
    {
        return [
            // Overlap with single release. Get value from release instead
            "tracks.{$index}.id" => 'nullable|integer',
            "tracks.{$index}.title" => $strict ? 'required|string|max:255' : 'nullable|string|max:255',
            "tracks.{$index}.titlelang" => $strict ? 'required|string|max:255' : 'nullable|string|max:255',
            "tracks.{$index}.version" => $strict ? ['required', 'integer', $this->legacyRule('version')] : 'nullable|integer',
            "tracks.{$index}.genre" => $strict ? ['required', 'integer', $this->legacyRule('genre')] : 'nullable|integer',
            "tracks.{$index}.subgenre" => $strict ? ['nullable', 'integer', $this->legacyRule('subgenre')] : 'nullable|integer',

            "tracks.{$index}.instrumental" => $strict ? 'required|boolean' : 'nullable|boolean',
            "tracks.{$index}.lyrics" => $strict ? "nullable|required_if:tracks.{$index}.instrumental,0|string" : 'nullable|string',
            "tracks.{$index}.lyriclang" => $strict ? "nullable|required_if:tracks.{$index}.instrumental,0|string|max:5" : 'nullable|string|max:5',
            "tracks.{$index}.explicit" => $strict ? "nullable|required_if:tracks.{$index}.instrumental,0|string|in:non-explicit,explicit,clean" : 'nullable|string|in:non-explicit,explicit,clean',
            "tracks.{$index}.isrc" => 'nullable|string|max:15',
            "tracks.{$index}.iswc" => 'nullable|string|max:100',
            "tracks.{$index}.duration" => 'nullable|integer|min:0',

            // Overlap with single release. Use this value instead of release's primary artists
            "tracks.{$index}.primaryartists" => $strict ? 'required|array|min:1' : 'nullable|array',
            "tracks.{$index}.primaryartists.*.name" => $strict ? 'required|filled|string|min:1|max:100' : 'nullable|string|max:100',
            "tracks.{$index}.primaryartists.*.social" => $strict ? 'required|filled|url|starts_with:https://instagram.com,https://www.instagram.com' : 'nullable|url|starts_with:https://instagram.com,https://www.instagram.com',
            "tracks.{$index}.primaryartists.*.spotify" => 'nullable|url|starts_with:https://open.spotify.com/',

            "tracks.{$index}.featuredartists" => 'nullable|array',
            "tracks.{$index}.featuredartists.*.name" => $strict ? 'required|filled|string|min:1|max:100' : 'nullable|string|max:100',
            "tracks.{$index}.featuredartists.*.social" => $strict ? 'required|filled|url|starts_with:https://instagram.com,https://www.instagram.com' : 'nullable|url|starts_with:https://instagram.com,https://www.instagram.com',
            "tracks.{$index}.featuredartists.*.spotify" => 'nullable|url|starts_with:https://open.spotify.com/',

            "tracks.{$index}.contributors" => 'nullable|array',
            "tracks.{$index}.contributors.*.name" => $strict ? 'required|string|max:100|min:1' : 'nullable|string|max:100',
            "tracks.{$index}.contributors.*.role" => $strict ? ['required', 'integer', $this->legacyRule('contributor')] : 'nullable|integer',

            "tracks.{$index}.productions" => 'nullable|array',
            "tracks.{$index}.productions.*.name" => $strict ? 'required|string|max:100|min:1' : 'nullable|string|max:100',
            "tracks.{$index}.productions.*.role" => $strict ? ['required', 'integer', $this->legacyRule('production')] : 'nullable|integer',

            // New mechanism — full songwriter roster per track
            "tracks.{$index}.songwriters" => $strict ? 'required|array|min:1' : 'nullable|array',
            "tracks.{$index}.songwriters.*.name" => $strict ? 'required|string|min:1|max:100' : 'nullable|string|max:100',
            "tracks.{$index}.songwriters.*.role" => $strict
                ? ($instrumental
                    ? 'required|string|in:composer'
                    : 'required|string|in:author,composer,author_composer')
                : ($instrumental
                    ? 'nullable|string|in:composer'
                    : 'nullable|string|in:author,composer,author_composer'),
            "tracks.{$index}.songwriters.*.email" => 'nullable|email|max:255',
            "tracks.{$index}.songwriters.*.ktp_num" => 'nullable|string|max:255',
            "tracks.{$index}.songwriters.*.phone" => 'nullable|string|max:255',
            "tracks.{$index}.songwriters.*.publisher" => 'nullable|string|max:255',
            "tracks.{$index}.songwriters.*.lmk" => 'nullable|string|max:255',
            "tracks.{$index}.songwriters.*.share" => $strict ? 'required|numeric|min:0.01|max:100' : 'nullable|numeric|min:0|max:100',

            "tracks.{$index}.fullAudio.temp" => 'nullable|string',
            "tracks.{$index}.fullAudio.name" => 'nullable|string',
            "tracks.{$index}.fullAudio.url" => 'nullable|string',
            "tracks.{$index}.fullAudio.duration" => 'nullable|integer|min:0',
            "tracks.{$index}.trimmedAudio.temp" => 'nullable|string',
            "tracks.{$index}.trimmedAudio.name" => 'nullable|string',
            "tracks.{$index}.trimmedAudio.url" => 'nullable|string',
            "tracks.{$index}.trimmedAudio.duration" => 'nullable|integer|min:0',
            "tracks.{$index}.isExisting" => 'nullable|boolean',
            "tracks.{$index}.existingTrackId" => 'nullable|integer',
            "tracks.{$index}.split_sheet_id" => 'nullable|integer',
            // #G4: split_sheet_id is validated for shape but the backend has no
            // column yet (B3). It is ACCEPTED and IGNORED on save until B3 lands —
            // never persist it, never reject it. The frontend currently strips it
            // anyway (utils.ts), so this rule is defensive for the day B3 turns it on.
        ];
    }

    /**
     * Cross-field checks — strict tier only. Mirrors ReleaseService::submit()
     * (cover/IPL presence, full+trimmed audio) plus the new songwriter roster
     * rules (100% share total, reject 0% shares, no duplicate names).
     */
    public function after(): array
    {
        if (!$this->strict) {
            return [];
        }

        return [
            function (Validator $validator) {
                $this->validateCoverAndIpl($validator);
            },
            function (Validator $validator) {
                $tracks = $validator->getData()['tracks'] ?? [];
                foreach ($tracks as $index => $track) {
                    $this->validateTrackAudio($validator, $track, (int) $index);

                    if (! (bool) ($track['isExisting'] ?? false)) {
                        $this->validateSongwriters($validator, $track, (int) $index);
                    }
                }
            },
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Cross-field helpers                                                */
    /* ------------------------------------------------------------------ */

    protected function validateCoverAndIpl(Validator $validator): void
    {
        $data = $validator->getData();

        $hasCover = $this->hasFile('cover') || (bool) ($data['cover_url'] ?? null);
        if (!$hasCover) {
            $validator->errors()->add('cover', __('Cover art is required.'));
        }

        // When a cover file is actually uploaded, verify format and exact 3000x3000
        // resolution. The file inspection lives in ReleaseService (file
        // processing belongs there, not in a FormRequest).
        if ($this->hasFile('cover')) {
            app(ReleaseService::class)->coverErrors($this->file('cover')->getPathname(), $validator);
        }

        $version = $data['version'] ?? null;
        if ($version !== null && (int) $version !== 1) {
            $hasIpl = $this->hasFile('ipl') || (bool) ($data['ipl_url'] ?? null);
            if (!$hasIpl) {
                $validator->errors()->add('ipl', __('Music Usage License (IPL) is required for non-original versions.'));
            }
        }
    }

    protected function validateTrackAudio(Validator $validator, array $track, int $index): void
    {
        $fullTemp = (string) ($track['fullAudio']['temp'] ?? '');
        $trimTemp = (string) ($track['trimmedAudio']['temp'] ?? '');
        $full = $fullTemp !== '' || (bool) ($track['fullAudio']['url'] ?? '');
        $trim = $trimTemp !== '' || (bool) ($track['trimmedAudio']['url'] ?? '');
        $isExisting = (bool) ($track['isExisting'] ?? false);

        if ($isExisting) {
            if (!($track['existingTrackId'] ?? null)) {
                $validator->errors()->add("tracks.{$index}.existingTrackId", __('Choose which existing track to use.'));
            }
            return;
        }

        if (!$full) {
            $validator->errors()->add("tracks.{$index}.fullAudio", __('A full audio file is required.'));
        }
        if (!$trim) {
            $validator->errors()->add("tracks.{$index}.trimmedAudio", __('A TikTok reference (trimmed) audio file is required.'));
            return;
        }

        // Fresh temp files still need format/bit-depth checks; persisted audio was
        // already validated at chunk-merge time (temp is empty on submit).
        if ($fullTemp !== '' || $trimTemp !== '') {
            app(ReleaseService::class)->audioErrors($track, $validator, $index);
        }
    }

    protected function validateSongwriters(Validator $validator, array $track, int $index): void
    {
        $songwriters = $track['songwriters'] ?? [];
        if (!is_array($songwriters) || $songwriters === []) {
            return; // base rule already reports this
        }

        if (!ShareHelper::totalEqualsHundred($songwriters)) {
            $validator->errors()->add(
                "tracks.{$index}.songwriters",
                __('Total songwriter share must be 100%.')
            );
        }

        $seenNames = [];
        $seenEmails = [];

        foreach ($songwriters as $i => $writer) {
            $name = strtolower(trim((string) ($writer['name'] ?? '')));
            if ($name !== '' && isset($seenNames[$name])) {
                $validator->errors()->add(
                    "tracks.{$index}.songwriters.{$i}.name",
                    __('Songwriter names must be unique within a split sheet.')
                );
            }
            $seenNames[$name] = true;

            $email = strtolower(trim((string) ($writer['email'] ?? '')));
            if ($email !== '' && isset($seenEmails[$email])) {
                $validator->errors()->add(
                    "tracks.{$index}.songwriters.{$i}.email",
                    __('Songwriter emails must be unique within a split sheet.')
                );
            }
            $seenEmails[$email] = true;
        }

        // Roster roles must make musical sense: an instrumental needs a composer,
        // a non-instrumental needs a lyricist (author) and a composer — or one
        // writer covering both roles (author_composer).
        $roles = array_column($songwriters, 'role');
        $hasAuthor = in_array('author', $roles, true);
        $hasComposer = in_array('composer', $roles, true);
        $hasBoth = in_array('author_composer', $roles, true);

        $instrumental = (bool) ($track['instrumental'] ?? false);
        if ($instrumental) {
            if (! $hasComposer && ! $hasBoth) {
                $validator->errors()->add(
                    "tracks.{$index}.songwriters",
                    __('An instrumental track needs at least one composer.')
                );
            }
        } elseif (! $hasBoth && ! ($hasAuthor && $hasComposer)) {
            $validator->errors()->add(
                "tracks.{$index}.songwriters",
                __('A non-instrumental track needs both a lyricist and a composer, or one songwriter with both roles.')
            );
        }
    }

    /* ------------------------------------------------------------------ */
    /* #A1 note — file inspection lives in the service layer.              */
    /* ------------------------------------------------------------------ */
    // The cover/audio format checks (getimagesize, getID3) live in
    // ReleaseService (coverErrors / audioErrors). This request only ORCHESTRATES
    // them from its after() hooks — file processing is a service concern, not a
    // FormRequest one. Presence checks (filefulltemp/filetrimmedtemp) stay here
    // because they are pure field validation.

    /* ------------------------------------------------------------------ */
    /* Shared rule builders                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Legacy-option rule: reject inactive options outright on save/submit.
     * Showing a release that already carries a legacy option is a separate,
     * read-only concern (the form bootstrap appends ?current= and the
     * legacy:true flag) — but it can never be saved again.
     */
    protected function legacyRule(string $kind): \Closure
    {
        return function ($attribute, $value, $fail) use ($kind) {
            if ($value === null || $value === 0 || $value === '0' || $value === '') {
                return;
            }

            $model = match ($kind) {
                'version' => Version::find($value),
                'genre' => Genre::find($value),
                'subgenre' => Subgenre::find($value),
                'contributor' => ContributorRole::find($value),
                'production' => ProductionRole::find($value),
                default => null,
            };

            // i18n: one whole-sentence key per option kind instead of
            // concatenating the kind into the sentence.
            if (!$model) {
                $fail(match ($kind) {
                    'version' => __('The selected version is invalid.'),
                    'genre' => __('The selected genre is invalid.'),
                    'subgenre' => __('The selected subgenre is invalid.'),
                    'contributor' => __('The selected contributor is invalid.'),
                    'production' => __('The selected production is invalid.'),
                    default => __('The selected :kind is invalid.', ['kind' => $kind]),
                });
                return;
            }
            if ($model->is_active) {
                return;
            }
            $fail(match ($kind) {
                'version' => __('The selected version is a legacy option and is no longer available.'),
                'genre' => __('The selected genre is a legacy option and is no longer available.'),
                'subgenre' => __('The selected subgenre is a legacy option and is no longer available.'),
                'contributor' => __('The selected contributor is a legacy option and is no longer available.'),
                'production' => __('The selected production is a legacy option and is no longer available.'),
                default => __('The selected :kind is a legacy option and is no longer available.', ['kind' => $kind]),
            });
        };
    }

    protected function releaseDateRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            try {
                $date = Carbon::parse($value);
            } catch (\Throwable $e) {
                return; // `date` rule reports it
            }
            if (!$date->isAfter(today()->addDays(13))) {
                $fail(__('The planned release date must be at least 14 days from today.'));
            }
        };
    }

    public function messages(): array
    {
        return [
            'title.required' => __('The release needs a title.'),
            'type.required' => __('Choose a release type.'),
            'releaseon.required' => __('Choose a release date.'),
            'tracks.required' => __('Add at least one track.'),
            'tracks.*.title.required' => __('Each track needs a title.'),
            'tracks.*.songwriters.required' => __('Each track needs at least one songwriter.'),
            'tracks.*.songwriters.*.share.min' => __('A songwriter share cannot be 0% — give each songwriter a share between 0 and 100.'),
            'tracks.*.songwriters.*.share.required' => __('Each songwriter needs a share percentage.'),
            'tracks.*.songwriters.*.name.required' => __('Each songwriter needs a name.'),
            'tracks.*.songwriters.*.role.in' => __('Choose a valid role for each songwriter.'),
            'primaryartists.required' => __('Add at least one primary artist.'),
            'primaryartists.*.name.required' => __('Each primary artist needs a name.'),
            'primaryartists.*.social.required' => __('Each primary artist needs a social link.'),
            'primaryartists.*.spotify.required' => __('Each primary artist needs a spotify link.'),
            'primaryartists.*.social.starts_with' => __('Each primary artist social link must start with https://instagram.com.'),
            'primaryartists.*.spotify.starts_with' => __('Each primary artist Spotify link must start with https://open.spotify.com/.'),
            'tracks.*.primaryartists.required' => __('Track :position Add at least one primary artist.'),
            'tracks.*.primaryartists.*.name.required' => __('Track :position Each primary artist needs a name.'),
            'tracks.*.primaryartists.*.social.required' => __('Track :position Each primary artist needs a social link.'),
            'tracks.*.primaryartists.*.spotify.required' => __('Track :position Each primary artist needs a spotify link.'),
            'tracks.*.primaryartists.*.social.starts_with' => __('Track :position Each primary artist social link must start with https://instagram.com.'),
            'tracks.*.primaryartists.*.spotify.starts_with' => __('Track :position Each primary artist Spotify link must start with https://open.spotify.com/.'),
            'tracks.*.featuredartists.*.social.starts_with' => __('Track :position Each featuring artist social link must start with https://instagram.com.'),
            'tracks.*.featuredartists.*.spotify.starts_with' => __('Track :position Each featuring artist Spotify link must start with https://open.spotify.com/.'),
            'cover.image' => __('Cover art must be an image.'),
            'cover.mimes' => __('Cover art must be a .jpg or .jpeg file.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => __('release title'),
            'type' => __('release type'),
            'version' => __('version'),
            'genre' => __('genre'),
            'subgenre' => __('subgenre'),

            'tracks.*.isrc' => __('track :position ISRC'),
            'tracks.*.iswc' => __('track :position ISWC'),
            'tracks.*.duration' => __('track :position duration'),
            'tracks.*.audioFile' => __('track :position audio file'),
            'tracks.*.trimmedFile' => __('track :position trimmed file'),
        ];
    }
}
