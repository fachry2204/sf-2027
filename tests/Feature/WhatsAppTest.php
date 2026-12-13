<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Bus;

use App\Notifications\Admin\Release\Submission;

use App\Models\User\User;
use App\Models\Release;

use App\Services\WhatsAppService;

class WhatsAppTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    public function test(): void
    {
        // Manual check only: it messages a real person, so it never runs with the normal test suite.
        if (! env('RUN_WHATSAPP_TEST')) {
            $this->markTestSkipped('Set RUN_WHATSAPP_TEST=1 to send a real WhatsApp message.');
        }

        $user       = User::where('email', 'eadriadi@gmail.com')->first();
        $release    = Release::latest()->first();
        
        $user->notify(new Submission($release));

        $this->assertTrue(true);
    }
}
