<?php

namespace Tests\Feature;

use App\Models\Release;
use App\Notifications\Customer\Release\Submitted;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * Notifications are built inside the actor's request, after SetLocale has
 * applied the actor's UI language. Their text must not follow it: the
 * recipient never chose that language, and toDatabase() stores the subject
 * permanently. Until per-recipient language lands (DI-6) they stay English.
 */
class NotificationLocaleTest extends TestCase
{
    public function test_notification_text_ignores_the_actors_ui_language(): void
    {
        App::setLocale('id');

        $release = new Release(['title' => 'Demo']);
        $release->id = 1;

        $data = (new Submitted($release))->toDatabase(new \stdClass());

        $this->assertSame('New Release Submitted', $data['subject']);
        $this->assertSame('Your release with title "Demo" has been successfully submitted.', $data['message']);
    }

    public function test_building_a_notification_restores_the_request_locale(): void
    {
        App::setLocale('id');

        $release = new Release(['title' => 'Demo']);
        $release->id = 1;
        new Submitted($release);

        $this->assertSame('id', App::getLocale());
    }
}
