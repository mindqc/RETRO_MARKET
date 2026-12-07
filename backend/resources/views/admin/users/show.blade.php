@extends('layouts.admin')

@section('title', 'Hồ sơ người dùng #' . $targetUser->id)
@section('header_title', 'Hồ sơ người dùng #' . $targetUser->id)

@section('content')
@php
    $roleValue = $targetUser->role instanceof \App\Enums\UserRole ? $targetUser->role->value : (string) $targetUser->role;
    $statusValue = $targetUser->status instanceof \App\Enums\UserStatus ? $targetUser->status->value : (string) $targetUser->status;
    $roleLabel = match($roleValue) {
        'admin' => 'Quản trị viên',
        'moderator' => 'Kiểm duyệt viên',
        'support' => 'Nhân viên hỗ trợ',
        default => 'Người dùng',
    };
    $statusLabel = match($statusValue) {
        'ACTIVE' => 'Đang hoạt động',
        'SUSPENDED' => 'Bị tạm khóa',
        'BANNED' => 'Bị khóa vĩnh viễn',
        default => $statusValue,
    };
@endphp

<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
                <span>&rsaquo;</span>
                <a href="{{ route('admin.users.index') }}" class="hover:text-[#0F172A]">Quản lý người dùng</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium">{{ $targetUser->display_name }}</span>
            </nav>
            <h1 class="text-2xl font-bold text-[#0F172A]">Hồ sơ người dùng</h1>
        </div>
        <div>
            <a href="{{ route('admin.users.index') }}" class="inline-flex items-center px-3.5 py-2 bg-white border border-[#E2E8F0] text-[#0F172A] rounded-lg text-xs font-semibold hover:bg-[#F8FAFC] transition-colors">
                &larr; Quay lại danh sách
            </a>
        </div>
    </div>

    <!-- Suspension Notice -->
    @if($statusValue === 'SUSPENDED')
        <div class="p-5 bg-rose-50 border border-rose-200 rounded-xl text-rose-900 flex items-start gap-3">
            <svg class="w-5 h-5 shrink-0 mt-0.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <div class="text-xs space-y-1">
                <h4 class="font-bold text-sm text-rose-800">Tài khoản đang bị tạm khóa</h4>
                <p>Lý do: {{ $targetUser->status_reason ?? 'Vi phạm quy định nền tảng' }}</p>
                @if($targetUser->suspended_until)
                    <p>Hạn khóa đến: <strong class="font-mono tabular-nums">{{ $targetUser->suspended_until->format('d/m/Y H:i') }}</strong></p>
                @endif
            </div>
        </div>
    @endif

    <!-- Profile Summary Card -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-[#E2E8F0] pb-5">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-full bg-[#148F68] text-white flex items-center justify-center font-bold text-xl shrink-0">
                    {{ strtoupper(substr($targetUser->display_name, 0, 1)) }}
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xl font-bold text-[#0F172A]">{{ $targetUser->display_name }}</h2>
                        <span class="text-xs font-semibold text-[#64748B]">&middot; {{ $roleLabel }}</span>
                        <span class="text-xs font-semibold {{ $statusValue === 'ACTIVE' ? 'text-[#148F68]' : 'text-rose-600' }}">&middot; {{ $statusLabel }}</span>
                    </div>
                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-[#64748B] mt-1">
                        <span>Email: <strong class="text-[#0F172A]">{{ $targetUser->email }}</strong></span>
                        <span>SĐT: <strong class="text-[#0F172A]">{{ $targetUser->phone ?? 'Chưa cập nhật' }}</strong></span>
                        <span>Mã tài khoản: <strong class="font-mono text-[#0F172A]">#{{ $targetUser->id }}</strong></span>
                    </div>
                </div>
            </div>
            <div class="text-xs text-[#64748B] md:text-right space-y-1">
                <div>Ngày tham gia: <strong class="font-mono text-[#0F172A] tabular-nums">{{ $targetUser->created_at->format('d/m/Y H:i') }}</strong></div>
                <div>Đăng nhập gần nhất: <strong class="font-mono text-[#0F172A] tabular-nums">{{ $targetUser->last_login_at ? $targetUser->last_login_at->format('d/m/Y H:i') : 'Chưa có' }}</strong></div>
            </div>
        </div>

        <!-- Activity Metrics -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mt-5">
            <div class="p-5 bg-[#F8FAFC] rounded-xl border border-[#E2E8F0]">
                <h3 class="text-sm font-bold text-[#0F172A] mb-3.5">Hoạt động mua hàng</h3>
                <div class="grid grid-cols-2 gap-4 text-xs">
                    <div>
                        <span class="text-[#64748B] block">Đơn đã đặt</span>
                        <strong class="font-mono text-base text-[#0F172A] tabular-nums">{{ number_format($buyerStats['orders_count']) }}</strong>
                    </div>
                    <div>
                        <span class="text-[#64748B] block">Đơn hoàn tất</span>
                        <strong class="font-mono text-base text-[#148F68] tabular-nums">{{ number_format($buyerStats['completed_orders_count']) }}</strong>
                    </div>
                    <div>
                        <span class="text-[#64748B] block">Tổng chi tiêu</span>
                        <strong class="font-mono text-base text-[#0F172A] tabular-nums">{{ number_format($buyerStats['total_spent']) }} đ</strong>
                    </div>
                    <div>
                        <span class="text-[#64748B] block">Khiếu nại đã mở</span>
                        <strong class="font-mono text-base {{ $buyerStats['disputes_opened'] > 0 ? 'text-rose-600' : 'text-[#0F172A]' }} tabular-nums">{{ number_format($buyerStats['disputes_opened']) }}</strong>
                    </div>
                </div>
            </div>

            <div class="p-5 bg-[#F8FAFC] rounded-xl border border-[#E2E8F0]">
                <h3 class="text-sm font-bold text-[#0F172A] mb-3.5">Hoạt động bán hàng</h3>
                @if($sellerStats)
                    <div class="grid grid-cols-3 gap-4 text-xs">
                        <div>
                            <span class="text-[#64748B] block">Cửa hàng</span>
                            <strong class="text-[#0F172A] font-semibold truncate block">{{ $sellerStats['shop_slug'] }}</strong>
                        </div>
                        <div>
                            <span class="text-[#64748B] block">Điểm uy tín</span>
                            <strong class="font-mono text-base text-[#148F68] tabular-nums">{{ number_format($sellerStats['trust_score'], 1) }}</strong>
                        </div>
                        <div>
                            <span class="text-[#64748B] block">Bỏ cọc đấu giá</span>
                            <strong class="font-mono text-base {{ $sellerStats['auction_default_count'] > 0 ? 'text-rose-600' : 'text-[#0F172A]' }} tabular-nums">{{ number_format($sellerStats['auction_default_count']) }}</strong>
                        </div>
                        <div>
                            <span class="text-[#64748B] block">Số dư ví</span>
                            <strong class="font-mono text-sm text-[#0F172A] tabular-nums">{{ number_format($sellerStats['wallet_balance']) }} đ</strong>
                        </div>
                        <div>
                            <span class="text-[#64748B] block">Tiền đang tạm giữ</span>
                            <strong class="font-mono text-sm text-[#0F172A] tabular-nums">{{ number_format($sellerStats['escrow_held_balance']) }} đ</strong>
                        </div>
                        <div>
                            <span class="text-[#64748B] block">Khiếu nại thua</span>
                            <strong class="font-mono text-sm {{ $sellerStats['dispute_lost_count'] > 0 ? 'text-rose-600' : 'text-[#0F172A]' }} tabular-nums">{{ number_format($sellerStats['dispute_lost_count']) }}</strong>
                        </div>
                    </div>
                @else
                    <p class="text-xs text-[#64748B] py-3">Tài khoản này chưa mở cửa hàng bán hàng.</p>
                @endif
            </div>
        </div>
    </div>

    <!-- Admin Controls -->
    @if(auth()->user()?->isAdmin())
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="bg-white rounded-xl border border-[#E2E8F0] p-6">
                <h3 class="text-base font-bold text-[#0F172A] mb-1">Cập nhật trạng thái tài khoản</h3>
                <p class="text-xs text-[#64748B] mb-4">Khóa hoặc mở khóa quyền truy cập của tài khoản này.</p>

                <form method="POST" action="{{ route('admin.users.update_status', $targetUser->id) }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-[#0F172A] mb-1">Trạng thái mới <span class="text-rose-600">*</span></label>
                        <select name="status" class="w-full py-2.5 px-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                            <option value="ACTIVE" {{ $statusValue === 'ACTIVE' ? 'selected' : '' }}>Hoạt động bình thường</option>
                            <option value="SUSPENDED" {{ $statusValue === 'SUSPENDED' ? 'selected' : '' }}>Tạm khóa tài khoản</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#0F172A] mb-1">Lý do thay đổi <span class="text-rose-600">*</span></label>
                        <textarea name="reason" rows="3" required minlength="5" maxlength="1000"
                                  placeholder="Nhập lý do khóa hoặc mở khóa tài khoản..."
                                  class="w-full p-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"></textarea>
                    </div>

                    <button type="submit"
                            onclick="return confirm('Bạn có chắc chắn muốn thay đổi trạng thái tài khoản này?')"
                            class="w-full py-2.5 bg-[#148F68] text-white rounded-lg text-xs font-semibold hover:bg-[#0F7655] transition-colors cursor-pointer">
                        Lưu trạng thái
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-xl border border-[#E2E8F0] p-6">
                <h3 class="text-base font-bold text-[#0F172A] mb-1">Phân quyền vai trò</h3>
                <p class="text-xs text-[#64748B] mb-4">Cấp hoặc điều chỉnh quyền truy cập quản trị của tài khoản.</p>

                <form method="POST" action="{{ route('admin.users.update_role', $targetUser->id) }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-[#0F172A] mb-1">Vai trò mới <span class="text-rose-600">*</span></label>
                        <select name="role" class="w-full py-2.5 px-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] bg-white focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                            <option value="registered_user" {{ $roleValue === 'registered_user' ? 'selected' : '' }}>Người dùng</option>
                            <option value="moderator" {{ $roleValue === 'moderator' ? 'selected' : '' }}>Kiểm duyệt viên</option>
                            <option value="support" {{ $roleValue === 'support' ? 'selected' : '' }}>Nhân viên hỗ trợ</option>
                            <option value="admin" {{ $roleValue === 'admin' ? 'selected' : '' }}>Quản trị viên</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#0F172A] mb-1">Lý do thay đổi <span class="text-rose-600">*</span></label>
                        <textarea name="reason" rows="3" required minlength="5" maxlength="1000"
                                  placeholder="Nhập lý do thay đổi vai trò..."
                                  class="w-full p-3 border border-[#E2E8F0] rounded-lg text-sm text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"></textarea>
                    </div>

                    <button type="submit"
                            onclick="return confirm('Bạn có chắc chắn muốn thay đổi vai trò của người dùng này?')"
                            class="w-full py-2.5 bg-[#148F68] text-white rounded-lg text-xs font-semibold hover:bg-[#0F7655] transition-colors cursor-pointer">
                        Lưu vai trò
                    </button>
                </form>
            </div>
        </div>
    @else
        <div class="p-4 bg-white border border-[#E2E8F0] rounded-xl text-xs text-[#64748B]">
            Chỉ quản trị viên mới có quyền thay đổi vai trò hoặc khóa tài khoản.
        </div>
    @endif

    <!-- Recent Orders Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="px-5 py-4 bg-[#F8FAFC] border-b border-[#E2E8F0] flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#0F172A]">Đơn hàng gần đây</h3>
            <span class="text-xs text-[#64748B]">Tối đa 5 đơn mới nhất</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-[#64748B] text-xs font-semibold">
                        <th class="py-3.5 px-5">Mã đơn</th>
                        <th class="py-3.5 px-5">Vai trò</th>
                        <th class="py-3.5 px-5">Tổng tiền</th>
                        <th class="py-3.5 px-5">Trạng thái</th>
                        <th class="py-3.5 px-5">Ngày tạo</th>
                        <th class="py-3.5 px-5 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($recentOrders as $order)
                        <tr class="hover:bg-[#F8FAFC]">
                            <td class="py-4 px-5 font-mono text-xs font-bold text-[#148F68]">#{{ $order->order_code }}</td>
                            <td class="py-4 px-5 text-xs font-medium text-[#0F172A]">
                                {{ $order->buyer_id === $targetUser->id ? 'Người mua' : 'Người bán' }}
                            </td>
                            <td class="py-4 px-5 font-mono text-xs font-bold text-[#0F172A] tabular-nums">{{ number_format((float) $order->total_amount) }} đ</td>
                            <td class="py-4 px-5 text-xs text-[#0F172A]">
                                {{ $order->order_status instanceof \App\Enums\OrderStatus ? $order->order_status->label() : $order->order_status }}
                            </td>
                            <td class="py-4 px-5 font-mono text-xs text-[#64748B] tabular-nums">{{ $order->created_at->format('d/m/Y H:i') }}</td>
                            <td class="py-4 px-5 text-right">
                                <a href="{{ route('admin.orders.show', $order->id) }}" class="text-xs text-[#148F68] hover:underline font-semibold">
                                    Xem chi tiết
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-sm text-[#64748B]">Chưa có giao dịch đơn hàng nào.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Account Activity History -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="px-5 py-4 bg-[#F8FAFC] border-b border-[#E2E8F0]">
            <h3 class="text-sm font-bold text-[#0F172A]">Lịch sử thay đổi tài khoản</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-[#64748B] text-xs font-semibold">
                        <th class="py-3.5 px-5">Thời gian</th>
                        <th class="py-3.5 px-5">Nhân viên</th>
                        <th class="py-3.5 px-5">Thao tác</th>
                        <th class="py-3.5 px-5">Lý do</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($auditLogs as $log)
                        <tr class="hover:bg-[#F8FAFC]">
                            <td class="py-4 px-5 font-mono text-xs text-[#64748B] tabular-nums">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="py-4 px-5 text-xs font-medium text-[#0F172A]">
                                {{ $log->actor?->display_name ?? 'Hệ thống' }}
                            </td>
                            <td class="py-4 px-5">
                                <span class="font-mono text-xs font-semibold text-[#148F68]">
                                    {{ $log->action }}
                                </span>
                            </td>
                            <td class="py-4 px-5 text-xs text-[#64748B] max-w-md truncate" title="{{ $log->reason }}">
                                {{ $log->reason }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-8 text-center text-sm text-[#64748B]">Chưa có thay đổi nào được ghi nhận.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
