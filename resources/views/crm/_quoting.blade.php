{{-- The "replying to" bar above a composer; filled by any .cs-rep button in #cs-msgs. --}}
<div class="cs-quoting" id="cs-quoting" hidden>
    <span></span>
    <button type="button" class="cs-rep" aria-label="{{ __('Cancel reply') }}">&times;</button>
    <input type="hidden" name="reply_to" disabled>
</div>
@once
@push('script')
<script>
(function () {
    const bar = document.getElementById('cs-quoting'), box = document.getElementById('cs-msgs');
    if (!bar || !box) return;
    const input = bar.querySelector('input'), text = bar.querySelector('span');
    const clear = () => { bar.hidden = true; input.disabled = true; input.value = ''; };
    box.addEventListener('click', (e) => {
        const b = e.target.closest('[data-reply]');
        if (!b) return;
        input.value = b.dataset.reply;
        input.disabled = false;
        text.textContent = b.dataset.quote;
        bar.hidden = false;
        bar.closest('form').querySelector('textarea').focus();
    });
    bar.querySelector('button').addEventListener('click', clear);
    bar.closest('form').addEventListener('cs:sent', clear);
})();
</script>
@endpush
@endonce
