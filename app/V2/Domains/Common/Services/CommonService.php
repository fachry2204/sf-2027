<?php

namespace App\V2\Domains\Common\Services;

use Symfony\Component\Intl\Languages;

use App\Enums\SongwriterRole;
use App\V2\Domains\Common\Models\Genre;
use App\V2\Domains\Common\Models\Subgenre;
use App\V2\Domains\Common\Models\Version;
use App\V2\Domains\Common\Models\ContributorRole;
use App\V2\Domains\Common\Models\ProductionRole;

class CommonService
{
    public function get_genre($current = null)
    {
        $genres = Genre::where(function ($q) use ($current) {
            $q->where('is_active', true);
            if ($current) {
                $q->orWhere('id', $current);
            }
        })->orderBy('name')->get()
            ->map(fn($g) => ['id' => $g->id, 'name' => $g->name, 'legacy' => !$g->is_active]);

        return $genres;
    }

    public function get_subgenre($genre, $current = null)
    {
        $subgenres = Subgenre::where(function ($q) use ($genre, $current) {
            $q->where('genreid', $genre);
            $q->where('is_active', true);
            if ($current) {
                $q->orWhere('id', $current);
            }
        })->orderBy('name')->get()
            ->map(fn($g) => ['id' => $g->id, 'name' => $g->name, 'legacy' => !$g->is_active]);

        return $subgenres;
    }

    public function get_versions($current = null)
    {
        $versions = Version::where(function ($q) use ($current) {
            $q->where('is_active', true);
            if ($current) {
                $q->orWhere('id', $current);
            }
        })->orderBy('name')->get()
            ->map(fn($g) => ['id' => $g->id, 'name' => $g->name, 'legacy' => !$g->is_active]);

        return $versions;
    }

    public function get_contributor_roles($current = null)
    {
        $contributor_roles = ContributorRole::where(function ($q) use ($current) {
            $q->where('is_active', true);
            if ($current) {
                $q->orWhere('id', $current);
            }
        })->orderBy('name')->get()
            ->map(fn($g) => ['id' => $g->id, 'name' => $g->name, 'legacy' => !$g->is_active]);

        return $contributor_roles;
    }

    public function get_production_roles($current = null)
    {
        $production_roles = ProductionRole::where(function ($q) use ($current) {
            $q->where('is_active', true);
            if ($current) {
                $q->orWhere('id', $current);
            }
        })->orderBy('name')->get()
            ->map(fn($g) => ['id' => $g->id, 'name' => $g->name, 'legacy' => !$g->is_active]);

        return $production_roles;
    }

    public function get_songwriter_roles()
    {
        // One source with v1: labels come from the enum (resources/lang/*/songwriter.php).
        return collect(SongwriterRole::options())
            ->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'legacy' => false])
            ->values()
            ->all();
    }

    public function get_languages()
    {
        $collection = collect(Languages::getNames());
        return $collection->map(fn($language, $code) => ['code' => $code, 'name' => $language])->values()->toArray();
    }
}