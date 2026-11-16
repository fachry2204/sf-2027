<?php

namespace Tests\Feature;

use App\Models\File;
use App\Models\Release;
use App\Services\LocalDriveMediaAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class LocalDriveMediaAuditTest extends \Tests\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'media_audit_test','database.connections.media_audit_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        Schema::create('releases',fn ($t)=>[$t->id(),$t->string('status')]);
        Schema::create('tracks',fn ($t)=>$t->id());
        Schema::create('release_track',fn ($t)=>[$t->integer('track_id'),$t->integer('release_id')]);
        Schema::create('filestorage',function ($t) {
            $t->id(); foreach (['disk','identifier','type','owner_type','owner_id'] as $field) $t->text($field)->nullable(); $t->timestamps();
        });
        (require database_path('migrations/2026_10_31_110000_create_drive_transfers_table.php'))->up();
        Storage::fake('local');
        DB::table('releases')->insert([['id'=>1,'status'=>'released'],['id'=>2,'status'=>'review']]);
    }

    protected function tearDown(): void { DB::purge('media_audit_test'); parent::tearDown(); }

    private function file(string $path, string $disk='local', int $owner=1, string $type='cover'): File
    {
        return File::create(['disk'=>$disk,'identifier'=>$path,'type'=>$type,'owner_type'=>Release::class,'owner_id'=>$owner]);
    }

    public function test_physical_files_are_classified_without_changing_bytes_or_database(): void
    {
        $disk=Storage::disk('local');
        foreach (['legacy-media/releases/one.jpg'=>'cover','tracks/unmapped.wav'=>'audio','legacy-media/thumb.jpg'=>'thumb','legacy-media/review.jpg'=>'review','tracks/unknown.wav'=>'other'] as $path=>$bytes) $disk->put($path,$bytes);
        $this->file('legacy-media/releases/one.jpg');
        $this->file('legacy-media/thumb.jpg',type:'thumbnail');
        $this->file('legacy-media/review.jpg',owner:2);
        $remote=$this->file('gdrive:renamed.wav','rclone');
        DB::table('drive_transfers')->insert(['file_id'=>$remote->id,'local_identifier'=>'old.wav','status'=>'relocation_failed','md5'=>md5('audio'),'size'=>5]);
        $before=DB::table('filestorage')->get();
        $rows=collect(app(LocalDriveMediaAudit::class)->rows())->keyBy('path');
        $this->assertSame('Published masih lokal',$rows['legacy-media/releases/one.jpg']['category']);
        $this->assertSame('Thumbnail tetap lokal',$rows['legacy-media/thumb.jpg']['category']);
        $this->assertSame('File lokal di luar cakupan Published',$rows['legacy-media/review.jpg']['category']);
        $this->assertSame([$remote->id],$rows['tracks/unmapped.wav']['file_ids']);
        $this->assertSame('Cocok checksum riwayat Published di Drive',$rows['tracks/unmapped.wav']['category']);
        $this->assertSame('Tidak tercatat',$rows['tracks/unknown.wav']['category']);
        $this->assertEquals($before,DB::table('filestorage')->get());
        $this->assertSame('audio',$disk->get('tracks/unmapped.wav'));
        $this->assertCount(5,$disk->allFiles());
    }

    public function test_same_size_wrong_hash_and_nonpublished_history_do_not_match(): void
    {
        Storage::disk('local')->put('tracks/source.wav','audio');
        foreach ([[1,md5('other')],[2,md5('audio')]] as [$owner,$hash]) {
            $file=$this->file('gdrive:'.$owner.'.wav','rclone',$owner);
            DB::table('drive_transfers')->insert(['file_id'=>$file->id,'local_identifier'=>'old.wav','status'=>'complete','md5'=>$hash,'size'=>5]);
        }
        $rows=iterator_to_array(app(LocalDriveMediaAudit::class)->rows());
        $this->assertSame('Tidak tercatat',$rows[0]['category']);
        $this->assertSame([],$rows[0]['file_ids']);
        $this->artisan('drive:audit-local-media')->expectsOutputToContain('Tidak tercatat')->assertSuccessful();
    }

    public function test_audio_requires_a_published_release_and_other_directories_are_excluded(): void
    {
        DB::table('tracks')->insert([['id'=>1],['id'=>2]]);
        DB::table('release_track')->insert([['track_id'=>1,'release_id'=>1],['track_id'=>2,'release_id'=>2]]);
        foreach ([1,2] as $id) {
            $path='tracks/'.$id.'.wav';
            Storage::disk('local')->put($path,'audio');
            File::create(['disk'=>'local','identifier'=>$path,'type'=>'full','owner_type'=>\App\Models\Track::class,'owner_id'=>$id]);
        }
        Storage::disk('local')->put('private/document.pdf','private');
        $rows=collect(app(LocalDriveMediaAudit::class)->rows())->keyBy('path');
        $this->assertCount(2,$rows);
        $this->assertSame('Published masih lokal',$rows['tracks/1.wav']['category']);
        $this->assertSame('File lokal di luar cakupan Published',$rows['tracks/2.wav']['category']);
        Storage::disk('local')->assertExists('private/document.pdf');
    }
}
