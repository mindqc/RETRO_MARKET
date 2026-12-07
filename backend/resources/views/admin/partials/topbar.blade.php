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
        @endphp

        <a href="{{ route('admin.guide') }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition-colors whitespace-nowrap {{ request()->routeIs('admin.guide') ? 'bg-[#ECFDF5] border-[#148F68] text-[#148F68]' : 'bg-white border-[#E2E8F0] text-[#0F172A] hover:bg-[#F8FAFC] hover:border-[#148F68] hover:text-[#148F68]' }}">
            <svg class="w-4 h-4 shrink-0 {{ request()->routeIs('admin.guide') ? 'text-[#148F68]' : 'text-[#64748B]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            Hướng dẫn
        </a>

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
