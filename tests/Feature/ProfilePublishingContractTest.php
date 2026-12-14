<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Contract;
use App\Models\User\Profile;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The publishing agreement raised against a user profile, the way the
 * aggregator one always has been — and the customer's own page for reading it.
 */
class ProfilePublishingContractTest extends TestCase
{
    use RefreshDatabase;

    private function createProfile(User $user, array $overrides = []): Profile
    {
        $profile = new Profile(array_merge([
            'firstname' => 'Song', 'lastname' => 'Writer',
            'phone' => '081234567890', 'country' => 'ID',
            'address1' => 'Jalan Satu', 'city' => 'Jakarta', 'state' => 'DKI',
            'zip' => '12345', 'bankname' => 'BCA', 'bankbranch' => 'Pusat',
            'accountname' => 'Song Writer', 'accountnumber' => '1234567890',
            'ktp_num' => '3171000000000001',
            'feature_publishing' => 1, 'status' => 'verified',
        ], $overrides));
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    /** @param array<int,string> $slugs */
    private function staff(array $slugs): User
    {
        $user = User::factory()->create();
        $this->createProfile($user, ['feature_publishing' => 0]);

        $role = Role::firstOrCreate(['name' => 'Role '.implode('-', $slugs)], ['description' => 'test']);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh();
    }

    private function customer(): Profile
    {
        return $this->createProfile(User::factory()->create(['email' => 'writer@example.com']));
    }

    /* ---------------------------------------------------------------- */

    public function test_admin_raises_a_publishing_contract_against_a_profile(): void
    {
        $profile = $this->customer();
        $admin = $this->staff(['view-publishing', 'view-contracts', 'generate-contracts']);

        $this->actingAs($admin)
            ->post('/admin/publishing/contract/store', [
                'type' => 'publishing',
                'profileid' => $profile->id,
                'number' => 7,
                'month' => 9,
                'year' => 2026,
            ])
            ->assertRedirect();

        $contract = Contract::where('type', 'publishing')->firstOrFail();

        $this->assertSame($profile->id, (int) $contract->profileid);
        // The owner is what tells the PDF which party the agreement names.
        $this->assertSame(Profile::class, $contract->owner_type);
        $this->assertSame($profile->id, (int) $contract->owner_id);
        $this->assertSame('007/PKS-PUB/MSV/IX/2026', $contract->docnum);
    }

    public function test_the_admin_index_offers_the_create_form(): void
    {
        $profile = $this->customer();
        $admin = $this->staff(['view-publishing', 'view-contracts', 'generate-contracts']);

        $this->actingAs($admin)
            ->get('/admin/publishing/contract')
            ->assertOk()
            ->assertSee('Create Publishing Contract')
            ->assertSee($profile->full_name);
    }

    public function test_the_user_page_offers_the_create_form_too(): void
    {
        $profile = $this->customer();
        $admin = $this->staff(['view-users', 'view-publishing', 'view-contracts', 'generate-contracts']);

        $this->actingAs($admin)
            ->get("/admin/users/{$profile->user->id}")
            ->assertOk()
            ->assertSee('publishing-contract-modal')
            ->assertSee('Publishing Contract');
    }

    public function test_an_agreement_raised_from_the_user_page_is_owned_by_that_profile(): void
    {
        $profile = $this->customer();
        $admin = $this->staff(['view-users', 'view-publishing', 'view-contracts', 'generate-contracts']);

        // The user page posts the same form with profileid already fixed.
        $this->actingAs($admin)
            ->post('/admin/publishing/contract/store', [
                'type' => 'publishing', 'profileid' => $profile->id,
                'number' => 12, 'month' => 12, 'year' => 2026,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get("/admin/users/{$profile->user->id}")
            ->assertOk()
            ->assertSee('012/PKS-PUB/MSV/XII/2026')
            ->assertSee('All registered songs');
    }

    public function test_the_user_page_lists_every_product_in_one_table(): void
    {
        $profile = $this->customer();
        $profile->forceFill(['feature_aggregator' => 1])->save();
        $admin = $this->staff(['view-users', 'view-publishing', 'view-releases', 'view-contracts', 'generate-contracts']);

        $this->actingAs($admin)->post('/admin/publishing/contract/store', [
            'type' => 'publishing', 'profileid' => $profile->id,
            'number' => 1, 'month' => 1, 'year' => 2026,
        ]);
        $this->actingAs($admin)->post('/admin/releases/contract/store', [
            'type' => 'aggregator', 'profileid' => $profile->id,
            'number' => 1, 'month' => 1, 'year' => 2026,
        ]);

        $this->actingAs($admin)
            ->get("/admin/users/{$profile->user->id}")
            ->assertOk()
            ->assertSee('001/PKS-PUB/MSV/I/2026')
            ->assertSee('001/PKS-DMSV/I/2026')
            // One table, so the old per-product headings are gone.
            ->assertDontSee('Aggregator Contracts')
            ->assertDontSee('Publishing Contracts');
    }

    public function test_the_number_cannot_be_reused_within_a_year(): void
    {
        $profile = $this->customer();
        $admin = $this->staff(['view-publishing', 'view-contracts', 'generate-contracts']);

        $payload = [
            'type' => 'publishing', 'profileid' => $profile->id,
            'number' => 7, 'month' => 9, 'year' => 2026,
        ];

        $this->actingAs($admin)->post('/admin/publishing/contract/store', $payload);
        $this->actingAs($admin)->post('/admin/publishing/contract/store', $payload)
            ->assertSessionHasErrors();

        $this->assertSame(1, Contract::where('type', 'publishing')->count());
    }

    public function test_the_per_user_tab_lists_publishing_users_and_their_agreement(): void
    {
        $withContract = $this->customer();
        $withoutContract = $this->createProfile(
            User::factory()->create(['email' => 'second@example.com'])
        );
        // Aggregator-only users are not offered a publishing agreement.
        $this->createProfile(
            User::factory()->create(['email' => 'third@example.com']),
            ['feature_publishing' => 0, 'feature_aggregator' => 1],
        );

        $admin = $this->staff(['view-publishing', 'view-contracts', 'generate-contracts']);

        $this->actingAs($admin)->post('/admin/publishing/contract/store', [
            'type' => 'publishing', 'profileid' => $withContract->id,
            'number' => 1, 'month' => 1, 'year' => 2026,
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/admin/publishing/contract/_ajax/search-per-user?'.http_build_query([
                'draw' => 1, 'start' => 0, 'length' => 10,
                'order' => [['column' => 0, 'dir' => 'asc']],
            ]))
            ->assertOk();

        $rows = collect($response->json('data'));

        $this->assertCount(2, $rows);
        $this->assertSame('001/PKS-PUB/MSV/I/2026', $rows->firstWhere('id', '!=', null)['docnum']);
        $this->assertNull($rows->firstWhere('id', null)['docnum']);
        $this->assertNotNull($withoutContract->id);
    }

    public function test_a_request_owned_contract_stays_out_of_the_per_user_tab(): void
    {
        $profile = $this->customer();
        $admin = $this->staff(['view-publishing', 'view-contracts', 'generate-contracts']);

        $this->actingAs($admin)->post('/admin/publishing/contract/store', [
            'type' => 'publishing', 'profileid' => $profile->id,
            'number' => 1, 'month' => 1, 'year' => 2026,
        ]);

        // Re-own it the way the approval path does.
        Contract::where('type', 'publishing')->firstOrFail()->forceFill([
            'owner_type' => \App\Models\Publishing\Publishing::class,
            'owner_id' => 999,
        ])->save();

        $response = $this->actingAs($admin)
            ->getJson('/admin/publishing/contract/_ajax/search-per-user?'.http_build_query([
                'draw' => 1, 'start' => 0, 'length' => 10,
                'order' => [['column' => 0, 'dir' => 'asc']],
            ]))
            ->assertOk();

        $this->assertNull(collect($response->json('data'))->first()['docnum']);
    }

    public function test_the_customer_reads_the_agreement_on_its_own_page(): void
    {
        $profile = $this->customer();
        $admin = $this->staff(['view-publishing', 'view-contracts', 'generate-contracts']);

        $this->actingAs($admin)->post('/admin/publishing/contract/store', [
            'type' => 'publishing', 'profileid' => $profile->id,
            'number' => 3, 'month' => 5, 'year' => 2026,
        ]);

        $this->actingAs($profile->user)
            ->get('/contracts')
            ->assertOk()
            ->assertSee('003/PKS-PUB/MSV/V/2026')
            ->assertSee('All registered songs');
    }

    public function test_the_profile_page_no_longer_carries_the_contract_list(): void
    {
        $profile = $this->customer();
        $admin = $this->staff(['view-publishing', 'view-contracts', 'generate-contracts']);

        $this->actingAs($admin)->post('/admin/publishing/contract/store', [
            'type' => 'publishing', 'profileid' => $profile->id,
            'number' => 9, 'month' => 9, 'year' => 2026,
        ]);

        $this->actingAs($profile->user)
            ->get('/profile')
            ->assertOk()
            ->assertDontSee('009/PKS-PUB/MSV/IX/2026')
            // …but the page still points at where the contracts went.
            ->assertSee('My Contracts');
    }

    /**
     * The regression this feature exists to avoid: before the type switch,
     * every profile contract rendered from the aggregator template, which
     * names the wrong counterparty and the wrong agreement entirely.
     */
    public function test_a_profile_publishing_contract_renders_from_the_publishing_template(): void
    {
        $profile = $this->customer();
        $admin = $this->staff(['view-publishing', 'view-contracts', 'generate-contracts']);

        $this->actingAs($admin)->post('/admin/publishing/contract/store', [
            'type' => 'publishing', 'profileid' => $profile->id,
            'number' => 4, 'month' => 2, 'year' => 2026,
        ]);

        $contract = Contract::where('type', 'publishing')->firstOrFail();

        $response = $this->actingAs($profile->user)
            ->get("/contract/{$contract->id}")
            ->assertOk();

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }
}
