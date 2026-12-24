<?php

namespace Tests\Feature;

use App\Http\Controllers\HomeController;
use App\Models\User\Profile;
use App\Models\User\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerDashboardStreamsTest extends TestCase
{
    public function test_streams_and_top_songs_exclude_creation_and_video_views(): void
    {
        config([
            'database.default' => 'dash_testing',
            'database.connections.dash_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
        ]);
        // The controller uses MySQL's YEAR()/MONTH(); give SQLite the same functions.
        $pdo = DB::connection('dash_testing')->getPdo();
        $pdo->sqliteCreateFunction('YEAR', fn ($d) => (int) substr((string) $d, 0, 4));
        $pdo->sqliteCreateFunction('MONTH', fn ($d) => (int) substr((string) $d, 5, 2));
        foreach (['report_aggregate_multi', 'report_aggregate_monthly', 'report_aggregate_tracks'] as $name) {
            Schema::create($name, function (Blueprint $t) {
                $t->id(); $t->integer('profileid'); $t->date('sales_month'); $t->date('reporting_month')->nullable();
                $t->integer('quantity'); $t->decimal('client_rupiah_exact', 18, 4)->default(0);
                $t->string('platform')->nullable(); $t->string('country')->nullable(); $t->integer('trackid')->nullable();
                $t->string('sales_type')->default('Stream'); $t->string('artist_name')->nullable();
            });
        }
        Schema::create('tracks', fn (Blueprint $t) => [$t->id(), $t->integer('profileid'), $t->string('title'), $t->timestamps(), $t->softDeletes()]);
        Schema::create('releases', fn (Blueprint $t) => [$t->id(), $t->integer('profileid'), $t->string('status')->nullable(), $t->timestamps(), $t->softDeletes()]);
        Schema::create('announcements', fn (Blueprint $t) => [$t->id(), $t->date('start_date')->nullable(), $t->date('end_date')->nullable(), $t->timestamps()]);
        DB::table('tracks')->insert(['id' => 5, 'profileid' => 1, 'title' => 'Lagu', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('report_aggregate_multi')->insert([
            ['profileid' => 1, 'sales_month' => '2026-09-01', 'trackid' => 5, 'quantity' => 100, 'sales_type' => 'STREAMING', 'client_rupiah_exact' => 10],
            ['profileid' => 1, 'sales_month' => '2026-09-01', 'trackid' => 5, 'quantity' => 40, 'sales_type' => 'CREATION', 'client_rupiah_exact' => 5],
            ['profileid' => 1, 'sales_month' => '2026-09-01', 'trackid' => 5, 'quantity' => 900, 'sales_type' => 'VIDEO VIEW', 'client_rupiah_exact' => 1],
        ]);
        $user = new User(); $user->forceFill(['id' => 1]);
        $profile = new Profile(); $profile->forceFill(['id' => 1]);
        $user->setRelation('profile', $profile);
        $this->actingAs($user);

        $data = app(HomeController::class)->index()->getData();

        $this->assertSame(100, (int) collect($data['views'])->sum('y'));
        $this->assertSame(100, (int) $data['mostplayed']->first()['total_views']);
        $this->assertEquals(16, (float) $data['mostplayed']->first()['total_revenue']);
    }
}
