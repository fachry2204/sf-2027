<?php

namespace App\V2\Domains\Common\Services;

use App\Models\User\Profile;
use Illuminate\Database\Eloquent\Builder;

/**
 * Profile options for the admin "assign to user" picker.
 *
 * The form bootstrap carries a first page only; typing in the picker calls
 * search(). The previous implementation was Profile::all()->sortBy('full_name'),
 * which loaded every column of every profile and sorted on a PHP accessor — on
 * every wizard load, for a list the user only ever picks one row from.
 */
class ProfileOptionService
{
    /** Rows per response. Also the cap on a search result. */
    public const PAGE = 100;

    /**
     * @param  int|null  $ensureId  a profile that must appear regardless of where
     *                              it falls alphabetically — the owner of the
     *                              record being edited. Without it the picker
     *                              cannot resolve its own selection to a name and
     *                              silently shows the placeholder instead.
     * @return array<int, array{id: int, name: string}>
     */
    public function firstPage(?int $ensureId = null): array
    {
        $page = $this->options($this->query()->limit(self::PAGE));

        if (! $ensureId || $this->contains($page, $ensureId)) {
            return $page;
        }

        $owner = Profile::query()
            ->select(['id', 'firstname', 'lastname', 'companyname', 'is_company'])
            ->find($ensureId);

        if (! $owner) {
            return $page;
        }

        array_unshift($page, ['id' => (int) $owner->id, 'name' => $owner->full_name]);

        return $page;
    }

    /** @param array<int, array{id: int, name: string}> $options */
    protected function contains(array $options, int $id): bool
    {
        foreach ($options as $option) {
            if ($option['id'] === $id) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, array{id: int, name: string}> */
    public function search(?string $q): array
    {
        $query = $this->query();

        if ($q !== null && $q !== '') {
            // Bound, never interpolated. The request caps length so % and _
            // cannot force an unbounded scan.
            $query->whereRaw(
                "LOWER(CONCAT_WS(' ', firstname, lastname, companyname)) LIKE ?",
                ['%'.strtolower($q).'%'],
            );
        }

        return $this->options($query->limit(self::PAGE));
    }

    protected function query(): Builder
    {
        return Profile::query()
            ->select(['id', 'firstname', 'lastname', 'companyname', 'is_company'])
            ->orderByRaw("CONCAT_WS(' ', firstname, lastname)");
    }

    /** @return array<int, array{id: int, name: string}> */
    protected function options(Builder $query): array
    {
        return $query->get()
            ->map(fn (Profile $p) => ['id' => (int) $p->id, 'name' => $p->full_name])
            ->values()
            ->all();
    }
}
