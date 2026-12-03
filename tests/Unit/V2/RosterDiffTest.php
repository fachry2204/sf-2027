<?php

namespace Tests\Unit\V2;

use App\V2\Domains\Publishing\Services\RosterDiff;
use PHPUnit\Framework\TestCase;

/**
 * The comparison that decides who hears about a roster change.
 *
 * No database: the whole point of the value object is that this can be checked
 * without one.
 */
class RosterDiffTest extends TestCase
{
    private function row(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ayu Lestari',
            'email' => 'ayu@example.com',
            'role' => 'author',
            'share' => 50,
        ], $overrides);
    }

    public function test_an_identical_roster_is_no_change(): void
    {
        $roster = [$this->row(), $this->row(['name' => 'Bima', 'email' => 'bima@example.com'])];

        $this->assertTrue(RosterDiff::between($roster, $roster)->isEmpty());
    }

    /**
     * The decimal(5,2) trap. The column reads back as "50.000" while the form
     * sends 50.0; compared as strings every save looked like a change, and the
     * same bug has already been fixed once in replaceRoster()'s materiality
     * test.
     */
    public function test_a_decimal_string_share_is_not_a_change(): void
    {
        $before = [$this->row(['share' => '50.000'])];
        $after = [$this->row(['share' => 50.0])];

        $this->assertTrue(RosterDiff::between($before, $after)->isEmpty());
    }

    public function test_email_case_and_whitespace_are_the_same_person(): void
    {
        $before = [$this->row(['email' => 'Ayu@Example.com'])];
        $after = [$this->row(['email' => '  ayu@example.com '])];

        $diff = RosterDiff::between($before, $after);

        $this->assertTrue($diff->isEmpty());
        $this->assertCount(1, $diff->retained());
        $this->assertSame([], $diff->added());
    }

    public function test_a_moved_share_is_a_change_and_the_person_is_retained(): void
    {
        $before = [$this->row(['share' => 50])];
        $after = [$this->row(['share' => 60])];

        $diff = RosterDiff::between($before, $after);

        $this->assertTrue($diff->changed());
        $this->assertArrayHasKey('ayu@example.com', $diff->retained());
        // The retained row carries the NEW value — the mail states what it is now.
        $this->assertSame(60.0, $diff->retained()['ayu@example.com']['share']);
    }

    /** Cosmetic counts: the decision for this feature is that any change notifies. */
    public function test_a_phone_correction_is_still_a_change(): void
    {
        $before = [$this->row(['phone' => '0800'])];
        $after = [$this->row(['phone' => '0811'])];

        $this->assertTrue(RosterDiff::between($before, $after)->changed());
    }

    public function test_a_dropped_person_is_removed_not_retained(): void
    {
        $before = [$this->row(), $this->row(['name' => 'Bima', 'email' => 'bima@example.com'])];
        $after = [$this->row(['share' => 100])];

        $diff = RosterDiff::between($before, $after);

        $this->assertArrayHasKey('bima@example.com', $diff->removed());
        $this->assertArrayNotHasKey('bima@example.com', $diff->retained());
    }

    public function test_a_new_person_is_added(): void
    {
        $before = [$this->row()];
        $after = [$this->row(), $this->row(['name' => 'Citra', 'email' => 'citra@example.com'])];

        $this->assertArrayHasKey('citra@example.com', RosterDiff::between($before, $after)->added());
    }

    /**
     * Documents the ambiguity rather than pretending it is solved: a corrected
     * email is indistinguishable from one person leaving and another arriving.
     * The old address is told it is off the sheet, which is the right outcome
     * either way.
     */
    public function test_a_corrected_email_reads_as_a_removal_plus_an_addition(): void
    {
        $before = [$this->row(['email' => 'typo@example.com'])];
        $after = [$this->row(['email' => 'ayu@example.com'])];

        $diff = RosterDiff::between($before, $after);

        $this->assertArrayHasKey('typo@example.com', $diff->removed());
        $this->assertArrayHasKey('ayu@example.com', $diff->added());
        $this->assertSame([], $diff->retained());
    }

    /** Legacy members can have no email. They still count as a change; they just cannot be told. */
    public function test_an_email_less_member_still_counts_as_a_change(): void
    {
        $before = [$this->row(['email' => null, 'share' => 50])];
        $after = [$this->row(['email' => null, 'share' => 70])];

        $this->assertTrue(RosterDiff::between($before, $after)->changed());
    }

    public function test_a_signee_row_and_a_member_row_normalise_to_the_same_shape(): void
    {
        // Signee calls it full_name; Member calls it name.
        $signee = (object) ['full_name' => 'Ayu Lestari', 'email' => 'ayu@example.com', 'role' => 'author', 'share' => '50.00'];

        $this->assertTrue(RosterDiff::between([$this->row()], [$signee])->isEmpty());
    }
}
