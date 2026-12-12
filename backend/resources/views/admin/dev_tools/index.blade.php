@extends('layouts.admin')

@section('title', 'Công cụ chạy thử')
@section('header_title', 'Công cụ chạy thử')

@section('content')
@php
    $stripParentheses = static function (?string $text): string {
        $cleaned = preg_replace('/\s*\([^)]*\)/u', '', (string) $text);
        return trim(preg_replace('/\s+/u', ' ', (string) $cleaned));
    };

    $taskLabelMap = [
        'RUN_ALL_LIFECYCLE_JOBS' => 'Tua nhanh đồng bộ hệ thống',
        'OPEN_SCHEDULED_AUCTIONS' => 'Mở phiên đấu giá đến giờ',
        'CLOSE_EXPIRED_AUCTIONS' => 'Đóng phiên đấu giá hết hạn',
        'EXPIRE_UNPAID_AUCTION_ORDERS' => 'Hủy đơn đấu giá quá hạn thanh toán',
        'AUTO_COMPLETE_DELIVERED_ORDERS' => 'Tự động hoàn tất đơn đã giao',
        'RESET_APP_DATA' => 'Khôi phục dữ liệu đấu giá mẫu',
        'DEVTOOLS_RESET_APP_DATA' => 'Khôi phục dữ liệu đấu giá mẫu',
        'SEED_PENDING_PRODUCTS' => 'Nạp nhanh bài chờ kiểm duyệt',
        'DEVTOOLS_SEED_PENDING_PRODUCTS' => 'Nạp nhanh bài chờ kiểm duyệt',
        'SEED_PENDING' => 'Nạp nhanh bài chờ kiểm duyệt',
        'REOPEN_AUCTIONS' => 'Gia hạn & Mở lại phiên đấu giá mẫu',
        'DEVTOOLS_REOPEN_AUCTIONS' => 'Gia hạn & Mở lại phiên đấu giá mẫu',
        'FAST_FORWARD_AUCTIONS' => 'Tua nhanh phiên đấu giá còn 3 phút',
        'DEVTOOLS_FAST_FORWARD_AUCTIONS' => 'Tua nhanh phiên đấu giá còn 3 phút',
    ];

    $resolveTaskName = static function ($trig) use ($taskLabelMap, $stripParentheses): string {
        $values = is_array($trig->new_values ?? null) ? $trig->new_values : [];
        $actionKey = strtoupper((string) ($values['action_key'] ?? $values['action'] ?? $trig->action ?? ''));
        $rawReason = (string) ($trig->reason ?? '');
        $upperReason = strtoupper($rawReason);

        if ($actionKey !== '' && isset($taskLabelMap[$actionKey])) {
            return $taskLabelMap[$actionKey];
        }

        foreach ($taskLabelMap as $key => $label) {
            if (str_contains($upperReason, $key)) {
                return $label;
            }
        }

        if (str_contains($upperReason, 'RESET') || str_contains(mb_strtolower($rawReason), 'khôi phục')) {
            return 'Khôi phục dữ liệu đấu giá mẫu';
        }
        if (str_contains($upperReason, 'SEED') || str_contains(mb_strtolower($rawReason), 'chờ duyệt') || str_contains(mb_strtolower($rawReason), 'kiểm duyệt')) {
            return 'Nạp nhanh bài chờ kiểm duyệt';
        }
        if (str_contains($upperReason, 'BATCH') || str_contains($upperReason, 'ALL') || str_contains(mb_strtolower($rawReason), 'đồng bộ') || str_contains(mb_strtolower($rawReason), 'toàn bộ')) {
            return 'Tua nhanh đồng bộ hệ thống';
        }
        if (str_contains($upperReason, 'OPEN') || str_contains(mb_strtolower($rawReason), 'mở phiên')) {
            return 'Mở phiên đấu giá đến giờ';
        }
        if (str_contains($upperReason, 'CLOSE') || str_contains(mb_strtolower($rawReason), 'đóng phiên')) {
            return 'Đóng phiên đấu giá hết hạn';
        }
        if (str_contains($upperReason, 'EXPIRE') || str_contains($upperReason, 'DEFAULT') || str_contains(mb_strtolower($rawReason), 'quá hạn thanh toán')) {
            return 'Hủy đơn đấu giá quá hạn thanh toán';
        }
        if (str_contains($upperReason, 'AUTO_COMPLETE') || str_contains(mb_strtolower($rawReason), 'hoàn tất đơn')) {
            return 'Tự động hoàn tất đơn đã giao';
        }

        $sanitized = $stripParentheses(preg_replace('/^(Manual trigger:|Chạy thủ công:)\s*/iu', '', $rawReason));
        $sanitized = trim(str_ireplace(
            ['Batch Orchestration', 'WINNER_DEFAULTED', 'SCHEDULED', 'LIVE', 'Job'],
            ['Đồng bộ hệ thống', 'quá hạn thanh toán', 'chờ mở', 'đang diễn ra', 'tác vụ'],
            $sanitized
        ));

        return $sanitized !== '' ? $sanitized : 'Tua nhanh đồng bộ hệ thống';
    };

    $resultKeyMap = [
        'opened' => 'Phiên đã mở',
        'opened_count' => 'Phiên đã mở',
        'opened_auctions' => 'Phiên đã mở',
        'closed' => 'Phiên đã đóng',
        'closed_count' => 'Phiên đã đóng',
        'closed_auctions' => 'Phiên đã đóng',
        'expired' => 'Đơn quá hạn',
        'expired_count' => 'Đơn quá hạn',
        'expired_orders' => 'Đơn quá hạn',
        'completed' => 'Đơn hoàn tất',
        'completed_count' => 'Đơn hoàn tất',
        'auto_completed' => 'Đơn tự hoàn tất',
        'auto_completed_orders' => 'Đơn tự hoàn tất',
        'processed' => 'Đã xử lý',
        'processed_count' => 'Đã xử lý',
        'total_processed' => 'Tổng mục đã xử lý',
        'count' => 'Số lượng xử lý',
        'created' => 'Đã tạo mới',
        'seeded_count' => 'Sản phẩm đã nạp',
        'products_created' => 'Sản phẩm đã nạp',
        'products_updated' => 'Sản phẩm đã hiển thị',
        'reopened_auctions' => 'Phiên đã mở lại',
        'restored_auctions' => 'Phiên đấu giá đã khôi phục',
        'created_auction_products' => 'Sản phẩm đấu giá tạo mới',
        'cleared_bids' => 'Lượt trả giá đã xóa',
        'fast_forwarded_auctions' => 'Phiên đã tua nhanh',
        'fixed_price_count' => 'Sản phẩm Mua ngay',
        'auction_count' => 'Sản phẩm Đấu giá',
        'status' => 'Trạng thái',
        'message' => 'Ghi chú',
    ];

    $ignoredResultKeys = ['action_key', 'action', 'job', 'job_class', 'triggered_by', 'executed_at', 'timestamp'];

    $formatResultSummary = static function ($data) use (&$formatResultSummary, $resultKeyMap, $ignoredResultKeys, $stripParentheses): array {
        if (!is_array($data)) {
            $text = $stripParentheses((string) $data);
            return $text !== '' ? [$text] : [];
        }

        $items = [];
        foreach ($data as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            if (in_array($normalizedKey, $ignoredResultKeys, true) || $value === null || $value === '') {
                continue;
            }

            if (is_array($value)) {
                $nested = $formatResultSummary($value);
                if (!empty($nested)) {
                    $label = $resultKeyMap[$normalizedKey] ?? null;
                    $items[] = $label ? ($label . ': ' . implode(', ', $nested)) : implode(', ', $nested);
                }
                continue;
            }

            if (is_bool($value)) {
                $formattedValue = $value ? 'Thành công' : 'Không thay đổi';
            } else {
                $formattedValue = $stripParentheses((string) $value);
                if (strtoupper($formattedValue) === 'OK' || strtoupper($formattedValue) === 'SUCCESS') {
                    $formattedValue = 'Thành công';
                }
            }

            if ($normalizedKey === 'message') {
                if ($formattedValue !== '') {
                    $items[] = $formattedValue;
                }
                continue;
            }

            $label = $resultKeyMap[$normalizedKey] ?? null;
            if ($label !== null) {
                $items[] = $label . ': ' . $formattedValue;
            } elseif (is_numeric($value)) {
                $items[] = $formattedValue;
            }
        }

        return $items;
    };

    $latestResultItems = session('job_result') ? $formatResultSummary(session('job_result')) : [];
@endphp

@if(!($isUnlocked ?? false))
    <div class="space-y-6">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A] transition-colors">Tổng quan</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium">Công cụ chạy thử</span>
            </nav>
            <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Công cụ chạy thử</h1>
        </div>

        <div class="max-w-md mx-auto pt-4 pb-8">
            <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-xs overflow-hidden">
                <div class="px-6 pt-7 pb-5 text-center border-b border-[#F1F5F9]">
                    <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-[#ECFDF5] text-[#148F68] border border-[#A7F3D0] mb-3.5">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                    </span>
                    <h2 class="text-base font-bold text-[#0F172A]">Cổng xác thực mã PIN</h2>
                    <p class="text-xs text-[#64748B] mt-1.5 leading-relaxed">
                        Khu vực này dành riêng cho Quản trị viên để điều phối dữ liệu chạy thử. Vui lòng nhập mã PIN bảo mật để tiếp tục.
                    </p>
                </div>

                <form method="POST" action="{{ route('admin.dev_tools.unlock') }}" class="p-6 space-y-4">
                    @csrf
                    <div>
                        <label for="dev-tools-pin-input" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                            Mã PIN bảo mật (6 số)
                        </label>
                        <input
                            type="password"
                            id="dev-tools-pin-input"
                            name="pin"
                            inputmode="numeric"
                            maxlength="6"
                            autocomplete="off"
                            autofocus
                            required
                            placeholder="Nhập mã PIN"
                            class="w-full px-4 py-3 text-center font-mono text-lg tracking-[0.4em] border border-[#CBD5E1] rounded-xl bg-white text-[#0F172A] placeholder:tracking-normal placeholder:font-sans placeholder:text-xs placeholder:text-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/25 focus:border-[#148F68]"
                        >
                    </div>

                    <button
                        type="submit"
                        style="background-color: #148F68; color: #FFFFFF;"
                        onmouseover="this.style.backgroundColor='#0F7655'"
                        onmouseout="this.style.backgroundColor='#148F68'"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 text-xs font-semibold rounded-xl transition-colors cursor-pointer border-0"
                    >
                        <span>Mở khóa Công cụ chạy thử</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
@else
<div class="space-y-6">
    <!-- Đường dẫn và tiêu đề trang -->
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div>
            <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A] transition-colors">Tổng quan</a>
                <span>&rsaquo;</span>
                <span class="text-[#0F172A] font-medium">Công cụ chạy thử</span>
            </nav>
            <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Công cụ chạy thử</h1>
            <p class="text-sm text-[#64748B] mt-1">
                Hỗ trợ làm mới dữ liệu mẫu, nạp nhanh bài chờ duyệt và tua nhanh các chu trình tự động khi trình diễn ứng dụng.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.dev_tools.lock') }}" class="shrink-0 sm:pt-4">
            @csrf
            <button
                type="submit"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold text-[#475569] bg-white border border-[#CBD5E1] hover:bg-[#F8FAFC] hover:text-[#0F172A] transition-colors cursor-pointer"
                title="Khóa lại phiên truy cập Công cụ chạy thử"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
                <span>Khóa lại</span>
            </button>
        </form>
    </div>

    <!-- Thanh trạng thái chế độ chạy thử & 3 mốc thời gian rút gọn -->
    <div class="bg-white border border-[#E2E8F0] rounded-2xl p-5 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-start gap-3">
            <span class="mt-1.5 inline-flex h-2.5 w-2.5 shrink-0 rounded-full bg-[#148F68] ring-4 ring-[#ECFDF5]"></span>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-sm font-bold text-[#0F172A]">Đang bật chế độ chạy thử</h2>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-[#ECFDF5] text-[#148F68] border border-[#A7F3D0]">
                        Hoạt động
                    </span>
                </div>
                <p class="text-xs text-[#64748B] mt-1">
                    Các mốc thời gian xử lý tự động đang được rút gọn để thuận tiện kiểm thử luồng mua bán và đấu giá.
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 shrink-0">
            <div class="bg-[#F8FAFC] px-3.5 py-2.5 rounded-xl border border-[#E2E8F0]">
                <span class="text-[11px] text-[#64748B] block">Hạn thanh toán đấu giá</span>
                <strong class="text-sm font-bold font-mono text-[#0F172A] tabular-nums">{{ $demoTimers['auction_payment_demo'] ?? 0 }} giây</strong>
            </div>
            <div class="bg-[#F8FAFC] px-3.5 py-2.5 rounded-xl border border-[#E2E8F0]">
                <span class="text-[11px] text-[#64748B] block">Tự hoàn tất đơn</span>
                <strong class="text-sm font-bold font-mono text-[#0F172A] tabular-nums">{{ $demoTimers['auto_complete_demo'] ?? 0 }} giây</strong>
            </div>
            <div class="bg-[#F8FAFC] px-3.5 py-2.5 rounded-xl border border-[#E2E8F0]">
                <span class="text-[11px] text-[#64748B] block">Gia hạn cuối phiên</span>
                <strong class="text-sm font-bold font-mono text-[#0F172A] tabular-nums">{{ $demoTimers['anti_sniping_demo'] ?? 0 }} giây</strong>
            </div>
        </div>
    </div>

    <!-- Kết quả thao tác gần nhất -->
    @if(session('job_result'))
        <div class="bg-white border border-[#A7F3D0] rounded-2xl p-5 shadow-xs">
            <div class="flex items-center gap-2 mb-3">
                <span class="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-[#ECFDF5] text-[#148F68]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </span>
                <h3 class="text-sm font-bold text-[#0F172A]">Kết quả chạy gần nhất</h3>
            </div>

            @if(!empty($latestResultItems))
                <div class="flex flex-wrap gap-2">
                    @foreach($latestResultItems as $item)
                        <span class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] text-xs font-medium text-[#0F172A]">
                            {{ $item }}
                        </span>
                    @endforeach
                </div>
            @else
                <p class="text-xs text-[#64748B]">Tác vụ đã thực thi hoàn tất.</p>
            @endif
        </div>
    @endif

    <!-- 4 thẻ chức năng chính -->
    <div class="grid gap-5" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));">
        <!-- Thẻ 1 (Nổi bật, viền đỏ nhạt): Khôi phục dữ liệu đấu giá mẫu -->
        <div class="bg-white rounded-2xl border border-red-200 ring-1 ring-red-100/80 p-6 shadow-xs flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-3 mb-4">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600 border border-red-100">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                    </span>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-red-50 text-red-700 border border-red-100">
                        Đặt lại dữ liệu
                    </span>
                </div>

                <h3 class="text-base font-bold text-[#0F172A] mb-2">
                    Khôi phục dữ liệu đấu giá mẫu
                </h3>
                <p class="text-xs text-[#64748B] leading-relaxed">
                    Đặt lại các phiên đấu giá mẫu về trạng thái đang diễn ra (xóa lượt trả giá cũ, đặt lại giá khởi điểm và thời gian 15 phút). Giữ nguyên toàn bộ sản phẩm Mua ngay hiện có, tài khoản nhân viên và lịch sử thao tác.
                </p>
            </div>

            <div class="pt-5 mt-6 border-t border-red-100">
                <form
                    method="POST"
                    action="{{ route('admin.dev-tools.reset-app-data') }}"
                    onsubmit="return confirm('Xác nhận khôi phục toàn bộ phiên đấu giá mẫu về trạng thái đang diễn ra? Các lượt trả giá cũ trên phiên mẫu sẽ bị xóa.');"
                >
                    @csrf
                    <button
                        type="submit"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-xl transition-colors cursor-pointer"
                    >
                        <span>Khôi phục đấu giá mẫu</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Thẻ 2: Nạp nhanh bài chờ kiểm duyệt -->
        <div class="bg-white rounded-2xl border border-[#E2E8F0] hover:border-[#CBD5E1] p-6 shadow-xs flex flex-col justify-between transition-colors">
            <div>
                <div class="flex items-center justify-between gap-3 mb-4">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-[#ECFDF5] text-[#148F68] border border-[#D1FAE5]">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                    </span>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-[#F8FAFC] text-[#475569] border border-[#E2E8F0]">
                        Dữ liệu kiểm duyệt
                    </span>
                </div>

                <h3 class="text-base font-bold text-[#0F172A] mb-2">
                    Nạp nhanh bài chờ kiểm duyệt
                </h3>
                <p class="text-xs text-[#64748B] leading-relaxed">
                    Bổ sung nhanh các sản phẩm Mua ngay và Đấu giá đang chờ duyệt để phục vụ demo mà không xóa dữ liệu hiện có.
                </p>
            </div>

            <div class="pt-5 mt-6 border-t border-[#F1F5F9]">
                <form method="POST" action="{{ route('admin.dev-tools.seed-pending') }}">
                    @csrf
                    <button
                        type="submit"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold rounded-xl transition-colors cursor-pointer"
                    >
                        <span>Nạp sản phẩm chờ duyệt</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Thẻ 3: Tua nhanh đồng bộ hệ thống -->
        <div class="bg-white rounded-2xl border border-[#E2E8F0] hover:border-[#CBD5E1] p-6 shadow-xs flex flex-col justify-between transition-colors">
            <div>
                <div class="flex items-center justify-between gap-3 mb-4">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-[#ECFDF5] text-[#148F68] border border-[#D1FAE5]">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                    </span>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-[#F8FAFC] text-[#475569] border border-[#E2E8F0]">
                        Đồng bộ tự động
                    </span>
                </div>

                <h3 class="text-base font-bold text-[#0F172A] mb-2">
                    Tua nhanh đồng bộ hệ thống
                </h3>
                <p class="text-xs text-[#64748B] leading-relaxed">
                    Quét và xử lý ngay các phiên đấu giá đến hạn mở/đóng, đơn quá hạn thanh toán và tự động hoàn tất đơn đã giao.
                </p>
            </div>

            <div class="pt-5 mt-6 border-t border-[#F1F5F9]">
                <form method="POST" action="{{ route('admin.dev_tools.trigger') }}">
                    @csrf
                    <input type="hidden" name="action_key" value="RUN_ALL_LIFECYCLE_JOBS">
                    <button
                        type="submit"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold rounded-xl transition-colors cursor-pointer"
                    >
                        <span>Chạy đồng bộ ngay</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Thẻ 4: Tua nhanh phiên đấu giá mẫu -->
        <div class="bg-white rounded-2xl border p-6 shadow-xs flex flex-col justify-between transition-colors" style="border-color: #FED7AA;">
            <div>
                <div class="flex items-center justify-between gap-3 mb-4">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl border" style="background-color: #FFF7ED; color: #EA580C; border-color: #FED7AA;">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z" />
                        </svg>
                    </span>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold border" style="background-color: #FFF7ED; color: #9A3412; border-color: #FED7AA;">
                        Đấu giá mẫu
                    </span>
                </div>

                <h3 class="text-base font-bold text-[#0F172A] mb-2">
                    Tua nhanh phiên đấu giá mẫu
                </h3>
                <p class="text-xs text-[#64748B] leading-relaxed">
                    Rút ngắn thời gian còn lại của toàn bộ các phiên đấu giá đang diễn ra xuống còn 3 phút để kiểm thử nhanh luồng chốt phiên và thanh toán (giữ nguyên các lượt trả giá hiện tại).
                </p>
            </div>

            <div class="pt-5 mt-6 border-t" style="border-color: #FFEDD5;">
                <form method="POST" action="{{ route('admin.dev-tools.fast-forward-auctions') }}">
                    @csrf
                    <button
                        type="submit"
                        style="background-color: #4F46E5; color: #FFFFFF;"
                        onmouseover="this.style.backgroundColor='#4338CA'"
                        onmouseout="this.style.backgroundColor='#4F46E5'"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 text-xs font-semibold rounded-xl transition-colors cursor-pointer"
                    >
                        <span>Tua nhanh còn 3 phút</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Bảng lịch sử chạy gần đây -->
    <div class="bg-white rounded-2xl border border-[#E2E8F0] shadow-xs overflow-hidden">
        <div class="px-6 py-4 bg-[#F8FAFC] border-b border-[#E2E8F0] flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-[#0F172A]">Lịch sử chạy gần đây</h3>
                <p class="text-xs text-[#64748B] mt-0.5">Theo dõi các lượt thực thi công cụ chạy thử gần nhất.</p>
            </div>
            <span class="text-xs font-medium text-[#64748B]">
                {{ count($recentTriggers) }} lượt gần nhất
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-white border-b border-[#E2E8F0] text-[#64748B] text-xs font-semibold">
                        <th class="py-3.5 px-6">Thời gian</th>
                        <th class="py-3.5 px-6">Nhân viên</th>
                        <th class="py-3.5 px-6">Tác vụ</th>
                        <th class="py-3.5 px-6">Kết quả</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#F1F5F9]">
                    @forelse($recentTriggers as $trig)
                        @php
                            $taskLabel = $resolveTaskName($trig);
                            $isResetTask = ($taskLabel === 'Khôi phục dữ liệu đấu giá mẫu');
                            $isReopenTask = ($taskLabel === 'Gia hạn & Mở lại phiên đấu giá mẫu');
                            $isFastForwardTask = ($taskLabel === 'Tua nhanh phiên đấu giá còn 3 phút');
                            $summaryItems = $formatResultSummary($trig->new_values ?? null);
                        @endphp
                        <tr class="hover:bg-[#F8FAFC] transition-colors">
                            <td class="py-4 px-6 font-mono text-xs text-[#64748B] tabular-nums whitespace-nowrap">
                                {{ $trig->created_at?->format('d/m/Y H:i:s') ?? '—' }}
                            </td>
                            <td class="py-4 px-6 text-xs font-medium text-[#0F172A] whitespace-nowrap">
                                {{ $trig->actor?->display_name ?? 'Quản trị viên' }}
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border {{ $isResetTask ? 'bg-red-50 text-red-700 border-red-200' : (($isReopenTask || $isFastForwardTask) ? '' : 'bg-[#ECFDF5] text-[#148F68] border-[#A7F3D0]') }}"
                                    @if($isReopenTask) style="background-color: #FFF7ED; color: #9A3412; border-color: #FED7AA;" @elseif($isFastForwardTask) style="background-color: #EEF2FF; color: #3730A3; border-color: #C7D2FE;" @endif
                                >
                                    {{ $taskLabel }}
                                </span>
                            </td>
                            <td class="py-4 px-6 text-xs text-[#475569]">
                                @if(!empty($summaryItems))
                                    <span class="block max-w-md truncate" title="{{ implode(' · ', $summaryItems) }}">
                                        {{ implode(' · ', $summaryItems) }}
                                    </span>
                                @else
                                    <span class="text-[#64748B]">Hoàn tất</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-10 text-center text-sm text-[#64748B]">
                                Chưa có lượt chạy nào.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif
@endsection
