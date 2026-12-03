{{-- Informational banner about the new publishing system. Dismissed state is
     remembered per-browser via localStorage so the notice does not nag after the
     customer closes it once. Shared by the dashboard and the publishing index. --}}
<div class="alert alert-info d-flex flex-column gap-3 rounded-4 shadow-sm mb-4"
     id="publishing-migration-banner" role="alert">
    <div class="d-flex gap-3">
        <span class="material-icons-outlined">new_releases</span>
        <div>
            <strong class="d-block">{{ __('Publishing is now more powerful') }}</strong>
            <span class="small mb-0">
                {{ __('Publishing now includes many new features — you can reuse an existing split sheet across requests, and create a request based on a split sheet created by another user.') }}
            </span>
            <span class="small fw-semibold d-block mt-2">
                {{ __('If you have submitted previously, you might need to update your request.') }}
            </span>
        </div>
        <button type="button" class="btn-close" data-dismiss-banner aria-label="{{ __('Close') }}"></button>
    </div>
    <div class="d-flex justify-content-end">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-dismiss-forever>{{ __('Do not show again') }}</button>
    </div>
</div>

@push('script')
    <script>
        (function () {
            var KEY = 'publishing-migration-banner-dismissed';
            var banner = document.getElementById('publishing-migration-banner');
            if (!banner) {
                return;
            }
            if (localStorage.getItem(KEY)) {
                banner.remove();
                return;
            }
            var close = banner.querySelector('[data-dismiss-banner]');
            if (close) {
                close.addEventListener('click', function () {
                    // The X only hides it for this page view; it does not persist.
                    banner.remove();
                });
            }
            var forever = banner.querySelector('[data-dismiss-forever]');
            if (forever) {
                forever.addEventListener('click', function () {
                    localStorage.setItem(KEY, '1');
                    banner.remove();
                });
            }
        })();
    </script>
@endpush