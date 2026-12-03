<?php

namespace App\V2\Domains\Publishing\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only. Privilege is the can:edit-publishing middleware on the route.
 *
 * Shares are deliberately NOT required to total 100: staff edits are
 * unrestricted by decision, and the form warns rather than blocks. The history
 * entry is the control.
 */
class AmendSplitSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Shared with AmendRecipientsRequest: the preview must judge the same
     * payload the save will, or it previews something the save would reject.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function memberRules(): array
    {
        return [
            'members' => ['required', 'array', 'min:1'],

            // distinct, as PublishingRequest already requires of the customer.
            // Two rows sharing an email are not merely untidy: RosterDiff keys on
            // the email, so they collapse into one and the amendment notice
            // prints a roster with a payee missing from it — a split that does
            // not add up, mailed to everyone it binds. A duplicate can also hide
            // a real change behind an unchanged-looking diff and send nothing at
            // all.
            'members.*.name' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'members.*.email' => ['required', 'email', 'max:255', 'distinct:ignore_case'],
            'members.*.role' => ['required', 'in:author,composer,author_composer'],
            'members.*.share' => ['required', 'numeric', 'min:0', 'max:100'],
            'members.*.ktp_num' => ['nullable', 'string', 'max:255'],
            'members.*.phone' => ['nullable', 'string', 'max:255'],
            'members.*.publisher' => ['nullable', 'string', 'max:255'],
            'members.*.lmk' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function rules(): array
    {
        return [
            // The customer the caller believes they are working on. The service
            // matches it against the sheet's own profileid and refuses a mismatch,
            // so a mistyped sheet id cannot reprice a different customer's
            // catalogue. Existence only here; the match is a domain rule.
            'profileid' => ['required', 'integer', 'exists:user_profiles,id'],

            // Required: an amendment with no stated cause is indistinguishable
            // from a mistake when someone reads the trail a year later. It is
            // also sent verbatim to every songwriter, and to anyone removed —
            // the form says so.
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ] + self::memberRules();
    }

    public function messages(): array
    {
        return [
            'reason.required' => __('Say why this split sheet is being amended.'),
            'reason.min' => __('Give enough detail that someone reading the trail later understands the change.'),
            'members.required' => __('A split sheet cannot be emptied. Delete the sheet instead.'),
            'members.*.name.distinct' => __('Each songwriter can be listed only once.'),
            'members.*.email.distinct' => __('Each songwriter email can be listed only once.'),
            'profileid.required' => __('Select the user this split sheet belongs to.'),
        ];
    }
}
