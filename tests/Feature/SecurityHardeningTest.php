<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureNotOutranked;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Services\FileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_chunk_index_cannot_leave_the_temp_folder(): void
    {
        foreach (['/../../../public/x.php', '1/../x', '-1', ''] as $index) {
            try {
                FileService::chunkStore(UploadedFile::fake()->create('c.bin', 1), $index, 'lagu');
                $this->fail("Index {$index} was accepted.");
            } catch (\InvalidArgumentException $e) {
                $this->assertSame('Invalid upload chunk index.', $e->getMessage());
            }
        }
    }

    public function test_staff_cannot_change_an_account_with_more_access(): void
    {
        foreach (['access_role_permissions', 'access_user_roles', 'access_roles', 'access_permissions'] as $table) {
            DB::table($table)->delete();
        }
        $this->seed([\Database\Seeders\PermissionSeeder::class, \Database\Seeders\RoleSeeder::class]);

        [$boss, $operator, $partner] = array_map(function (string $role) {
            $user = User::factory()->create();
            $user->roles()->attach(Role::where('name', $role)->value('id'));

            return $user;
        }, ['Super Admin', 'Operator', 'Partner']);

        $allowed = function (User $actor, User $target): bool {
            $request = Request::create('/', 'PUT', ['userid' => $target->id]);
            $request->setUserResolver(fn () => $actor);
            try {
                (new EnsureNotOutranked)->handle($request, fn () => response('ok'));

                return true;
            } catch (HttpException $e) {
                return false;
            }
        };

        $this->assertFalse($allowed($operator, $boss));
        $this->assertTrue($allowed($operator, $partner));
        $this->assertTrue($allowed($boss, $operator));
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_verified_identity_document_cannot_be_replaced(): void
    {
        $user = User::factory()->create();
        $profile = new Profile(['firstname' => 'A', 'lastname' => 'B', 'phone' => '1', 'country' => 'ID', 'address1' => 'A', 'city' => 'C',
            'state' => 'S', 'zip' => '1', 'bankname' => 'B', 'bankbranch' => 'B', 'accountname' => 'A', 'accountnumber' => '1', 'status' => 'verified']);
        $profile->userid = $user->id;
        $profile->save();
        $profile->identities()->create(['type' => 'ktp', 'disk' => 'local', 'identifier' => 'files/a.jpg', 'original_name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'uploaded_at' => now(), 'profileid' => $profile->id]);

        $request = Request::create('/profile/identity', 'PUT', ['type' => 'ktp'], [], ['file' => UploadedFile::fake()->create('b.pdf', 1, 'application/pdf')]);
        $this->actingAs($user);
        app()->instance('request', $request);
        $response = app(\App\Http\Controllers\ProfileController::class)->update_identity($request);

        $this->assertStringContainsString('dikunci', __($response->getSession()->get('errors')->first(), [], 'id'));
        $this->assertSame('files/a.jpg', $profile->identities()->where('type', 'ktp')->value('identifier'));
    }

    public function test_technical_errors_are_not_shown(): void
    {
        $this->assertSame('Release not found', error_message(new \Exception('Release not found')));

        $general = __('Something went wrong. Please try again.');
        foreach ([new \ErrorException('Attempt to read property "x" on null'), new \Error('boom'),
            new \Exception('SQLSTATE[23000]: Integrity constraint'), new \RuntimeException('Cannot open /var/www/x')] as $e) {
            $this->assertSame($general, error_message($e));
        }
    }
}
