<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reporting\ReportImport;
use App\Support\Aggregators;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** Admin > Settings > Aggregators: add (from a sample of its Excel report), rename, remap, remove. */
class AggregatorSettingsController extends Controller
{
    /** Step 1: read the column names of the sample, so each report field can be matched to one. */
    public function sample(Request $request)
    {
        $data = $request->validate([
            'slug' => ['nullable', 'string'],
            'name' => ['required_without:slug', 'nullable', 'string', 'max:40'],
            'sample' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        // With a slug this changes the columns of an aggregator that exists.
        $slug = $data['slug'] ?? null;
        $name = $slug ? (Aggregators::all()[$slug] ?? abort(404)) : trim($data['name']);
        if (! $slug && $this->taken($name)) {
            return $this->back()->withErrors(__('An aggregator with this name already exists.'));
        }

        try {
            $sheet = IOFactory::load($request->file('sample')->getRealPath())->getSheet(0);
            $headers = $sheet->rangeToArray('A1:'.$sheet->getHighestColumn().'1', null, false, false)[0];
        } catch (\Throwable $e) {
            return $this->back()->withErrors(error_message($e));
        }
        $headers = array_values(array_unique(array_filter(array_map(fn ($h) => trim((string) $h), $headers))));
        if (! $headers) {
            return $this->back()->withErrors(__('The first row of the sample has no column names.'));
        }

        return $this->back()->with('aggregator_sample', compact('slug', 'name', 'headers'));
    }

    /** Step 2: save the matching. */
    public function store(Request $request)
    {
        $rules = ['slug' => ['nullable', 'string'], 'name' => ['required', 'string', 'max:40'], 'columns' => ['required', 'array']];
        foreach (Aggregators::FIELDS as $field => $required) {
            $rules['columns.'.$field] = [$required ? 'required' : 'nullable', 'string', 'max:100', 'distinct'];
        }
        $data = $request->validate($rules);
        $columns = array_filter(array_intersect_key($data['columns'], Aggregators::FIELDS));
        $list = Aggregators::list();

        if ($slug = $data['slug'] ?? null) {
            abort_unless(isset($list[$slug]), 404);
            $list[$slug]['columns'] = $columns;
        } else {
            $name = trim($data['name']);
            abort_if($this->taken($name), 422);
            $base = Str::slug($name) ?: 'aggregator';
            // Stored reports keep their slug, so a renamed or built-in slug is never handed out again.
            for ($slug = $base, $i = 2; isset($list[$slug]) || in_array($slug, Aggregators::READERS, true); $i++) {
                $slug = $base.'-'.$i;
            }
            $list[$slug] = ['name' => $name, 'columns' => $columns];
        }

        Aggregators::save($list);
        Log::info('Aggregator saved: '.$slug.' by admin '.auth()->id());

        return $this->back()->with('status', __('Aggregator saved.'));
    }

    public function rename(Request $request, string $slug)
    {
        $name = trim($request->validate(['name' => ['required', 'string', 'max:40']])['name']);
        $list = Aggregators::list();
        abort_unless(isset($list[$slug]), 404);
        if ($this->taken($name, $slug)) {
            return $this->back()->withErrors(__('An aggregator with this name already exists.'));
        }

        DB::transaction(function () use (&$list, $slug, $name) {
            // Releases remember the name, so they follow it.
            DB::table('releases')->where('aggregator', $list[$slug]['name'])->update(['aggregator' => $name]);
            $list[$slug]['name'] = $name;
            Aggregators::save($list);
        });
        Log::info('Aggregator renamed: '.$slug.' by admin '.auth()->id());

        return $this->back()->with('status', __('Aggregator saved.'));
    }

    public function destroy(string $slug)
    {
        $list = Aggregators::list();
        abort_unless(isset($list[$slug]), 404);

        if (ReportImport::where('source', $slug)->exists()
            || DB::table('releases')->where('aggregator', $list[$slug]['name'])->exists()) {
            return $this->back()->withErrors(__('Reports or releases use this aggregator, so it cannot be removed.'));
        }

        unset($list[$slug]);
        Aggregators::save($list);
        Log::info('Aggregator removed: '.$slug.' by admin '.auth()->id());

        return $this->back()->with('status', __('Aggregator removed.'));
    }

    private function taken(string $name, ?string $except = null): bool
    {
        return collect(Aggregators::all())->except($except ? [$except] : [])
            ->contains(fn ($other) => mb_strtolower($other) === mb_strtolower($name));
    }

    private function back()
    {
        return redirect()->to(route('admin.settings.index').'#aggregators');
    }
}
