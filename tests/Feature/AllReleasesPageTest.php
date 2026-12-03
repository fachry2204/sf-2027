<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Release;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AllReleasesPageTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $permissions): User
    {
        $user = User::create(['name' => 'Staf', 'email' => uniqid() . '@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $role = Role::create(['name' => uniqid(), 'description' => 'x']);
        foreach ($permissions as $slug) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 't'])->id);
        }
        $user->roles()->attach($role);

        return $user->fresh();
    }

    private function releases(): void
    {
        foreach ([['Terbit Album', 'album', 'released', 3], ['Terbit Single', 'single', 'released', 1], ['Draf Rahasia', 'album', 'draft', 9], ['Antre Rahasia', 'single', 'pending', 5]] as [$title, $type, $status, $tracks]) {
            Release::create(['title' => $title, 'type' => $type, 'status' => $status, 'tracknum' => $tracks]);
        }
    }

    private function titles(string $status, int $column = 6, string $direction = 'desc'): array
    {
        return collect($this->getJson(route('admin.releases.get_data', $status) . "?order[0][column]=$column&order[0][dir]=$direction&length=50")
            ->assertOk()->json('data'))->pluck('title')->all();
    }

    public function test_cards_count_published_releases_and_all_tab_leaves_drafts_out(): void
    {
        $this->releases();

        $page = $this->actingAs($this->staff(['view-releases', 'view-releases-all']))->get('/v2/admin/releases')->assertOk();

        $this->assertEquals(1, $page->viewData('by_type')['album']);
        $this->assertEquals(1, $page->viewData('by_type')['single']);
        $this->assertEquals(3, $page->viewData('by_status')['all']);
        $this->assertCount(3, $this->titles('all'));
        $page->assertSee('id="draft"', false)->assertSee('id="rl-panel-pending"', false);
    }

    public function test_columns_sort_by_what_their_heading_says(): void
    {
        $this->releases();
        $this->actingAs($this->staff(['view-releases', 'view-releases-all']));

        $this->assertSame(['Antre Rahasia', 'Terbit Album', 'Terbit Single'], $this->titles('all', 1));
        Release::where('title', 'Terbit Single')->update(['contract_expired_at' => '2030-01-01']);
        $this->assertSame('Terbit Single', $this->titles('released', 8)[0]);
    }

    public function test_limited_viewers_only_count_and_export_published_releases(): void
    {
        $this->releases();
        $this->actingAs($this->staff(['view-releases']));

        $page = $this->get('/v2/admin/releases')->assertOk()->assertDontSee('id="draft"', false);
        $this->assertNull($page->viewData('by_status')->get('pending'));
        $this->assertEquals(2, $page->viewData('by_status')['all']);

        $csv = $this->post(route('admin.releases.export.releases'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Terbit Album', $csv);
        $this->assertStringNotContainsString('Rahasia', $csv);
        $this->post(route('admin.releases.export.tracks'))->assertOk();
    }

    public function test_actions_follow_permissions(): void
    {
        $this->actingAs($this->staff(['view-releases']))->get('/v2/admin/releases')
            ->assertDontSee('"edit":"http', false)->assertDontSee('Buat Rilis')->assertDontSee(route('v2.admin.release.create'));

        $this->actingAs($this->staff(['view-releases', 'view-releases-all', 'edit-releases', 'create-releases']))->get('/v2/admin/releases')
            ->assertSee(':id\/edit', false)->assertSee(route('v2.admin.release.create'));
    }
}
