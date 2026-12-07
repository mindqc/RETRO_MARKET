<header class="h-16 bg-white border-b border-[#E2E8F0] px-6 flex items-center justify-between sticky top-0 z-20">
    <div class="flex items-center gap-3 min-w-0">
        <h2 class="text-lg font-bold tracking-tight text-[#0F172A] truncate">@yield('header_title', 'Tổng quan')</h2>
        <span class="hidden sm:inline text-xs text-[#64748B] font-medium tabular-nums whitespace-nowrap">
            &middot; {{ $serverTime ?? now()->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
        </span>
    </div>

    <div class="flex items-center gap-4 shrink-0">
        @php
            $authUser = auth('web')->user();
            $roleValue = $authUser?->role?->value;
            $roleLabel = match($roleValue) {
                'admin' => 'Quản trị viên',
                'moderator' => 'Kiểm duyệt viên',
                'support' => 'Nhân viên hỗ trợ',
                default => 'Nhân viên',
            };

            $unreadNotificationsCount = 0;
            $recentNotifications = collect();

            if ($authUser && \Illuminate\Support\Facades\Schema::hasTable('notifications')) {
                $notifColumns = \Illuminate\Support\Facades\Schema::getColumnListing('notifications');
                $baseNotifQuery = \Illuminate\Support\Facades\DB::table('notifications');
                $hasOwnerColumn = false;

                if (in_array('notifiable_id', $notifColumns, true)) {
                    $baseNotifQuery->where('notifiable_id', $authUser->id);
                    if (in_array('notifiable_type', $notifColumns, true)) {
                        $baseNotifQuery->where('notifiable_type', get_class($authUser));
                    }
                    $hasOwnerColumn = true;
                } elseif (in_array('user_id', $notifColumns, true)) {
                    $baseNotifQuery->where('user_id', $authUser->id);
                    $hasOwnerColumn = true;
                }

                if ($hasOwnerColumn) {
                    $unreadQuery = clone $baseNotifQuery;
                    if (in_array('is_read', $notifColumns, true)) {
                        $unreadQuery->where('is_read', false);
                    } elseif (in_array('read_at', $notifColumns, true)) {
                        $unreadQuery->whereNull('read_at');
                    }

                    $unreadNotificationsCount = (int) $unreadQuery->count();

                    $orderColumn = in_array('created_at', $notifColumns, true) ? 'created_at' : 'id';
                    $recentNotifications = (clone $baseNotifQuery)
                        ->orderByDesc($orderColumn)
                        ->limit(5)
                        ->get()
                        ->map(function ($row) {
                            $decodedData = [];
                            if (isset($row->data)) {
                                $decodedData = is_string($row->data)
                                    ? (json_decode($row->data, true) ?: [])
                                    : (is_array($row->data) ? $row->data : []);
                            }

                            $content = $row->body
                                ?? $row->message
                                ?? $row->content
                                ?? $decodedData['message']
                                ?? $decodedData['body']
                                ?? $row->title
                                ?? $decodedData['title']
                                ?? 'Thông báo mới từ hệ thống.';

                            $url = $decodedData['url']
                                ?? $row->action_url
                                ?? $row->url
                                ?? $row->link
                                ?? route('admin.products.index');

                            $time = isset($row->created_at) && $row->created_at
                                ? \Illuminate\Support\Carbon::parse($row->created_at)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i')
                                : '';

                            $isUnread = false;
                            if (property_exists($row, 'is_read')) {
                                $isUnread = ! (bool) $row->is_read;
                            } elseif (property_exists($row, 'read_at')) {
                                $isUnread = $row->read_at === null;
                            }

                            return (object) [
                                'content' => $content,
                                'url' => $url,
                                'time' => $time,
                                'is_unread' => $isUnread,
                            ];
                        });
                }
            }
        @endphp

        <a href="{{ route('admin.guide') }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition-colors whitespace-nowrap {{ request()->routeIs('admin.guide') ? 'bg-[#ECFDF5] border-[#148F68] text-[#148F68]' : 'bg-white border-[#E2E8F0] text-[#0F172A] hover:bg-[#F8FAFC] hover:border-[#148F68] hover:text-[#148F68]' }}">
            <svg class="w-4 h-4 shrink-0 {{ request()->routeIs('admin.guide') ? 'text-[#148F68]' : 'text-[#64748B]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            Hướng dẫn
        </a>

        <!-- Chuông thông báo -->
        <div class="relative" id="admin-notification-wrapper">
            <button type="button"
                    id="admin-notification-btn"
                    aria-label="Thông báo"
                    aria-expanded="false"
                    class="relative inline-flex items-center justify-center w-9 h-9 rounded-lg border border-[#E2E8F0] bg-white text-[#475569] hover:bg-[#F8FAFC] hover:border-[#148F68] hover:text-[#148F68] transition-colors cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
                @if ($unreadNotificationsCount > 0)
                    <span class="absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center tabular-nums leading-none">
                        {{ $unreadNotificationsCount > 99 ? '99+' : $unreadNotificationsCount }}
                    </span>
                @endif
            </button>

            <div id="admin-notification-dropdown"
                 class="hidden absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-xl border border-[#E2E8F0] shadow-lg overflow-hidden z-40">
                <div class="px-4 py-3 border-b border-[#E2E8F0] flex items-center justify-between bg-[#F8FAFC]">
                    <span class="text-xs font-bold text-[#0F172A]">Thông báo mới nhất</span>
                    <span class="text-[11px] font-semibold text-rose-600 tabular-nums">
                        {{ $unreadNotificationsCount }} chưa đọc
                    </span>
                </div>

                <div class="divide-y divide-[#E2E8F0] max-h-80 overflow-y-auto">
                    @forelse ($recentNotifications as $notif)
                        <a href="{{ $notif->url }}"
                           class="block px-4 py-3 hover:bg-[#F8FAFC] transition-colors {{ $notif->is_unread ? 'bg-emerald-50/30' : 'bg-white' }}">
                            <div class="flex items-start gap-2.5">
                                <span class="mt-1.5 w-2 h-2 rounded-full shrink-0 {{ $notif->is_unread ? 'bg-rose-500' : 'bg-[#CBD5E1]' }}"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs text-[#0F172A] leading-relaxed">
                                        {{ $notif->content }}
                                    </p>
                                    @if ($notif->time)
                                        <div class="text-[11px] font-mono text-[#64748B] mt-1 tabular-nums">
                                            {{ $notif->time }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </a>
                    @empty
                        <div class="px-4 py-6 text-center text-xs text-[#64748B]">
                            Hiện chưa có thông báo nào.
                        </div>
                    @endforelse
                </div>

                <div class="px-4 py-2.5 border-t border-[#E2E8F0] bg-[#F8FAFC] text-center">
                    <a href="{{ route('admin.products.index') }}" class="text-xs font-semibold text-[#148F68] hover:text-[#0F7655]">
                        Đi tới Quản lý sản phẩm
                    </a>
                </div>
            </div>
        </div>

        <div class="h-6 w-px bg-[#E2E8F0] hidden sm:block"></div>

        <div class="flex items-center gap-3 pr-2">
            <div class="text-right">
                <div class="text-sm font-semibold text-[#0F172A]">{{ $authUser?->display_name ?? 'Nhân viên' }}</div>
                <div class="text-xs text-[#64748B]">{{ $roleLabel }} &middot; {{ $authUser?->email }}</div>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.logout') }}" class="inline">
            @csrf
            <button type="submit" class="inline-flex items-center px-3.5 py-2 border border-[#E2E8F0] text-xs font-semibold rounded-lg text-[#0F172A] bg-white hover:bg-[#F8FAFC] hover:border-[#CBD5E1] transition-colors focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-[#148F68] whitespace-nowrap cursor-pointer">
                <svg class="w-4 h-4 mr-1.5 text-[#64748B]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                </svg>
                Đăng xuất
            </button>
        </form>
    </div>
</header>

<script>
    (function () {
        const wrapper = document.getElementById('admin-notification-wrapper');
        const toggleBtn = document.getElementById('admin-notification-btn');
        const dropdown = document.getElementById('admin-notification-dropdown');

        if (!wrapper || !toggleBtn || !dropdown) {
            return;
        }

        const closeDropdown = () => {
            dropdown.classList.add('hidden');
            toggleBtn.setAttribute('aria-expanded', 'false');
        };

        toggleBtn.addEventListener('click', (event) => {
            event.stopPropagation();
            const isHidden = dropdown.classList.contains('hidden');
            if (isHidden) {
                dropdown.classList.remove('hidden');
                toggleBtn.setAttribute('aria-expanded', 'true');
            } else {
                closeDropdown();
            }
        });

        document.addEventListener('click', (event) => {
            if (!wrapper.contains(event.target)) {
                closeDropdown();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeDropdown();
            }
        });
    })();
</script>
