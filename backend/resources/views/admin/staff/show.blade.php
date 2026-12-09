@extends('layouts.admin')

@section('title', 'Chi tiết nhân viên')
@section('header_title', 'Chi tiết nhân viên')

@section('content')
@php
    $roleVal = $staffMember->role instanceof \BackedEnum
        ? strtolower((string) $staffMember->role->value)
        : strtolower((string) $staffMember->role);

    $statusVal = $staffMember->status instanceof \BackedEnum
        ? strtoupper((string) $staffMember->status->value)
        : strtoupper((string) $staffMember->status);

    $isMemberAdmin = $roleVal === 'admin';
    $roleLabel = $isMemberAdmin ? 'Quản trị viên' : 'Nhân viên vận hành hệ thống';
    $roleBadgeStyle = $isMemberAdmin
        ? 'background-color: #ECFDF5; color: #065F46; border-color: #A7F3D0;'
        : 'background-color: #EFF6FF; color: #1D4ED8; border-color: #BFDBFE;';

    $isActive = $statusVal === 'ACTIVE';
    $displayName = (string) ($staffMember->display_name ?: $staffMember->email);
    $initial = mb_strtoupper(mb_substr(trim($displayName), 0, 1));
    $isSelf = (int) auth('web')->id() === (int) $staffMember->id;

    $createdAtFormatted = $staffMember->created_at
        ? \Illuminate\Support\Carbon::parse($staffMember->created_at)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i')
        : '—';

    $rawLastLogin = $staffMember->last_login_at ?? null;
    $lastLoginFormatted = $rawLastLogin
        ? \Illuminate\Support\Carbon::parse($rawLastLogin)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i')
        : 'Chưa ghi nhận';

    $selectedRoleOption = old('role', $isMemberAdmin ? 'admin' : 'moderator');
    if (! in_array($selectedRoleOption, ['admin', 'moderator'], true)) {
        $selectedRoleOption = 'moderator';
    }
@endphp

<div class="space-y-6">
    <!-- Đường dẫn & Thanh tiêu đề -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A] transition-colors">Tổng quan</a>
                <span>&rsaquo;</span>
                <span class="text-[#64748B]">Hệ thống</span>
                <span>&rsaquo;</span>
                <a href="{{ route('admin.staff.index') }}" class="hover:text-[#0F172A] transition-colors">Quản lý nhân viên</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium">{{ $staffMember->display_name ?? ('#' . $staffMember->id) }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">{{ $staffMember->display_name ?? 'Nhân viên nội bộ' }}</h1>
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border" style="{{ $roleBadgeStyle }}">
                    {{ $roleLabel }}
                </span>
            </div>
        </div>

        <a href="{{ route('admin.staff.index') }}"
           class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 bg-white border border-[#E2E8F0] hover:border-[#CBD5E1] text-[#0F172A] text-xs font-semibold rounded-xl shadow-xs transition-colors">
            <span aria-hidden="true">&larr;</span>
            <span>Quay lại Quản lý nhân viên</span>
        </a>
    </div>

    <!-- Bố cục 2 cột: Thông tin nhân viên & Quản trị trạng thái/vai trò -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Cột trái: Hồ sơ nhân viên cơ bản -->
        <div class="lg:col-span-5">
            <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-xs overflow-hidden">
                <div class="px-6 py-5 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center gap-4">
                    <span class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full text-base font-bold border"
                          style="{{ $roleBadgeStyle }}">
                        {{ $initial }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="text-base font-bold text-[#0F172A] truncate">
                            {{ $staffMember->display_name ?? 'Chưa đặt tên' }}
                        </h2>
                        <p class="text-xs text-[#64748B] font-mono mt-0.5">Mã nhân viên: #{{ $staffMember->id }}</p>
                    </div>
                </div>

                <div class="p-6 space-y-4 text-sm">
                    <div class="flex items-center justify-between gap-4 py-2 border-b border-[#F1F5F9]">
                        <span class="text-xs font-medium text-[#64748B]">Họ tên</span>
                        <span class="text-xs font-semibold text-[#0F172A] text-right">{{ $staffMember->display_name ?? 'Chưa đặt tên' }}</span>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-2 border-b border-[#F1F5F9]">
                        <span class="text-xs font-medium text-[#64748B]">Email</span>
                        <span class="text-xs font-medium text-[#0F172A] text-right break-all">{{ $staffMember->email }}</span>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-2 border-b border-[#F1F5F9]">
                        <span class="text-xs font-medium text-[#64748B]">Số điện thoại</span>
                        <span class="text-xs font-mono text-[#0F172A] text-right">{{ $staffMember->phone ?: 'Chưa cập nhật' }}</span>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-2 border-b border-[#F1F5F9]">
                        <span class="text-xs font-medium text-[#64748B]">Vai trò</span>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border" style="{{ $roleBadgeStyle }}">
                            {{ $roleLabel }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-2 border-b border-[#F1F5F9]">
                        <span class="text-xs font-medium text-[#64748B]">Trạng thái</span>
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
                    </div>

                    <div class="flex items-center justify-between gap-4 py-2 border-b border-[#F1F5F9]">
                        <span class="text-xs font-medium text-[#64748B]">Ngày tạo</span>
                        <span class="text-xs font-mono text-[#0F172A] tabular-nums">{{ $createdAtFormatted }}</span>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-2">
                        <span class="text-xs font-medium text-[#64748B]">Lần đăng nhập gần nhất</span>
                        <span class="text-xs font-mono text-[#0F172A] tabular-nums">{{ $lastLoginFormatted }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cột phải: 2 khung quản trị tài khoản nhân viên -->
        <div class="lg:col-span-7 space-y-6">
            <!-- Khung 1: Cập nhật trạng thái tài khoản -->
            <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-xs overflow-hidden">
                <div class="px-6 py-4 bg-[#F8FAFC] border-b border-[#E2E8F0] flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-bold text-[#0F172A]">Cập nhật trạng thái tài khoản</h3>
                        <p class="text-xs text-[#64748B] mt-0.5">Kích hoạt hoặc tạm khóa quyền truy cập hệ thống quản trị của nhân viên.</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.staff.status', $staffMember->id) }}" class="p-6 space-y-4">
                    @csrf
                    @method('PATCH')

                    <div>
                        <label for="staff-status-select" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                            Trạng thái tài khoản <span class="text-rose-600">*</span>
                        </label>
                        <select
                            id="staff-status-select"
                            name="status"
                            required
                            class="w-full px-3.5 py-2.5 text-sm bg-[#F8FAFC] border border-[#CBD5E1] rounded-xl text-[#0F172A] focus:outline-none focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
                        >
                            <option value="ACTIVE" @selected(old('status', $statusVal) === 'ACTIVE')>Hoạt động</option>
                            <option value="SUSPENDED" @selected(old('status', $statusVal) === 'SUSPENDED')>Tạm khóa</option>
                        </select>
                    </div>

                    <div>
                        <label for="staff-status-reason" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                            Lý do thay đổi <span class="text-rose-600">*</span>
                        </label>
                        <textarea
                            id="staff-status-reason"
                            name="reason"
                            rows="3"
                            required
                            minlength="5"
                            placeholder="Nhập lý do cập nhật trạng thái tài khoản (tối thiểu 5 ký tự)..."
                            class="w-full px-3.5 py-2.5 text-sm bg-[#F8FAFC] border border-[#CBD5E1] rounded-xl text-[#0F172A] placeholder-[#94A3B8] focus:outline-none focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
                        >{{ old('reason') }}</textarea>
                    </div>

                    @if($isSelf)
                        <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2.5">
                            Đây là tài khoản Quản trị viên bạn đang sử dụng. Hệ thống không khuyến khích tự khóa tài khoản của chính mình.
                        </p>
                    @endif

                    <div class="flex justify-end pt-1">
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center px-5 py-2.5 bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold rounded-xl transition-colors cursor-pointer"
                        >
                            Cập nhật trạng thái
                        </button>
                    </div>
                </form>
            </div>

            <!-- Khung 2: Phân quyền vai trò -->
            <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-xs overflow-hidden">
                <div class="px-6 py-4 bg-[#F8FAFC] border-b border-[#E2E8F0] flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-bold text-[#0F172A]">Phân quyền vai trò</h3>
                        <p class="text-xs text-[#64748B] mt-0.5">Chuyển đổi vai trò giữa Quản trị viên và Nhân viên vận hành hệ thống.</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.staff.role', $staffMember->id) }}" class="p-6 space-y-4">
                    @csrf
                    @method('PATCH')

                    <div>
                        <label for="staff-role-select" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                            Vai trò nội bộ <span class="text-rose-600">*</span>
                        </label>
                        <select
                            id="staff-role-select"
                            name="role"
                            required
                            class="w-full px-3.5 py-2.5 text-sm bg-[#F8FAFC] border border-[#CBD5E1] rounded-xl text-[#0F172A] focus:outline-none focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
                        >
                            <option value="admin" @selected($selectedRoleOption === 'admin')>Quản trị viên</option>
                            <option value="moderator" @selected($selectedRoleOption === 'moderator')>Nhân viên vận hành hệ thống</option>
                        </select>
                    </div>

                    <div>
                        <label for="staff-role-reason" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                            Lý do phân quyền <span class="text-rose-600">*</span>
                        </label>
                        <textarea
                            id="staff-role-reason"
                            name="reason"
                            rows="3"
                            required
                            minlength="5"
                            placeholder="Nhập lý do thay đổi vai trò nội bộ (tối thiểu 5 ký tự)..."
                            class="w-full px-3.5 py-2.5 text-sm bg-[#F8FAFC] border border-[#CBD5E1] rounded-xl text-[#0F172A] placeholder-[#94A3B8] focus:outline-none focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"
                        >{{ old('reason') }}</textarea>
                    </div>

                    <div class="flex justify-end pt-1">
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center px-5 py-2.5 bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold rounded-xl transition-colors cursor-pointer"
                        >
                            Cập nhật vai trò
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if(isset($auditLogs) && $auditLogs->isNotEmpty())
        <!-- Lịch sử thay đổi tài khoản nhân viên -->
        <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-xs overflow-hidden">
            <div class="px-6 py-4 bg-[#F8FAFC] border-b border-[#E2E8F0]">
                <h3 class="text-sm font-bold text-[#0F172A]">Lịch sử thay đổi gần đây</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-white border-b border-[#E2E8F0] text-[#64748B] text-xs font-semibold">
                            <th class="py-3 px-6">Thời gian</th>
                            <th class="py-3 px-6">Người thực hiện</th>
                            <th class="py-3 px-6">Hành động</th>
                            <th class="py-3 px-6">Lý do</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F1F5F9]">
                        @foreach($auditLogs as $log)
                            <tr class="hover:bg-[#F8FAFC]">
                                <td class="py-3.5 px-6 font-mono text-xs text-[#64748B] tabular-nums whitespace-nowrap">
                                    {{ $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') ?? '—' }}
                                </td>
                                <td class="py-3.5 px-6 text-xs font-medium text-[#0F172A] whitespace-nowrap">
                                    {{ $log->actor?->display_name ?? 'Hệ thống' }}
                                </td>
                                <td class="py-3.5 px-6 text-xs font-semibold text-[#0F172A] whitespace-nowrap">
                                    {{ $log->action }}
                                </td>
                                <td class="py-3.5 px-6 text-xs text-[#475569]">
                                    {{ $log->reason ?? '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
