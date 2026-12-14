@extends('layouts.app')
@section('title')
{{ __('CRM settings') }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ __('CRM settings') }}</h1>
            <p>{{ __('Business hours, AI replies, rating question and quick replies.') }}</p>
        </div>
    </div>
    @if (session('status'))<p class="cs-msg ok" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="cs-msg err" role="alert">{{ $errors->first() }}</p>@endif
    <section class="cs-tile">
        <form class="cs-tpl" method="POST" action="{{ route('crm.settings.hours') }}">
            @csrf @method('PUT')
            <h2>{{ __('Business hours (WIB)') }}</h2>
            <label class="cs-opt"><input type="checkbox" class="ds-switch" name="hours_on" value="1" @checked($settings['hours_on'])> {{ __('Send an automatic reply outside business hours') }}</label>
            <div class="cs-filter">
                @foreach ([1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')] as $n => $day)
                    <label class="cs-opt"><input type="checkbox" class="ds-switch" name="days[]" value="{{ $n }}" @checked(in_array($n, $settings['days']))> {{ $day }}</label>
                @endforeach
            </div>
            <div class="cs-filter">
                <label class="cs-opt">{{ __('Opens') }} <input type="time" name="open" value="{{ $settings['open'] }}" required></label>
                <label class="cs-opt">{{ __('Closes') }} <input type="time" name="close" value="{{ $settings['close'] }}" required></label>
            </div>
            <textarea name="away" rows="2" maxlength="1000" required aria-label="{{ __('Automatic reply') }}">{{ $settings['away'] }}</textarea>
            <label class="cs-opt"><input type="checkbox" class="ds-switch" name="rating_on" value="1" @checked($settings['rating_on'])> {{ __('Ask for a rating when a chat is resolved') }}</label>
            <textarea name="rating" rows="2" maxlength="1000" required aria-label="{{ __('Rating question') }}">{{ $settings['rating'] }}</textarea>
            <button type="submit" class="cs-link">{{ __('Save') }}</button>
        </form>
    </section>
    <section class="cs-tile">
        <form class="cs-tpl" method="POST" action="{{ route('crm.settings.ai') }}">
            @csrf @method('PUT')
            <h2>{{ __('AI replies') }}</h2>
            @unless ($hasKey)<p class="cs-msg err">{{ __('No Gemini API key yet. An admin fills it in below.') }}</p>@endunless
            <label>{{ __('Mode') }}<select name="ai_mode">
                @foreach (['off' => __('Off'), 'draft' => __('Only when staff assign a chat to AI'), 'auto' => __('Automatic: AI answers, unsure chats go to staff')] as $key => $label)
                    <option value="{{ $key }}" @selected(old('ai_mode', $settings['ai_mode']) === $key)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>{{ __('Instructions for the AI') }}<textarea name="ai_instructions" rows="3" maxlength="2000" required>{{ old('ai_instructions', $settings['ai_instructions']) }}</textarea></label>
            <label>{{ __('Knowledge for the AI') }}<textarea name="ai_knowledge" rows="8" maxlength="20000" placeholder="{{ __('Example: review takes three working days.') }}">{{ old('ai_knowledge', $settings['ai_knowledge']) }}</textarea></label>
            <p>{{ __('Also read by the AI: knowledge base articles marked for it (:n).', ['n' => $aiArticles->count()]) }} <a href="{{ route('crm.articles.index') }}">{{ __('Knowledge base') }}</a></p>
            @if ($aiArticles->isNotEmpty())<p>{{ $aiArticles->implode(' · ') }}</p>@endif
            <p>{{ __('Chat messages are sent to Google Gemini. Do not put secrets in the knowledge text.') }}</p>
            <button type="submit" class="cs-link">{{ __('Save') }}</button>
        </form>
        @can('manage-settings')
            {{-- Same key as the article writer: only people who may change platform settings see it. --}}
            <form class="cs-tpl" method="POST" action="{{ route('admin.articles.key') }}">
                @csrf
                <h2>{{ __('Gemini API key') }}</h2>
                <label>{{ __('API key') }}<input type="password" name="gemini_key" autocomplete="new-password" placeholder="{{ $hasKey ? __('Tersimpan. Kosongkan bila tidak diganti.') : __('Tempel API key dari Google AI Studio') }}"></label>
                <label>{{ __('Model (kosongkan agar dideteksi otomatis)') }}<input type="text" name="gemini_model" value="{{ app(\App\Services\GeminiService::class)->model() }}" placeholder="{{ __('Otomatis') }}"></label>
                <button type="submit" class="cs-link">{{ __('Save') }}</button>
            </form>
        @endcan
    </section>
    <div class="cs-top">
        <h2 class="cs-h2">{{ __('Quick replies') }}</h2>
        <button type="button" class="cs-link" data-bs-toggle="modal" data-bs-target="#cs-reply" data-mode="add">{{ __('Add new') }}</button>
    </div>
    <section class="cs-tile cs-scroll">
        <table class="cs-tbl">
            <thead><tr><th>{{ __('Title') }}</th><th>{{ __('Message') }}</th><th>{{ __('Actions') }}</th></tr></thead>
            <tbody>
                @forelse ($templates as $t)
                    <tr>
                        <td><b>{{ $t->label }}</b></td>
                        <td>{{ Str::limit($t->body, 90) }}</td>
                        <td>
                            <div class="cs-acts">
                                @foreach (['view' => __('View'), 'edit' => __('Edit')] as $mode => $text)
                                    <button type="button" class="cs-link" data-bs-toggle="modal" data-bs-target="#cs-reply" data-mode="{{ $mode }}" data-url="{{ route('crm.templates.update', $t) }}" data-label="{{ $t->label }}" data-body="{{ $t->body }}">{{ $text }}</button>
                                @endforeach
                                <form method="POST" action="{{ route('crm.templates.destroy', $t) }}" onsubmit="return confirm(@js(__('Delete this quick reply?')))">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="cs-del">{{ __('Delete') }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3">{{ __('Nothing yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="modal fade" id="cs-reply" tabindex="-1" aria-labelledby="cs-reply-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content cs-tile">
                <form class="cs-tpl" method="POST" action="{{ route('crm.templates.store') }}" data-store="{{ route('crm.templates.store') }}">
                    @csrf
                    <input type="hidden" name="_method" value="PUT" disabled>
                    <h2 id="cs-reply-title" data-add="{{ __('New quick reply') }}" data-view="{{ __('Quick reply') }}" data-edit="{{ __('Edit quick reply') }}">{{ __('New quick reply') }}</h2>
                    <input name="label" maxlength="80" required aria-label="{{ __('Title') }}" placeholder="{{ __('Title') }}">
                    <textarea name="body" rows="7" maxlength="4000" required aria-label="{{ __('Message') }}" placeholder="{{ __('Message') }}"></textarea>
                    <div class="cs-acts">
                        <button type="submit" class="cs-link">{{ __('Save') }}</button>
                        <button type="button" class="cs-link" data-bs-dismiss="modal">{{ __('Close') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush

@push('script')
<script>
// The popup lives directly under <body>, above Bootstrap's backdrop; .cs keeps its styles.
const layer = document.createElement('div');
layer.className = 'cs';
layer.append(document.getElementById('cs-reply'));
document.body.append(layer);
document.getElementById('cs-reply').addEventListener('show.bs.modal', (e) => {
    const b = e.relatedTarget, form = e.target.querySelector('form'), title = form.querySelector('h2'), mode = b.dataset.mode;
    form.action = b.dataset.url || form.dataset.store;
    form._method.disabled = mode === 'add';
    title.textContent = title.dataset[mode];
    for (const name of ['label', 'body']) {
        const field = form.elements[name];
        field.value = b.dataset[name] || '';
        field.readOnly = mode === 'view';
    }
    form.querySelector('[type=submit]').hidden = mode === 'view';
});
</script>
@endpush
