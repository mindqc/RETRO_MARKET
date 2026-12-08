@extends('layouts.admin')

@section('title', 'Quản lý nhân viên')
@section('header_title', 'Quản lý nhân viên')

@section('content')
<div class="space-y-6">
    <!-- Đường dẫn & Tiêu đề -->
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A] transition-colors">Tổng quan</a>
                <span>&rsaquo;</span>
                <span class="text-[#64748B]">Hệ thống</span>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium">Quản lý nhân viên</span>
            </nav>
            <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Quản lý nhân viên</h1>
            <p class="text-sm text-[#64748B] mt-1">
                Danh sách tài khoản nhân sự nội bộ vận hành sàn izithrift (Quản trị viên, Kiểm duyệt viên và Nhân viên hỗ trợ).
            </p>
        </div>

        <a href="{{ route('admin.users.index') }}"
           class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-white border border-[#E2E8F0] hover:border-[#CBD5E1] text-[#0F172A] text-xs font-semibold rounded-xl shadow-xs transition-colors">
            <svg class="w-4 h-4 text-[#64748B]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
            </svg>
            <span>Xem tất cả người dùng</span>
        </a>
    </div>

    <!-- Thống kê nhân sự nội bộ -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-[#E2E8F0] p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#64748B]">Tổng nhân viên nội bộ</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-[#ECFDF5] text-[#148F68]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </span>
            </div>
            <p class="mt-3 text-2xl font-bold text-[#0F172A] tabular-nums">{{ $stats['total'] ?? 0 }}</p>
            <p class="mt-1 text-xs text-[#64748B]">
                {{ $stats['active'] ?? 0 }} hoạt động · {{ $stats['suspended'] ?? 0 }} tạm khóa
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-[#E2E8F0] p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#64748B]">Quản trị viên (Admin)</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-[#ECFDF5] text-[#065F46]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                </span>
            </div>
            <p class="mt-3 text-2xl font-bold text-[#0F172A] tabular-nums">{{ $stats['admins'] ?? 0 }}</p>
            <p class="mt-1 text-xs text-[#64748B]">Toàn quyền quản trị hệ thống</p>
        </div>

        <div class="bg-white rounded-2xl border border-[#E2E8F0] p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#64748B]">Kiểm duyệt viên</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </span>
            </div>
            <p class="mt-3 text-2xl font-bold text-[#0F172A] tabular-nums">{{ $stats['moderators'] ?? 0 }}</p>
            <p class="mt-1 text-xs text-[#64748B]">Kiểm duyệt bài đăng &amp; vận hành</p>
        </div>

        <div class="bg-white rounded-2xl border border-[#E2E8F0] p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-[#64748B]">Nhân viên hỗ trợ</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                </span>
            </div>
            <p class="mt-3 text-2xl font-bold text-[#0F172A] tabular-nums">{{ $stats['support'] ?? 0 }}</p>
            <p class="mt-1 text-xs text-[#64748B]">Hỗ trợ khách hàng &amp; khiếu nại</p>
        </div>
    </div>

    <!-- Bộ lọc tìm kiếm -->
    <div class="bg-white rounded-2xl border border-[#E2E8F0] p-5 shadow-xs">
        <form method="GET" action="{{ route('admin.staff.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-5">
                <label for="staff-search" class="block text-xs font-semibold text-[#475569] mb-1.5">Tìm kiếm nhân viên</label>
                <input
                    id="staff-search"
                    type="text"
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Nhập tên hiển thị, email hoặc số điện thoại..."
                    class="w-full px-3.5 py-2.5 text-sm bg-[#F8FAFC] border border-[#CBD5E1] rounded-xl text-[#0F172A] placeholder-[#94A3B8] focus:outline-none focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
                >
            </div>

            <div class="md:col-span-3">
                <label for="staff-role" class="block text-xs font-semibold text-[#475569] mb-1.5">Vai trò</label>
                <select
                    id="staff-role"
                    name="role"
                    class="w-full px-3.5 py-2.5 text-sm bg-[#F8FAFC] border border-[#CBD5E1] rounded-xl text-[#0F172A] focus:outline-none focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
                >
                    <option value="">Tất cả vai trò nội bộ</option>
                    <option value="admin" @selected(strtolower((string) request('role')) === 'admin')>Quản trị viên (Admin)</option>
                    <option value="moderator" @selected(strtolower((string) request('role')) === 'moderator')>Kiểm duyệt viên (Moderator)</option>
                    <option value="support" @selected(strtolower((string) request('role')) === 'support')>Nhân viên hỗ trợ (Support)</option>
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="staff-status" class="block text-xs font-semibold text-[#475569] mb-1.5">Trạng thái</label>
                <select
                    id="staff-status"
                    name="status"
                    class="w-full px-3.5 py-2.5 text-sm bg-[#F8FAFC] border border-[#CBD5E1] rounded-xl text-[#0F172A] focus:outline-none focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
                >
                    <option value="">Tất cả</option>
                    <option value="ACTIVE" @selected(strtoupper((string) request('status')) === 'ACTIVE')>Hoạt động</option>
                    <option value="SUSPENDED" @selected(strtoupper((string) request('status')) === 'SUSPENDED')>Tạm khóa</option>
                </select>
            </div>

            <div class="md:col-span-2 flex items-center gap-2">
                <button
                    type="submit"
                    class="flex-1 inline-flex items-center justify-center px-4 py-2.5 bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold rounded-xl transition-colors cursor-pointer"
                >
                    Lọc
                </button>
                @if(request()->hasAny(['search', 'role', 'status']))
                    <a
                        href="{{ route('admin.staff.index') }}"
                        class="inline-flex items-center justify-center px-3 py-2.5 bg-[#F8FAFC] hover:bg-[#F1F5F9] border border-[#E2E8F0] text-[#475569] text-xs font-semibold rounded-xl transition-colors"
                    >
                        Đặt lại
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Bảng danh sách nhân viên nội bộ -->
    <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-xs overflow-hidden">
        <div class="px-6 py-4 bg-[#F8FAFC] border-b border-[#E2E8F0] flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-[#0F172A]">Danh sách nhân viên nội bộ</h2>
                <p class="text-xs text-[#64748B] mt-0.5">Hiển thị các tài khoản thuộc nhóm Quản trị viên, Kiểm duyệt viên và Hỗ trợ.</p>
            </div>
            <span class="text-xs font-semibold text-[#475569] bg-white px-3 py-1 rounded-full border border-[#E2E8F0]">
                {{ $staffMembers->total() }} tài khoản
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-white border-b border-[#E2E8F0] text-[#64748B] text-xs font-semibold">
                        <th class="py-3.5 px-6">Nhân viên</th>
                        <th class="py-3.5 px-6">Liên hệ</th>
                        <th class="py-3.5 px-6">Vai trò</th>
                        <th class="py-3.5 px-6">Trạng thái</th>
                        <th class="py-3.5 px-6">Thời gian tạo</th>
                        <th class="py-3.5 px-6 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#F1F5F9]">
                    @forelse($staffMembers as $member)
                        @php
                            $roleVal = $member->role instanceof \BackedEnum
                                ? strtolower((string) $member->role->value)
                                : strtolower((string) $member->role);

                            $statusVal = $member->status instanceof \BackedEnum
                                ? strtoupper((string) $member->status->value)
                                : strtoupper((string) $member->status);

                            $roleMeta = match ($roleVal) {
                                'admin' => [
                                    'label' => 'Quản trị viên',
                                    'style' => 'background-color: #ECFDF5; color: #065F46; border-color: #A7F3D0;',
                                ],
                                'moderator' => [
                                    'label' => 'Kiểm duyệt viên',
                                    'style' => 'background-color: #EFF6FF; color: #1D4ED8; border-color: #BFDBFE;',
                                ],
                                'support' => [
                                    'label' => 'Nhân viên hỗ trợ',
                                    'style' => 'background-color: #FFFBEB; color: #B45309; border-color: #FDE68A;',
                                ],
                                default => [
                                    'label' => strtoupper($roleVal),
                                    'style' => 'background-color: #F8FAFC; color: #475569; border-color: #E2E8F0;',
                                ],
                            };

                            $isActive = $statusVal === 'ACTIVE';
                            $displayName = (string) ($member->display_name ?: $member->email);
                            $initial = mb_strtoupper(mb_substr(trim($displayName), 0, 1));
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-6">
                                <div class="flex items-center gap-3">
                                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold border"
                                          style="{{ $roleMeta['style'] }}">
                                        {{ $initial }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="font-semibold text-[#0F172A] truncate">
                                            {{ $member->display_name ?? 'Chưa đặt tên' }}
                                        </p>
                                        <p class="text-xs text-[#64748B] font-mono">ID #{{ $member->id }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="py-4 px-6">
                                <p class="text-xs font-medium text-[#0F172A]">{{ $member->email }}</p>
                                <p class="text-xs text-[#64748B] mt-0.5">{{ $member->phone ?: 'Chưa cập nhật SĐT' }}</p>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border"
                                      style="{{ $roleMeta['style'] }}">
                                    {{ $roleMeta['label'] }}
                                </span>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap">
                                @if($isActive)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-[#ECFDF5] text-[#148F68] border border-[#A7F3D0]">
                                        <span class="h-1.5 w-1.5 rounded-full bg-[#148F68]"></span>
                                        Hoạt động
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-red-50 text-red-700 border border-red-200">
                                        <span class="h-1.5 w-1.5 rounded-full bg-red-600"></span>
                                        Tạm khóa
                                    </span>
                                @endif
                            </td>
                            <td class="py-4 px-6 font-mono text-xs text-[#64748B] tabular-nums whitespace-nowrap">
                                {{ $member->created_at?->format('d/m/Y H:i') ?? '—' }}
                            </td>
                            <td class="py-4 px-6 text-right whitespace-nowrap">
                                <a href="{{ route('admin.users.show', $member->id) }}"
                                   class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold text-[#148F68] bg-[#ECFDF5] hover:bg-[#D1FAE5] border border-[#A7F3D0] transition-colors">
                                    <span>Chi tiết</span>
                                    <span aria-hidden="true">&rarr;</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 text-center text-sm text-[#64748B]">
                                Không tìm thấy tài khoản nhân viên nào phù hợp.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($staffMembers->hasPages())
            <div class="px-6 py-4 bg-[#F8FAFC] border-t border-[#E2E8F0]">
                {{ $staffMembers->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
