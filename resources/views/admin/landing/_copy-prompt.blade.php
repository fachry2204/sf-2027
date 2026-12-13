{{-- Copy a prompt and open the Gemini app, for when the API cannot be used. A button is a plain link with data-prompt and data-from. --}}
@once
@push('scripts')
<script>
    document.querySelectorAll('a[data-prompt]').forEach(link => link.addEventListener('click', () => {
        const form = link.closest('.panel') || document;
        // __NAME__ in the template takes the current value of the field called "name".
        const text = link.dataset.prompt.replace(/__([A-Z]+)__/g, (all, name) => form.querySelector('[name=' + name.toLowerCase() + ']')?.value.trim() || link.dataset.empty || '');
        const note = document.getElementById(link.dataset.note), box = document.getElementById(link.dataset.box);
        const failed = () => { box.hidden = false; box.value = text; box.select(); note.textContent = note.dataset.fail; };
        if (! navigator.clipboard) return failed();
        navigator.clipboard.writeText(text).then(() => { box.hidden = true; note.textContent = note.dataset.ok; }, failed);
    }));
</script>
@endpush
@endonce
<div class="copy-prompt">
    <a class="btn" href="https://gemini.google.com/app" target="_blank" rel="noopener" data-prompt="{{ $prompt }}" data-empty="{{ $empty ?? '' }}" data-note="{{ $id }}-note" data-box="{{ $id }}-box">{{ $label }}</a>
    <small id="{{ $id }}-note" role="status" data-ok="{{ __('Prompt tersalin. Tempel di Gemini (Ctrl+V), lalu tekan kirim.') }}" data-fail="{{ __('Tidak bisa menyalin otomatis. Salin teks di bawah ini.') }}"></small>
    <textarea id="{{ $id }}-box" rows="5" readonly hidden aria-label="{{ __('Teks prompt') }}"></textarea>
</div>
