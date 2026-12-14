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
