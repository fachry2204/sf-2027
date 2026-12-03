<?php

namespace App\V2\Domains\Publishing\Services;

/**
 * Before → after for a roster, in the one shape both paths that change one can
 * produce: Member rows, Signee rows, or raw form input.
 *
 * Keyed on the email, lowercased and trimmed — the only stable identity the
 * forms send. Ids are not in the payload and the name is often the thing being
 * corrected, which is why SigningService::replaceRoster() matches on it too.
 *
 * One consequence worth stating plainly: correcting someone's EMAIL reads as a
 * removal plus an addition. The old address is told it is off the sheet and the
 * new one is told the sheet changed. Both are true and neither is wrong, but
 * nothing here can tell a rename from two unrelated edits.
 *
 * A row with no email keeps a synthetic key so it still counts as a change
 * (split_sheet_members.email is nullable and backfilled rows can be blank), but
 * RosterChangeNotifier cannot address it and counts it as skipped.
 */
final class RosterDiff
{
    /**
     * @param  array<string, array<string, mixed>>  $before  email => normalised row
     * @param  array<string, array<string, mixed>>  $after
     */
    private function __construct(
        private readonly array $before,
        private readonly array $after,
    ) {
    }

    public static function between(iterable $before, iterable $after): self
    {
        return new self(self::key($before), self::key($after));
    }

    /** @return array<string, array<string, mixed>> */
    public function added(): array
    {
        return array_diff_key($this->after, $this->before);
    }

    /** @return array<string, array<string, mixed>> */
    public function removed(): array
    {
        return array_diff_key($this->before, $this->after);
    }

    /**
     * Still on the roster, carrying the value as it stands NOW.
     *
     * @return array<string, array<string, mixed>>
     */
    public function retained(): array
    {
        return array_intersect_key($this->after, $this->before);
    }

    /**
     * The whole new roster, in the order it was given — what the mail prints.
     *
     * @return array<int, array<string, mixed>>
     */
    public function after(): array
    {
        return array_values($this->after);
    }

    /**
     * Did anything actually move?
     *
     * EVERY field counts, not only name/role/share: the decision taken for this
     * feature is that correcting a phone number or a publisher is still an
     * amendment worth telling people about. What this guards is the empty save —
     * an admin opening the form, changing nothing, and pressing Save. That must
     * mail nobody.
     */
    public function changed(): bool
    {
        if ($this->added() !== [] || $this->removed() !== []) {
            return true;
        }

        foreach ($this->retained() as $email => $row) {
            if ($row !== $this->before[$email]) {
                return true;
            }
        }

        return false;
    }

    public function isEmpty(): bool
    {
        return ! $this->changed();
    }

    /** @return array<string, array<string, mixed>> */
    private static function key(iterable $rows): array
    {
        $keyed = [];
        $index = 0;

        foreach ($rows as $row) {
            $normalised = self::normalise($row);

            // No email: not addressable, but still part of the comparison. The
            // synthetic key is positional, so reordering email-less rows reads as
            // a change. They are legacy-only, and over-reporting is the safe
            // direction — the alternative is a silent amendment.
            $key = $normalised['email'] !== '' ? $normalised['email'] : "\0#{$index}";

            $keyed[$key] = $normalised;
            $index++;
        }

        return $keyed;
    }

    /**
     * One shape, whatever produced the row.
     *
     * share is rounded and compared as a FLOAT. The column is decimal(5,2) and
     * reads back as "50.000" while the payload sends 50.0; compared as strings,
     * every save looked like a change. That exact bug has already been fixed
     * once here, in replaceRoster()'s materiality test — this is the same trap.
     *
     * @param  array<string, mixed>|object  $row
     * @return array<string, mixed>
     */
    private static function normalise(array|object $row): array
    {
        $get = function (string ...$keys) use ($row) {
            foreach ($keys as $key) {
                $value = is_array($row) ? ($row[$key] ?? null) : ($row->{$key} ?? null);

                if ($value !== null && $value !== '') {
                    return $value;
                }
            }

            return null;
        };

        return [
            // Signee calls it full_name, Member calls it name.
            'name' => (string) ($get('name', 'full_name') ?? ''),
            'email' => strtolower(trim((string) ($get('email') ?? ''))),
            'role' => (string) ($get('role') ?? 'author'),
            'share' => round((float) ($get('share') ?? 0), 3),
            'ktp_num' => (string) ($get('ktp_num') ?? ''),
            'phone' => (string) ($get('phone') ?? ''),
            'publisher' => (string) ($get('publisher') ?? ''),
            'lmk' => (string) ($get('lmk') ?? ''),
        ];
    }
}
