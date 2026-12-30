<?php

namespace Tests\Feature;

use App\Models\Release;
use App\Services\Releases\ReleaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminRejectReasonTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'reject_reason_testing', 'database.connections.reject_reason_testing'=>[
            'driver'=>'sqlite', 'database'=>':memory:', 'prefix'=>'', 'foreign_key_constraints'=>false,
        ]]);
        Log::setDefaultDriver('null');
        Schema::create('releases', function ($t) {
            $t->id();
            foreach (array_diff((new Release)->getFillable(), ['primaryartists','featuredartists','contributors','productions','songwriters']) as $field) $t->string($field)->nullable();
            $t->timestamps();
        });
        Schema::create('release_histories', function ($t) {
            $t->id(); $t->integer('release_id'); $t->string('action'); $t->text('message'); $t->string('type');
            $t->integer('user_id')->nullable(); $t->integer('admin_user_id')->nullable(); $t->timestamps();
        });
    }

    protected function tearDown(): void { DB::purge('reject_reason_testing'); parent::tearDown(); }

    private function release(string $status): Release
    {
        return Release::forceCreate(['title'=>'Lagu Uji','status'=>$status,'reason'=>'Cover buram','delete_by'=>'2030-01-05 00:00:00']);
    }

    public function test_reason_is_replaced_and_the_revision_window_is_untouched(): void
    {
        $release = $this->release('rejected');

        app(ReleaseService::class)->adminUpdateRejectReason($release, 'Cover minimal 3000 px');

        $fresh = $release->fresh();
        $this->assertSame('Cover minimal 3000 px', $fresh->reason);
        $this->assertSame('rejected', $fresh->status);
        $this->assertSame('2030-01-05 00:00:00', (string) $fresh->getRawOriginal('delete_by'));
        $this->assertSame('Rejection reason edited by admin: Cover minimal 3000 px', DB::table('release_histories')->value('message'));
    }

    public function test_reason_of_a_release_that_is_not_rejected_cannot_be_edited(): void
    {
        $release = $this->release('pending');

        $this->expectException(\DomainException::class);
        try {
            app(ReleaseService::class)->adminUpdateRejectReason($release, 'Alasan baru');
        } finally {
            $this->assertSame('Cover buram', $release->fresh()->reason);
            $this->assertSame(0, DB::table('release_histories')->count());
        }
    }
}
