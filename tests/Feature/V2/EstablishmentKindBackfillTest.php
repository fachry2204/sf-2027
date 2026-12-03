<?php

namespace Tests\Feature\V2;

use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Rows written before amendments existed are all originals.
 *
 * Without the backfill they would be indistinguishable from staff amendments,
 * and SignatureResolver — which filters on kind='established' — would stop
 * finding the signature files on every request approved before this shipped.
 */
class EstablishmentKindBackfillTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_09_29_000001_add_kind_to_split_sheet_establishments.php';

    private function sheet(string $number): SplitSheet
    {
        $user = User::factory()->create();
        $profile = new Profile([
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1, 'status' => 'verified',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return SplitSheet::create([
            'profileid' => $profile->id, 'title' => 'Legacy',
            'internal_number' => $number, 'state' => 'established',
        ]);
    }

    public function test_existing_rows_are_marked_established(): void
    {
        $sheet = $this->sheet('SS-000001');
        $migration = require base_path(self::MIGRATION);

        // Roll the columns off, so the row below is written exactly as one from
        // before this feature would have been.
        $migration->down();
        $this->assertFalse(Schema::hasColumn('split_sheet_establishments', 'kind'));

        $id = DB::table('split_sheet_establishments')->insertGetId([
            'split_sheet_id' => $sheet->id,
            'signing_round_id' => 7,
            'established_at' => now(),
            'roster' => json_encode([['name' => 'Ayu', 'share' => 100.0]]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertSame('established', SplitSheetEstablishment::findOrFail($id)->kind);
        // …and therefore still visible to the resolver's scope.
        $this->assertTrue(SplitSheetEstablishment::original()->whereKey($id)->exists());
    }

    public function test_the_column_defaults_to_established(): void
    {
        $sheet = $this->sheet('SS-000002');

        // ReviewService sets it explicitly, but anything that does not must still
        // land on the safe side: an original, never an amendment.
        $id = DB::table('split_sheet_establishments')->insertGetId([
            'split_sheet_id' => $sheet->id,
            'signing_round_id' => 8,
            'established_at' => now(),
            'roster' => json_encode([['name' => 'Ayu', 'share' => 100.0]]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame('established', SplitSheetEstablishment::findOrFail($id)->kind);
    }
}
