<?php

namespace Tests\Feature\V2;

use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\SplitSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReleaseShowPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\SystemSeeder::class);
    }

    private function createProfile(User $user): \App\Models\User\Profile
    {
        $profile = new \App\Models\User\Profile([
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_aggregator' => 1, 'status' => 'verified',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    public function test_page_lists_songwriters_from_the_split_sheet_not_the_track(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);

        $sheet = SplitSheet::create([
            'profileid' => $profile->id, 'title' => 'A Split',
            'internal_number' => 'SS-000123', 'state' => 'established',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id, 'name' => 'Sheet Writer',
            'role' => 'author', 'share' => 100, 'email' => 'sheet@example.com',
        ]);

        $track = Track::create([
            'profileid' => $profile->id,
            'title' => 'Song One', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist One']],
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 200,
            'split_sheet_id' => $sheet->id,
            // The track's own list is stale history: the page must ignore it.
            'songwriters' => [['name' => 'Stale Track Writer', 'role' => 'author', 'share' => 100]],
        ]);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'My Release', 'status' => 'released', 'type' => 'single',
        ]);
        $release->tracks()->attach([$track->id => ['track_order' => 0]]);

        $this->actingAs($user)
            ->get("/v2/releases/{$release->id}")
            ->assertStatus(200)
            ->assertSee('My Release')
            ->assertSee('Song One')
            ->assertSee('Sheet Writer')
            ->assertSee('Split sheet SS-000123')
            ->assertDontSee('Stale Track Writer');
    }

    public function test_page_says_so_when_a_track_has_no_split_sheet(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);

        $track = Track::create([
            'profileid' => $profile->id,
            'title' => 'Sheetless Song', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist One']],
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 100,
        ]);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Bare Release', 'status' => 'released', 'type' => 'single',
        ]);
        $release->tracks()->attach([$track->id => ['track_order' => 0]]);

        // Pages default to Indonesian; this file checks the English wording.
        $this->actingAs($user)
            ->withCookie(\App\Http\Middleware\SetLocale::COOKIE, 'en')
            ->get("/v2/releases/{$release->id}")
            ->assertStatus(200)
            ->assertSee('No split sheet yet.');
    }

    public function test_another_profile_cannot_open_the_page(): void
    {
        $owner = User::factory()->create();
        $ownerProfile = $this->createProfile($owner);
        $release = Release::create([
            'profileid' => $ownerProfile->id,
            'title' => 'Private Release', 'status' => 'released', 'type' => 'single',
        ]);

        $stranger = User::factory()->create();
        $this->createProfile($stranger);

        $this->actingAs($stranger)->get("/v2/releases/{$release->id}")->assertStatus(404);
    }
}
