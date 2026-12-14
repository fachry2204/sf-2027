<!--start sidebar-->
@php($workspace = \App\Support\Workspace::current())
<aside class="sidebar-wrapper" data-simplebar="true">
    <div class="sidebar-header">
        <div class="logo-icon">
            <a href="{{ $workspace['home'] }}">
                <img src="{{ URL::asset('build/images/logo-soundfresh-150.webp') }}" alt="{{ __('SoundFresh Logo') }}" class="py-3"
                    style="max-width: 100%;">
            </a>
        </div>
        <div class="logo-name">
            <a href="{{ $workspace['home'] }}">
                <img src="{{ URL::asset('build/images/logo-putih.webp') }}" alt="{{ __('SoundFresh Logo') }}"
                    class="sidebar-theme-logo sidebar-theme-logo-dark py-3">
                <img src="{{ URL::asset('build/images/logo-oranges.webp') }}" alt="{{ __('SoundFresh Logo') }}"
                    class="sidebar-theme-logo sidebar-theme-logo-light py-3">
            </a>
        </div>
        <div class="sidebar-close">
            <span class="material-icons-outlined">close</span>
        </div>
    </div>
    <div class="sidebar-nav">
        @if($workspace['switch'])
            <nav class="sf-mode" aria-label="{{ __('Workspace') }}">
                <a href="{{ route('admin.home') }}" @if($workspace['mode'] === 'admin') aria-current="true" @endif>Admin</a>
                <a href="{{ route('crm.home') }}" @if($workspace['mode'] === 'crm') aria-current="true" @endif>CRM</a>
                @if($workspace['artist'])
                    <a href="{{ route('home') }}" @if($workspace['mode'] === 'artist') aria-current="true" @endif>{{ __('Artist') }}</a>
                @endif
            </nav>
        @endif
        <!--navigation-->
        <ul class="metismenu" id="sidenav">
            @can('customer')
            @if($workspace['mode'] === 'artist')
                <li class="menu-label">{{ __('Home') }}</li>
                <li>
                    <a href="{{ route('home') }}">
                        <div class="parent-icon">
                            <x-sf-icon name="home" />
                        </div>
                        <div class="menu-title">{{ __('Overview') }}</div>
                    </a>
                </li>
                @can('customer.verified')
                    <li class="menu-label">{{ __('Works') }}</li>
                    @if(current_user()->profile->feature_aggregator)
                        <li>
                            <a href="{{ route('v2.release.index') }}">
                                <div class="parent-icon">
                                    <x-sf-icon name="music" />
                                </div>
                                <div class="menu-title">{{ __('Releases') }}</div>
                            </a>
                        </li>
                    @endif
                    @if(current_user()->profile->feature_publishing)
                        <li>
                            <a href="{{ route('v2.publishing.index') }}">
                                <div class="parent-icon">
                                    <x-sf-icon name="publishing" />
                                </div>
                                <div class="menu-title">Publishing</div>
                            </a>
                        </li>
                    @endif
                    @if(current_user()->profile->feature_mcn)
                        <li>
                            <a href="{{ route('mcn.index') }}">
                                <div class="parent-icon">
                                    <x-sf-icon name="tv" />
                                </div>
                                <div class="menu-title">MCN</div>
                            </a>
                        </li>
                    @endif
                    <li class="menu-label">{{ __('Finance') }}</li>
                    <li>
                        <a class="has-arrow" href="javascript:;">
                            <div class="parent-icon">
                                <x-sf-icon name="finance" />
                            </div>
                            <div class="menu-title">{{ __('Analytics & Earnings') }}</div>
                        </a>
                        <ul class="mm-collapse">
                            <li style="padding-left:30px">
                                <a href="{{ route('analytics.index') }}">
                                    <x-sf-icon name="analytics" />
                                    <div class="menu-title">{{ __('Analytics') }}</div>
                                </a>
                            </li>
                            <li style="padding-left:30px">
                                <a href="{{ route('home.earnings') }}">
                                    <x-sf-icon name="earnings" />
                                    <div class="menu-title">{{ __('My Earnings') }}</div>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li>
                        <a href="{{ route('settlements.index') }}">
                            <div class="parent-icon">
                                <x-sf-icon name="payments" />
                            </div>
                            <div class="menu-title">{{ __('My Transactions') }}</div>
                        </a>
                    </li>
                @endcan
                <li class="menu-label">{{ __('Account') }}</li>
                <li>
                    <a href="{{ route('profile') }}">
                        <div class="parent-icon">
                            <x-sf-icon name="person" />
                        </div>
                        <div class="menu-title">{{ __('My Profile') }}</div>
                    </a>
                </li>
                @can('customer.verified')
                    <li>
                        <a href="{{ route('profile.contracts') }}">
                            <div class="parent-icon"><x-sf-icon name="contract" /></div>
                            <div class="menu-title">{{ __('My Contracts') }}</div>
                        </a>
                    </li>
                    {{-- <li class="menu-label">Support</li>
                    <li>
                        <a href="#">
                            <div class="parent-icon">
                                <x-sf-icon name="ticket" />
                            </div>
                            <div class="menu-title">Support Ticket</div>
                        </a>
                    </li> --}}
                    @if(env('FAQS_URL'))
                        <li class="menu-label">{{ __('Help & Support') }}</li>
                        <li>
                            <a href="{{ env('FAQS_URL') }}" target="_blank">
                                <div class="parent-icon">
                                    <x-sf-icon name="help" />
                                </div>
                                <div class="menu-title">{{ __('FAQs') }}</div>
                            </a>
                        </li>
                    @endif
                @endcan
            @endif
            @endcan

            @can('customer')
            @if($workspace['mode'] === 'artist')
                <li class="{{ request()->is('support*') ? 'mm-active' : '' }}">
                    <a href="{{ route('support.index') }}">
                        <div class="parent-icon"><x-sf-icon name="chat" /></div>
                        <div class="menu-title">{{ __('Help') }}</div>
                    </a>
                </li>
            @endif
            @endcan

            @can('admin')
            @if($workspace['mode'] === 'crm')
                @php($csUnread = \Illuminate\Support\Facades\Schema::hasColumn('cs_conversations', 'channel') ? \App\Models\Cs\Conversation::where('unread_count', '>', 0)->selectRaw('channel, count(*) as n')->groupBy('channel')->pluck('n', 'channel') : collect())
                <li class="menu-label">{{ __('Service') }}</li>
                @foreach ([
                    ['crm.home', 'crm', 'analytics', 'Dashboard'],
                    ['admin.cs.index', 'crm/inbox*', 'chat', 'WhatsApp'],
                    ['admin.cs.web', 'crm/webchat*', 'globe', 'Web Chat'],
                    ['crm.team', 'crm/team*', 'chat', __('Team chat')],
                    ['crm.contacts.index', 'crm/contacts*', 'group', __('Contacts')],
                    ['crm.tickets.index', 'crm/tickets*', 'ticket', __('Tickets')],
                    ['crm.articles.index', 'crm/articles*', 'bulb', __('Knowledge base')],
                    ['crm.templates.index', 'crm/settings*', 'settings', __('CRM settings')],
                ] as [$route, $pattern, $icon, $label])
                    @php($unread = $csUnread[['admin.cs.index' => 'wa', 'admin.cs.web' => 'web'][$route] ?? ''] ?? 0)
                    @php($unread = $route === 'crm.team' && \Illuminate\Support\Facades\Schema::hasTable('cs_staff_messages') ? \App\Models\Cs\StaffMessage::where('to_id', current_user()->id)->whereNull('read_at')->count() : $unread)
                    <li class="{{ request()->is($pattern) ? 'mm-active' : '' }}">
                        <a href="{{ route($route) }}">
                            <div class="parent-icon"><x-sf-icon :name="$icon" /></div>
                            <div class="menu-title">{{ $label }}@if ($unread)<span style="margin-left:8px;min-width:20px;height:20px;padding:0 6px;border-radius:10px;display:inline-grid;place-items:center;font-size:.72rem;font-weight:800;color:#fff;background:#ED3024;vertical-align:middle;" aria-label="{{ __(':n unread', ['n' => $unread]) }}">{{ $unread }}</span>@endif</div>
                        </a>
                    </li>
                @endforeach
            @endif
            @endcan

            {{-- Start Admin Menu --}}
            @can('admin')
            @if($workspace['mode'] === 'admin')
                <li class="menu-label">{{ __('Administrative Tools') }}</li>
                <li>
                    <a href="{{route('admin.home')}}">
                        <div class="parent-icon">
                            <x-sf-icon name="home" />
                        </div>
                        <div class="menu-title">{{ __('Overview') }}</div>
                    </a>
                </li>

                @canany(['view-releases', 'view-publishing', 'view-reporting'])
                    <li class="menu-label">{{ __('Catalog') }}</li>
                @endcanany
                @can('view-reporting')
                    <li class="{{ request()->is('admin/analytics*') ? 'mm-active' : '' }}">
                        <a href="{{route('admin.analytics.index')}}">
                            <div class="parent-icon">
                                <x-sf-icon name="analytics" />
                            </div>
                            <div class="menu-title">{{ __('Analytics') }}</div>
                        </a>
                    </li>
                @endcan
                {{-- Aggregator --}}
                @can('view-releases')
                    <li>
                        <a class="has-arrow" href="javascript:;">
                            <div class="parent-icon">
                                <x-sf-icon name="music" />
                            </div>
                            <div class="menu-title">Aggregator</div>
                        </a>
                        <ul class="mm-collapse">
                            <li style="padding-left:30px">
                                <a href="{{route('v2.admin.release.index')}}">
                                    <div class="parent-icon">
                                        <x-sf-icon name="catalog" />
                                    </div>
                                    <div class="menu-title">{{ __('All Releases') }}</div>

                                </a>
                            </li>
                            @can('view-contracts')
                                <li style="padding-left:30px">
                                    <a href="{{route('admin.releases.contract.index')}}">
                                        <div class="parent-icon">
                                            <x-sf-icon name="contract" />
                                        </div>
                                        <div class="menu-title">{{ __('Contracts') }}</div>
                                    </a>
                                </li>
                            @endcan
                            @can('view-reporting')
                                <li style="padding-left:30px">
                                    <a href="{{route('admin.releases.reporting.index')}}">
                                        <div class="parent-icon">
                                            <x-sf-icon name="receipt" />
                                        </div>
                                        <div class="menu-title">{{ __('Reporting') }}</div>
                                    </a>
                                </li>
                            @endcan
                            @can('view-transactions')
                                <li style="padding-left:30px">
                                    <a href="{{route('admin.releases.settlement.index')}}">
                                        <div class="parent-icon">
                                            <x-sf-icon name="payments" />
                                        </div>
                                        <div class="menu-title">{{ __('Transactions') }}</div>
                                    </a>
                                </li>
                            @endcan
                        </ul>
                    </li>
                @endcan

                {{-- Publishing --}}
                @can('view-publishing')
                    <li>
                        <a class="has-arrow" href="javascript:;">
                            <div class="parent-icon">
                                <x-sf-icon name="publishing" />
                            </div>
                            <div class="menu-title">Publishing</div>
                        </a>
                        <ul class="mm-collapse">
                            <li style="padding-left:30px">
                                <a href="{{route('v2.admin.publishing.index')}}">
                                    <div class="parent-icon">
                                        <x-sf-icon name="catalog" />
                                    </div>
                                    <div class="menu-title">{{ __('All Publishing') }}</div>
                                </a>
                            </li>
                            @can('view-contracts')
                                <li style="padding-left:30px">
                                    <a href="{{route('admin.publishing.contract.index')}}">
                                        <div class="parent-icon">
                                            <x-sf-icon name="contract" />
                                        </div>
                                        <div class="menu-title">{{ __('Contracts') }}</div>
                                    </a>
                                </li>
                            @endcan
                            @can('view-reporting')
                                <li style="padding-left:30px">
                                    <a href="{{route('admin.publishing.reporting.index')}}">
                                        <div class="parent-icon">
                                            <x-sf-icon name="receipt" />
                                        </div>
                                        <div class="menu-title">{{ __('Reporting') }} <span class="badge bg-danger">{{ __('TBA') }}</span></div>
                                    </a>
                                </li>
                            @endcan
                            @can('view-transactions')
                                <li style="padding-left:30px">
                                    <a href="{{route('admin.publishing.settlement.index')}}">
                                        <div class="parent-icon">
                                            <x-sf-icon name="payments" />
                                        </div>
                                        <div class="menu-title">{{ __('Transactions') }} <span class="badge bg-danger">{{ __('TBA') }}</span></div>
                                    </a>
                                </li>
                            @endcan
                        </ul>
                    </li>
                @endcan

                @canany(['view-users', 'broadcast'])
                    <li class="menu-label">{{ __('Users & Communication') }}</li>
                @endcanany
                @can('view-users')
                    <li>
                        <a href="{{route('admin.users.index')}}">
                            <div class="parent-icon">
                                <x-sf-icon name="group" />
                            </div>
                            <div class="menu-title">{{ __('User Management') }}</div>
                        </a>
                    </li>
                @endcan

                @can('broadcast')
                    {{-- One menu for both: Broadcast Messages and Announcements are tabs inside it. --}}
                    <li class="{{ request()->is('admin/broadcast*', 'admin/announcement*') ? 'mm-active' : '' }}">
                        <a href="{{route('admin.broadcast.index')}}">
                            <div class="parent-icon">
                                <span class="material-icons-outlined">campaign</span>
                            </div>
                            <div class="menu-title">{{ __('Communication') }}</div>
                        </a>
                    </li>
                @endcan

                @canany(['view-logging', 'view-roles', 'manage-automation', 'manage-settings'])
                    <li class="menu-label">{{ __('System') }}</li>
                @can('view-logging')
                    <li>
                        <a href="{{route('admin.logactivity.index')}}">
                            <div class="parent-icon">
                                <span class="material-icons-outlined">history</span>
                            </div>
                            <div class="menu-title">{{ __('Logging') }}</div>
                        </a>
                    </li>
                @endcan
                    @can('manage-automation')
                        <li>
                            <a href="{{route('admin.automation.index')}}">
                                <div class="parent-icon">
                                    <span class="material-symbols-outlined">automation</span>
                                </div>
                                <div class="menu-title">{{ __('Automation Status') }}</div>
                            </a>
                        </li>
                    @endcan
                    @can('view-roles')
                        <li>
                            <a href="{{route('admin.user-roles.index')}}">
                                <div class="parent-icon">
                                    <span class="material-icons-outlined">groups</span>
                                </div>
                                <div class="menu-title">{{ __('Admin Roles and Permissions') }}</div>
                            </a>
                        </li>
                    @endcan
                    @can('manage-settings')
                        <li class="{{ request()->is('admin/landing-page*') ? 'mm-active' : '' }}">
                            <a href="{{route('admin.landing.index')}}" target="_blank" rel="noopener">
                                <div class="parent-icon">
                                    <span class="material-icons-outlined">web</span>
                                </div>
                                <div class="menu-title">{{ __('Landing Page') }}</div>
                            </a>
                        </li>
                        <li class="{{ request()->is('admin/settings*') ? 'mm-active' : '' }}">
                            <a href="{{route('admin.settings.index')}}">
                                <div class="parent-icon">
                                    <span class="material-icons-outlined">settings</span>
                                </div>
                                <div class="menu-title">{{ __('Settings') }}</div>
                            </a>
                        </li>
                    @endcan
                @endcanany
            @endif
            @endcan
        </ul>
        <!--end navigation-->
    </div>
</aside>
