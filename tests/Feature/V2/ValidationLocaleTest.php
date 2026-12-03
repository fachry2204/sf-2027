<?php

namespace Tests\Feature\V2;

use App\Enums\SongwriterRole;
use App\V2\Domains\Aggregator\Requests\ReleaseRequest;
use App\V2\Domains\Common\Services\CommonService;
use App\V2\Domains\Publishing\Requests\PublishingRequest;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * v2 FormRequests used to hard-code English, overriding the catalog. Every
 * custom message must now resolve through __() under the active locale.
 */
class ValidationLocaleTest extends TestCase
{
    public function test_release_messages_follow_the_locale(): void
    {
        App::setLocale('id');

        $this->assertSame(
            __('The release needs a title.'),
            (new ReleaseRequest())->messages()['title.required'],
        );
        $this->assertNotSame('The release needs a title.', __('The release needs a title.'));
    }

    public function test_no_custom_message_is_left_untranslated(): void
    {
        App::setLocale('id');
        $catalog = json_decode(file_get_contents(lang_path('id.json')), true);

        foreach ([new ReleaseRequest(), new PublishingRequest()] as $request) {
            foreach ($request->messages() as $rule => $message) {
                $this->assertContains($message, $catalog, get_class($request) . " {$rule} is not translated");
            }
        }
    }

    public function test_songwriter_roles_come_from_the_enum(): void
    {
        App::setLocale('id');

        $names = collect(app(CommonService::class)->get_songwriter_roles())->pluck('name', 'id')->all();

        foreach (SongwriterRole::cases() as $role) {
            $this->assertSame($role->label(), $names[$role->value]);
        }
    }
}
