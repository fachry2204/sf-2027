<!--start header-->
<header class="top-header">
    <nav class="navbar navbar-expand align-items-center gap-4">
        <div class="btn-toggle">
            <a href="javascript:;"><i class="material-icons-outlined">menu</i></a>
        </div>
        <div class="topbar-spacer">
            @can('admin')
                @if(\App\Support\Workspace::current()['mode'] === 'admin')
                @can('view-releases')
                    <form class="sf-search" role="search" action="{{ route('v2.admin.release.index') }}" method="GET"
                        data-suggest="{{ route('admin.releases.get_data', 'all') }}"
                        data-open="{{ auth()->user()->can('view-releases-all') ? route('v2.admin.release.show', ':id') : '' }}"
                        data-empty="{{ __('No matching releases') }}" data-all="{{ __('See all results') }}">
                        <input type="search" name="q" autocomplete="off" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="sf-suggest" value="{{ request()->routeIs('v2.admin.release.index') ? request()->query('q') : '' }}" placeholder="{{ __('Search releases…') }}" aria-label="{{ __('Search releases') }}">
                        <button type="submit" aria-label="{{ __('Search releases') }}"><span class="material-icons-outlined" aria-hidden="true">search</span></button>
                    <ul id="sf-suggest" class="sf-suggest" role="listbox" hidden></ul>
                    </form>
                @endcan
                @endif
            @endcan
        </div>
        <ul class="navbar-nav gap-1 nav-right-links align-items-center">
            @if(env('FAQS_URL'))
                <li class="nav-item"><a class="nav-link sf-help" href="{{ env('FAQS_URL') }}" target="_blank" rel="noopener" title="{{ __('Help') }}" aria-label="{{ __('Help') }}"><i class="material-icons-outlined" aria-hidden="true">help_outline</i></a></li>
            @endif
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle dropdown-toggle-nocaret position-relative" data-bs-auto-close="outside" data-bs-toggle="dropdown" href="javascript:;">
                    <i class="material-icons-outlined">notifications</i>
                    @if(current_user()->unreadNotifications->count() > 0)
                        <span class="badge-notify">{{ current_user()->unreadNotifications->count() }}</span>
                    @endif
                </a>
                <div class="dropdown-menu dropdown-notify dropdown-menu-end shadow">
                    <div class="px-3 py-1 d-flex align-items-center border-bottom">
                        <h5 class="notiy-title mb-0">{{ __('Notifications') }}</h5>
                        <button type="button" id="markall" class="ms-auto btn btn-secondary dropdown-toggle dropdown-toggle-nocaret option" type="button">
                            <span class="material-icons-outlined">done_all</span>
                        </button>
                    </div>
                    <div class="notify-list" style="height: fit-content; max-height: 390px;">
                        @if(current_user()->unreadNotifications->count() > 0)
                            @foreach(current_user()->unreadNotifications->take(10) as $notification)

                            @php
                                $link   = isset($notification->data['route']) ? route($notification->data['route']['name'], $notification->data['route']['id'] ?? []) : '#';
                                if (isset($notification->data['route']) &&  isset($notification->data['route']['image'])) {
                                    $image  = isset($notification->data['route']) ? route('file.access', $notification->data['route']['image']) : '';
                                }
                                else {
                                    $image = "";
                                }
                            @endphp

                                <a class="dropdown-item border-bottom py-2" href="{{ $link }}" data-id="{{ $notification->id }}">
                                    <div class="d-flex align-items-start gap-3">
                                        @if($image)
                                            <div class="">
                                                <img src="{{ $image }}" class="rounded-circle" style="object-fit: cover;" width="50" height="50" alt="{{ __('Notification') }}" onerror="this.onerror=null;this.src='{{ URL::asset('build/images/album-placeholder.webp') }}';">
                                            </div>
                                        @endif
                                        <div class="">
                                            <h5 class="notify-title fw-bold" style="white-space: normal;">{{ $notification->data['subject'] }}</h5>
                                            <p class="mb-0 notify-desc text-wrap">{{ $notification->data['message'] }}</p>
                                            <p class="mb-0 notify-time">{{ $notification->created_at->diffForHumans() }}</p>
                                        </div>
                                        <div class="notify-close position-absolute end-0 me-3">
                                            <i class="material-icons-outlined fs-6" data-id="{{ $notification->id }}">close</i>
                                        </div>
                                    </div>
                                </a>
                            @endforeach
                        @endif
                        <div id="no-notification">
                            <a class="dropdown-item border-bottom py-2" href="javascript:;">
                                <h5 class="notify-title text-center">{{ __('No new notifications') }}</h5>
                            </a>
                        </div>
                    </div>
                    <a href="{{ route('notifications.index') }}" class="p-3 d-flex align-items-center justify-content-center">
                        <h5 class="notiy-title mb-0">{{ __('All Notifications') }}</h5>
                    </a>
                </div>
                
            </li>
            @include('layouts.locale-toggle')
            <li class="nav-item">
                <button type="button" id="mode-switcher" class="nav-link theme-switcher" title="{{ __('Gunakan tema terang') }}" aria-label="{{ __('Gunakan tema terang') }}" aria-pressed="false">
                    <i class="material-icons-outlined" aria-hidden="true">dark_mode</i>
                </button>
            </li>
            @php
                $role = Gate::check('admin') ? current_user()->roles->first()?->name : (current_user()->profile?->is_company ? __('Company') : __('Individual'));
            @endphp
            <li class="nav-item">
                <a class="nav-link topbar-profile" href="{{ route('profile') }}" title="{{ __('My Profile') }}">
                    <span class="topbar-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(current_user()->full_name, 0, 1)) }}</span>
                    <span class="topbar-who"><strong>{{ current_user()->full_name }}</strong><small>{{ $role }}</small></span>
                </a>
            </li>
            <li class="nav-item"><form action="{{ route('logout') }}" method="POST" class="topbar-logout">@csrf<button type="submit" class="nav-link" title="{{ __('Logout') }}"><i class="material-icons-outlined">logout</i><span>{{ __('Logout') }}</span></button></form></li>
        </ul>

    </nav>
    @if(session()->has('impersonate'))
        <div class="impersonation-banner" role="status">
            <form id="stop-impersonate-form" class="d-none" action="{{ route('admin.impersonate.stop') }}" method="POST">
                @csrf
            </form>
            <div class="impersonation-banner__message">
                <span class="material-icons-outlined" aria-hidden="true">visibility</span>
                <span>{{ __('You are viewing Soundfresh as') }} <strong>{{ session()->get('impersonate_name') }}</strong>.</span>
            </div>
            <button type="submit" form="stop-impersonate-form" class="btn impersonation-banner__stop">
                <span class="material-icons-outlined">undo</span> {{ __('Stop impersonating') }}
            </button>
        </div>
    @endif
</header>
<!--end top header-->
@push('css')<style>.top-header{background:#0a0a0a!important;border-bottom:1px solid #313d4b}.top-header .navbar{display:flex!important;height:64px!important;min-height:64px;padding:0 30px;gap:18px!important}.top-header .btn-toggle{flex:0 0 auto}.topbar-workspace{display:flex!important;flex:1 1 auto;min-width:0;align-items:center;gap:10px;color:#dbe7f4}.topbar-workspace>span{display:grid;place-items:center;flex:0 0 35px;width:35px;height:35px;border-radius:9px;background:#33251f;color:#ff9629}.topbar-workspace strong{display:block;font-size:13px;line-height:16px}.topbar-workspace small{display:block;color:#8fa6c1;font-size:11px;line-height:14px}.nav-right-links{display:flex!important;flex:0 0 auto;align-items:center!important;gap:10px!important;margin:0!important;white-space:nowrap}.topbar-profile{display:flex!important;align-items:center;gap:0;padding:4px!important;text-decoration:none}.topbar-avatar{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#ed3024;color:#fff;font-weight:800;font-size:13px}.topbar-profile-name{display:none!important}.topbar-logout button{display:flex!important;align-items:center;gap:6px;border:1px solid #45556b!important;border-radius:8px;color:#c9d7e8!important;padding:7px 10px!important;background:transparent;line-height:1}.topbar-logout button:hover{color:#fff!important;border-color:#ed3024!important;background:#3a2927}.topbar-logout span{font-size:12px;font-weight:700}.impersonation-spacer{height:48px}.impersonation-banner{position:fixed;top:64px;left:260px;right:0;z-index:9;display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:48px;padding:8px 30px;background:#522427;border-bottom:1px solid #a74b50;color:#ffe4e4}.toggled .impersonation-banner{left:70px}.impersonation-banner__message{display:flex;align-items:center;gap:9px;font-size:13px;font-weight:600}.impersonation-banner__message .material-icons-outlined{color:#ffb0a8;font-size:19px}.impersonation-banner__message strong{color:#fff}.impersonation-banner__stop{display:inline-flex;align-items:center;gap:6px;flex:0 0 auto;padding:6px 11px;border:1px solid #e27a70;border-radius:7px;background:#7a3034;color:#fff;font-size:12px;font-weight:800}.impersonation-banner__stop:hover{background:#93383d;color:#fff}.impersonation-banner__stop .material-icons-outlined{font-size:16px}@media(max-width:700px){.topbar-workspace{display:none!important}.top-header .navbar{padding:0 16px}.topbar-logout span{display:none}.impersonation-banner{left:0;padding:8px 16px}.impersonation-banner__message{font-size:12px}.impersonation-banner__message span:last-child{max-width:210px}.impersonation-banner__stop{padding:6px 8px;font-size:0}.impersonation-banner__stop .material-icons-outlined{font-size:17px}}</style>@endpush

@push('script')
    <script>
        // Live release suggestions, from the same endpoint (and permissions) as the release table.
        (function () {
            var statusNames = @json(array_map(fn ($status) => __($status[0]), config('release-status')));
            var form = document.querySelector('.sf-search[data-suggest]');
            if (!form) return;
            var input = form.querySelector('input'), list = form.querySelector('.sf-suggest');
            var timer, request, active = -1;

            function close() { list.hidden = true; list.replaceChildren(); active = -1; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); }
            function item(href, title, detail) {
                var li = document.createElement('li'), a = document.createElement('a'), strong = document.createElement('strong');
                li.setAttribute('role', 'option'); li.id = 'sf-option-' + list.children.length;
                a.href = href; a.tabIndex = -1; strong.textContent = title; a.append(strong);
                if (detail) { var small = document.createElement('small'); small.textContent = detail; a.append(small); }
                li.append(a); list.append(li);
            }
            function names(value) {
                if (typeof value === 'string') { try { value = JSON.parse(value); } catch (e) { return value; } }
                return [].concat(value || []).map(function (artist) { return typeof artist === 'string' ? artist : artist && artist.name; }).filter(Boolean).join(', ');
            }
            function results(term) { return form.action + '?q=' + encodeURIComponent(term); }

            async function search(term) {
                request?.abort();
                request = new AbortController();
                var query = new URLSearchParams({ 'search[value]': term, start: 0, length: 6, 'order[0][column]': 6, 'order[0][dir]': 'desc' });
                try {
                    var response = await fetch(form.dataset.suggest + '?' + query, { headers: { Accept: 'application/json' }, signal: request.signal });
                    if (!response.ok) return close();
                    var rows = (await response.json()).data || [];
                } catch (e) { return; }
                if (input.value.trim() !== term) return;
                close();
                rows.forEach(function (row) {
                    var title = row.title || '-';
                    item(form.dataset.open ? form.dataset.open.replace(':id', row.id) : results(title), title, [names(row.primaryartists), (row.fullname || '').trim(), row.type, statusNames[row.status] || row.status].filter(Boolean).join(' · '));
                });
                if (rows.length) item(results(term), form.dataset.all);
                else item(results(term), form.dataset.empty);
                list.hidden = false; input.setAttribute('aria-expanded', 'true');
            }

            input.addEventListener('input', function () {
                clearTimeout(timer);
                var term = input.value.trim();
                if (term.length < 2) { request?.abort(); return close(); }
                timer = setTimeout(function () { search(term); }, 250);
            });
            input.addEventListener('keydown', function (event) {
                var options = list.children;
                if (event.key === 'Escape') return close();
                if (list.hidden || !options.length) return;
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    active = (active + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
                    [].forEach.call(options, function (option, i) { option.setAttribute('aria-selected', i === active); });
                    input.setAttribute('aria-activedescendant', options[active].id);
                    options[active].scrollIntoView({ block: 'nearest' });
                } else if (event.key === 'Enter' && active >= 0) {
                    event.preventDefault();
                    options[active].querySelector('a').click();
                }
            });
            document.addEventListener('click', function (event) { if (!form.contains(event.target)) close(); });
        })();

        var notifications = {{ current_user()->unreadNotifications->count() }};
        $(document).ready(function() {
            notifyListCheck();
            $('.notify-close').click(async function(event) {
                var id = $(event.target).data('id');
                var url = "{{ route('notifications.mark_read', ':id') }}";
                url = url.replace(':id', id);
                fetch(url).then(res => res.json());

                event.preventDefault();
                notifications--;
                $(this).parents('.dropdown-item').remove();
                notifyListCheck();
            });

            // Opening a notification reads it. keepalive lets the request finish while the browser navigates.
            $('.notify-list').on('click', '> a[data-id]', function(event) {
                if ($(event.target).closest('.notify-close').length) return;
                var url = "{{ route('notifications.mark_read', ':id') }}".replace(':id', $(this).data('id'));
                fetch(url, { keepalive: true });
                notifications--;
                $(this).remove();
                notifyListCheck();
            });

            $('#markall').click(async function(event) {
                var url = "{{ route('notifications.mark_read', 'all') }}";
                fetch(url).then(res => res.json());

                $('.notify-list > a').remove();
                notifications = 0;
                notifyListCheck();
            });
        });

        function notifyListCheck() {
            $('.badge-notify').text(notifications);
            if(notifications > 0) $('#no-notification').hide();
            else {
                $('#no-notification').show();
                $('.badge-notify').hide();
                $('.badge-notify').html(notifications);
            };
        }
        
    </script>
@endpush
