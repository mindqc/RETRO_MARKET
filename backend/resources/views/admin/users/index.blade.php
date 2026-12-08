@extends('layouts.admin')

@section('title', 'Quản lý người dùng')
@section('header_title', 'Quản lý người dùng')

@section('content')
<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Quản lý người dùng</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Quản lý người dùng</h1>
    </div>

    <!-- Metrics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Tổng tài khoản</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Đang hoạt động</span>
            <p class="text-2xl font-bold tabular-nums text-[#148F68] mt-1.5">{{ number_format($stats['active']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Bị tạm khóa</span>
            <p class="text-2xl font-bold tabular-nums text-rose-600 mt-1.5">{{ number_format($stats['suspended']) }}</p>
        </div>
        <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
            <span class="text-xs font-medium text-[#64748B]">Cửa hàng</span>
            <p class="text-2xl font-bold tabular-nums text-[#0F172A] mt-1.5">{{ number_format($stats['sellers']) }}</p>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white p-5 rounded-xl border border-[#E2E8F0]">
        <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-col md:flex-row gap-3">
            <div class="flex-1 relative">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Tìm theo tên, email, số điện thoại..."
                       class="w-full pl-9 pr-4 py-2.5 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] placeholder-[#94A3B8] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                <svg class="w-4 h-4 text-[#64748B] absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                </svg>
            </div>

            <div class="w-full md:w-48">
                <select name="status" class="w-full py-2.5 px-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                    <option value="">Tất cả trạng thái</option>
                    <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>Đang hoạt động</option>
                    <option value="SUSPENDED" {{ request('status') === 'SUSPENDED' ? 'selected' : '' }}>Bị khóa</option>
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="px-4 py-2.5 bg-[#148F68] text-white rounded-lg text-sm font-semibold hover:bg-[#0F7655] transition-colors cursor-pointer">
                    Lọc
                </button>
                @if(request()->anyFilled(['search', 'status']))
                    <a href="{{ route('admin.users.index') }}" class="px-3.5 py-2.5 bg-white border border-[#E2E8F0] text-[#64748B] rounded-lg text-sm font-medium hover:bg-[#F8FAFC] hover:text-[#0F172A] transition-colors flex items-center justify-center">
                        Xóa lọc
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Users Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-xs font-semibold text-[#64748B]">
                        <th class="py-3.5 px-5">Mã</th>
                        <th class="py-3.5 px-5">Họ tên &amp; Email</th>
                        <th class="py-3.5 px-5">Vai trò</th>
                        <th class="py-3.5 px-5">Cửa hàng</th>
                        <th class="py-3.5 px-5">Trạng thái</th>
                        <th class="py-3.5 px-5">Ngày tham gia</th>
                        <th class="py-3.5 px-5 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($users as $user)
                        @php
                            $roleValue = $user->role instanceof \App\Enums\UserRole ? $user->role->value : (string) $user->role;
                            $roleLabel = match($roleValue) {
                                'admin' => 'Quản trị viên',
                                'moderator' => 'Kiểm duyệt viên',
                                'support' => 'Nhân viên hỗ trợ',
                                default => 'Người dùng',
                            };
                            $roleColor = match($roleValue) {
                                'admin' => 'text-rose-600 font-semibold',
                                'moderator' => 'text-blue-600 font-semibold',
                                'support' => 'text-amber-700 font-semibold',
                                default => 'text-[#64748B]',
                            };
                            $statusValue = $user->status instanceof \App\Enums\UserStatus ? $user->status->value : (string) $user->status;
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-5 font-mono text-xs font-medium text-[#0F172A] tabular-nums">#{{ $user->id }}</td>
                            <td class="py-4 px-5">
                                <div class="font-medium text-xs text-[#0F172A]">{{ $user->display_name }}</div>
                                <div class="text-xs text-[#64748B] mt-0.5">{{ $user->email }}</div>
                                @if($user->phone)
                                    <div class="text-xs text-[#94A3B8] font-mono mt-0.5">{{ $user->phone }}</div>
                                @endif
                            </td>
                            <td class="py-4 px-5 text-xs {{ $roleColor }}">
                                {{ $roleLabel }}
                            </td>
                            <td class="py-4 px-5 text-xs">
                                @if($user->sellerProfile)
                                    @php
                                        $trustScore = (float) $user->sellerProfile->trust_score;
                                        $isLowTrust = $trustScore < 70;
                                    @endphp
                                    <div class="font-semibold text-[#0F172A]">
                                        {{ $user->sellerProfile->shop_slug }}
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1.5 {{ $isLowTrust ? 'font-semibold' : 'text-[#64748B]' }}" @if($isLowTrust) style="color: #DC2626;" @endif>
                                        <span>Uy tín:</span>
                                        <strong class="font-mono tabular-nums {{ $isLowTrust ? '' : 'text-[#148F68]' }}" @if($isLowTrust) style="color: #DC2626;" @endif>
                                            {{ number_format($trustScore, 1) }}
                                        </strong>
                                        @if($isLowTrust)
                                            <span
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold leading-none"
                                                style="background-color: #FEF2F2; color: #DC2626; border: 1px solid #FECACA;"
                                                title="Cảnh báo: Điểm uy tín dưới 70"
                                            >
                                                <span class="inline-block w-2 h-2 rounded-full" style="background-color: #DC2626;"></span>
                                                <span>!</span>
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-[#94A3B8]">Chưa mở cửa hàng</span>
                                @endif
                            </td>
                            <td class="py-4 px-5 text-xs font-semibold">
                                @if($statusValue === 'ACTIVE')
                                    <span class="text-[#148F68]">Hoạt động</span>
                                @else
                                    <span class="text-rose-600">Bị khóa</span>
                                @endif
                            </td>
                            <td class="py-4 px-5 text-xs font-mono text-[#64748B] tabular-nums whitespace-nowrap">
                                {{ $user->created_at->format('d/m/Y H:i') }}
                            </td>
                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                <a href="{{ route('admin.users.show', $user->id) }}"
                                   class="inline-flex items-center px-3 py-1.5 bg-white border border-[#E2E8F0] text-[#0F172A] rounded-lg text-xs font-semibold hover:bg-[#F8FAFC] hover:border-[#CBD5E1] transition-colors">
                                    Xem chi tiết
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-sm text-[#64748B]">
                                Không tìm thấy người dùng nào phù hợp.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div class="p-4 border-t border-[#E2E8F0] bg-white">
                {{ $users->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
