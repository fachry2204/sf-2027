@extends('layouts.app')
@section('title')
{{ __('Knowledge base') }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ __('Knowledge base') }}</h1>
            <p>{{ __('Answers staff can drop into a chat. The AI reads the ones switched on for it.') }}</p>
        </div>
        <form class="cs-find" method="GET" action="{{ route('crm.articles.index') }}" role="search">
            <span class="material-icons-outlined" aria-hidden="true">search</span>
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Search') }}" aria-label="{{ __('Search') }}">
        </form>
    </div>
    @if (session('status'))<p class="cs-msg ok" role="status">{{ session('status') }}</p>@endif
    @if ($note = \Illuminate\Support\Facades\Cache::pull('crm.knowledge.'.current_user()->id))<p class="cs-msg ok" role="status">{{ $note }}</p>@endif
    @if ($errors->any())<p class="cs-msg err" role="alert">{{ $errors->first() }}</p>@endif
    <div class="cs-two">
        <section class="cs-tile">
            <form class="cs-tpl" method="POST" action="{{ route('crm.articles.generate') }}">
                @csrf
                <h2>{{ __('Generate with AI') }}</h2>
                <p class="cs-none">{{ __('Drafts topics about SoundFresh from the public page.') }}</p>
                <label class="cs-opt"><input type="checkbox" class="ds-switch" name="ai_allowed" value="1"> {{ __('AI may use the results right away') }}</label>
                <button type="submit" class="cs-link">{{ __('Generate knowledge') }}</button>
            </form>
        </section>
        <section class="cs-tile">
            <form class="cs-tpl" method="POST" action="{{ route('crm.articles.upload') }}" enctype="multipart/form-data">
                @csrf
                <h2>{{ __('Upload a file') }}</h2>
                <p class="cs-none">{{ __('PDF or Word (.docx), up to 5 MB. A PDF is sent to Gemini to be read.') }}</p>
                <input type="file" name="file" accept=".pdf,.docx" required aria-label="{{ __('Upload a file') }}">
                <button type="submit" class="cs-link">{{ __('Upload') }}</button>
            </form>
        </section>
        @foreach ($articles->prepend(null) as $a)
            <section class="cs-tile">
                <form class="cs-tpl" method="POST" action="{{ $a ? route('crm.articles.update', $a) : route('crm.articles.store') }}">
                    @csrf
                    @if ($a)
                        @method('PUT')
                    @else
                        <h2>{{ __('New article') }}</h2>
                    @endif
                    <input name="title" value="{{ $a?->title }}" maxlength="150" required aria-label="{{ __('Title') }}" placeholder="{{ __('Title') }}">
                    <select name="category" aria-label="{{ __('Category') }}"><option value="">{{ __('Not set') }}</option>@foreach (\App\Models\Cs\Conversation::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected($a?->category === $key)>{{ __($label) }}</option>@endforeach</select>
                    <textarea name="body" rows="4" maxlength="4000" required aria-label="{{ __('Answer') }}" placeholder="{{ __('Answer') }}">{{ $a?->body }}</textarea>
                    <label class="cs-opt"><input type="checkbox" class="ds-switch" name="ai_allowed" value="1" @checked($a?->ai_allowed) @if ($a) data-ai-url="{{ route('crm.articles.ai', $a) }}" @endif> {{ __('AI may use this') }} <small role="status"></small></label>
                    <button type="submit" class="cs-link">{{ __('Save') }}</button>
                </form>
                @if ($a)
                    <form method="POST" action="{{ route('crm.articles.destroy', $a) }}" onsubmit="return confirm(@js(__('Delete this article?')))">
                        @csrf @method('DELETE')
                        <button type="submit" class="cs-del">{{ __('Delete') }}</button>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush

@push('script')
<script>
document.querySelectorAll('[data-ai-url]').forEach((box) => box.addEventListener('change', async () => {
    const note = box.parentElement.querySelector('small');
    note.textContent = '';
    box.disabled = true;
    try {
        const res = await fetch(box.dataset.aiUrl, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ ai_allowed: box.checked }),
        });
        if (!res.ok) throw new Error(res.status);
        note.textContent = @json(__('Saved'));
    } catch (err) {
        box.checked = !box.checked;
        note.textContent = @json(__('Not saved. Try again.'));
    }
    box.disabled = false;
}));
</script>
@endpush
