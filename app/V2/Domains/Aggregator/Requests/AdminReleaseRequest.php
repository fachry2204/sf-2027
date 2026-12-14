<?php

namespace App\V2\Domains\Aggregator\Requests;

use App\V2\Domains\Common\Services\StatusOverrideService;
use Illuminate\Validation\Rule;

/**
 * The customer rules plus the two fields only staff may send.
 *
 * Privilege itself is carried by the route middleware (see routes/web/v2/web.php);
 * this validates shape only. Keeping it in a FormRequest rather than a controller
 * helper means the owner rule sits beside every other rule instead of drifting
 * apart from them in two separate controllers.
 */
class AdminReleaseRequest extends ReleaseRequest
{
    /**
     * The customer request derives its validation tier from the submitted
     * `status`: anything but draft means "submitting", so everything must be
     * complete. That is wrong here — `status` on this route is the admin
     * OVERRIDE, a raw write with no side effects, so keying strictness to it
     * would demand a fully-populated release just to correct a stale status.
     *
     * Staff always get the loose tier. Completeness is still enforced where it
     * matters: the customer submit path is untouched.
     */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->strict = false;
    }

    public function rules(): array
    {
        // Only staff who may review releases pick the aggregator; from others it is ignored.
        $aggregator = current_user()?->hasPermission('manage-releases-status')
            ? ['aggregator' => ['sometimes', 'nullable', Rule::in(array_merge(
                array_values(\App\Support\Aggregators::all()),
                // a release may still carry a name that is no longer in the list
                array_filter([\Illuminate\Support\Facades\DB::table('releases')->where('id', $this->route('id'))->value('aggregator')]),
            ))]]
            : [];

        return parent::rules() + $aggregator + [
            'profileid' => [
                $this->isMethod('POST') ? 'required' : 'sometimes',
                'integer',
                Rule::exists('user_profiles', 'id'),
            ],
            'status' => ['sometimes', Rule::in(StatusOverrideService::RELEASE)],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'profileid.required' => __('Select the user this release belongs to.'),
            'profileid.exists' => __('That user no longer exists.'),
            'status.in' => __('That status cannot be set here.'),
        ];
    }
}
