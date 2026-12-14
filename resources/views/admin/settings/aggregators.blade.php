@php
    $labels = [
        'reporting_month' => __('Reporting Month'), 'sales_month' => __('Sales Month'), 'platform' => __('Platform'),
        'region' => __('Country / Region'), 'artist_name' => __('Artist Name'), 'track_title' => __('Track Title'),
        'upc' => 'UPC', 'isrc' => 'ISRC', 'quantity' => __('Quantity'), 'net_revenue' => __('Net Revenue'),
        'release_title' => __('Release Title'), 'label_name' => __('Label Name'), 'sales_type' => __('Sales type'),
        'currency_code' => __('Currency'),
    ];
    $sample = session('aggregator_sample') ?? (old('headers') ? ['slug' => old('slug'), 'name' => old('name'), 'headers' => json_decode(old('headers'), true)] : null);
    $current = $sample && $sample['slug'] ? (\App\Support\Aggregators::list()[$sample['slug']]['columns'] ?? []) : [];
@endphp
<section class="an-pane" data-pane="aggregators">
    <div class="an-sec">
        <div class="an-bar"><div><h2>{{ __('Aggregators') }}</h2><small>{{ __('Used when uploading reports and when choosing where a release is distributed.') }}</small></div></div>
        <ul class="list-group mb-3">
            @foreach (\App\Support\Aggregators::list() as $slug => $aggregator)
                <li class="list-group-item">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <form method="POST" action="{{ route('admin.settings.aggregators.rename', $slug) }}" class="d-flex gap-2 m-0 flex-grow-1">
                            @csrf @method('PUT')
                            <input type="text" name="name" value="{{ $aggregator['name'] }}" maxlength="40" required class="form-control" aria-label="{{ __('Aggregator name') }}">
                            <button class="an-btn" type="submit">{{ __('Save name') }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.settings.aggregators.destroy', $slug) }}" class="m-0"
                              onsubmit="return confirm(@js(__('Remove this aggregator?')))">
                            @csrf @method('DELETE')
                            <button class="an-btn" type="submit">{{ __('Delete') }}</button>
                        </form>
                    </div>
                    @if (isset($aggregator['columns']))
                        <details class="mt-2">
                            <summary class="small">{{ __('Change report columns') }}</summary>
                            <form method="POST" action="{{ route('admin.settings.aggregators.sample') }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 mt-2">
                                @csrf
                                <input type="hidden" name="slug" value="{{ $slug }}">
                                <input type="file" name="sample" accept=".xlsx,.xls" required class="form-control w-auto" aria-label="{{ __('Sample Excel report') }}">
                                <button class="an-btn" type="submit">{{ __('Read columns') }}</button>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>

        @if ($sample)
            <form method="POST" action="{{ route('admin.settings.aggregators.store') }}">
                @csrf
                <input type="hidden" name="slug" value="{{ $sample['slug'] }}">
                <input type="hidden" name="name" value="{{ $sample['name'] }}">
                <input type="hidden" name="headers" value="{{ json_encode($sample['headers']) }}">
                <p>{{ __('Match each field with a column in the sample of :name.', ['name' => $sample['name']]) }}</p>
                <div class="an-fields sf-set-grid">
                    @foreach (\App\Support\Aggregators::FIELDS as $field => $required)
                        @php
                            $guess = old("columns.$field") ?? $current[$field] ?? collect($sample['headers'])->first(fn ($h) =>
                                in_array(\Illuminate\Support\Str::slug($h, '_'), [$field, \Illuminate\Support\Str::slug($labels[$field], '_')], true));
                        @endphp
                        <label>{{ $labels[$field] }}{{ $required ? ' *' : '' }}
                            <select name="columns[{{ $field }}]" class="form-select" @required($required)>
                                <option value="">{{ $required ? __('Choose a column') : __('Not in the file') }}</option>
                                @foreach ($sample['headers'] as $header)
                                    <option value="{{ $header }}" @selected($guess === $header)>{{ $header }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
                <div class="sf-set-foot"><span></span><button class="an-btn is-main" type="submit">{{ __('Save aggregator') }}</button></div>
            </form>
        @else
            <form method="POST" action="{{ route('admin.settings.aggregators.sample') }}" enctype="multipart/form-data">
                @csrf
                <div class="an-fields sf-set-grid">
                    <label>{{ __('Aggregator name') }}<input type="text" name="name" maxlength="40" required value="{{ old('name') }}"></label>
                    <label>{{ __('Sample Excel report') }}<input type="file" name="sample" accept=".xlsx,.xls" required>
                        <small>{{ __('Only the first row is read, to list the column names. The file is not kept.') }}</small></label>
                </div>
                <div class="sf-set-foot"><span></span><button class="an-btn is-main" type="submit">{{ __('Read columns') }}</button></div>
            </form>
        @endif
    </div>
</section>
