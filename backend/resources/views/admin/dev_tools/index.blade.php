@extends('layouts.admin')

@section('title', 'Công cụ chạy thử')
@section('header_title', 'Công cụ chạy thử')

@section('content')
@php
    $cleanText = static fn (?string $text): string => trim(preg_replace('/\s*\([^)]*\)/u', '', (string) $text));
@endphp

<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Công cụ chạy thử</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Công cụ chạy thử</h1>
    </div>

    <!-- Demo Mode Timers Summary -->
    <div class="p-5 bg-white border border-[#E2E8F0] rounded-xl flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h3 class="text-sm font-bold text-[#0F172A]">Đang bật chế độ chạy thử</h3>
            <p class="text-xs text-[#64748B] mt-1">
                Các mốc thời gian tự động được rút ngắn để thuận tiện kiểm tra quy trình đơn hàng và đấu giá.
            </p>
        </div>

        <div class="flex flex-wrap gap-3 text-xs">
            <div class="bg-[#F8FAFC] px-3.5 py-2 rounded-lg border border-[#E2E8F0]">
                <span class="text-[#64748B] block">Hạn thanh toán đấu giá</span>
                <strong class="font-mono text-[#0F172A] tabular-nums">{{ $demoTimers['auction_payment_demo'] }} giây</strong>
            </div>
            <div class="bg-[#F8FAFC] px-3.5 py-2 rounded-lg border border-[#E2E8F0]">
                <span class="text-[#64748B] block">Tự hoàn tất đơn</span>
                <strong class="font-mono text-[#0F172A] tabular-nums">{{ $demoTimers['auto_complete_demo'] }} giây</strong>
            </div>
            <div class="bg-[#F8FAFC] px-3.5 py-2 rounded-lg border border-[#E2E8F0]">
                <span class="text-[#64748B] block">Gia hạn cuối phiên</span>
                <strong class="font-mono text-[#0F172A] tabular-nums">{{ $demoTimers['anti_sniping_demo'] }} giây</strong>
            </div>
        </div>
    </div>

    <!-- Job Result Output Box -->
    @if(session('job_result'))
        <div class="bg-white p-5 rounded-xl border border-emerald-200 space-y-2">
            <h4 class="text-xs font-bold text-[#148F68]">Kết quả chạy gần nhất</h4>
            <pre class="p-3.5 bg-[#F8FAFC] border border-[#E2E8F0] rounded-lg text-xs font-mono text-[#0F172A] overflow-x-auto">{{ json_encode(session('job_result'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
        </div>
    @endif

    <!-- Jobs Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach($jobs as $key => $job)
            @php
                $isBatch = ($key === 'RUN_ALL_LIFECYCLE_JOBS');
            @endphp
            <div class="bg-white rounded-xl border {{ $isBatch ? 'border-[#148F68] md:col-span-2' : 'border-[#E2E8F0]' }} p-5 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-semibold {{ $isBatch ? 'text-[#148F68]' : 'text-[#64748B]' }}">
                            {{ $cleanText($job['badge'] ?? '') }}
                        </span>
                    </div>
                    <h3 class="text-base font-bold text-[#0F172A] mb-1.5">{{ $cleanText($job['name'] ?? '') }}</h3>
                    <p class="text-xs text-[#64748B] leading-relaxed">{{ $cleanText($job['description'] ?? '') }}</p>
                </div>

                <div class="pt-4 mt-4 border-t border-[#E2E8F0] flex justify-end">
                    <form method="POST" action="{{ route('admin.dev_tools.trigger') }}">
                        @csrf
                        <input type="hidden" name="action_key" value="{{ $key }}">
                        <button type="submit"
                                onclick="return confirm('Xác nhận chạy tác vụ này ngay bây giờ?')"
                                class="px-4 py-2 bg-[#148F68] hover:bg-[#0F7655] text-white text-xs font-semibold rounded-lg transition-colors cursor-pointer">
                            {{ $isBatch ? 'Chạy toàn bộ tác vụ' : 'Chạy ngay' }}
                        </button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Recent Triggers Table -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] overflow-hidden">
        <div class="px-5 py-4 bg-[#F8FAFC] border-b border-[#E2E8F0]">
            <h3 class="text-sm font-bold text-[#0F172A]">Lịch sử chạy gần đây</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-[#64748B] text-xs font-semibold">
                        <th class="py-3.5 px-5">Thời gian</th>
                        <th class="py-3.5 px-5">Nhân viên</th>
                        <th class="py-3.5 px-5">Tác vụ</th>
                        <th class="py-3.5 px-5">Kết quả</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse($recentTriggers as $trig)
                        <tr class="hover:bg-[#F8FAFC]">
                            <td class="py-4 px-5 font-mono text-xs text-[#64748B] tabular-nums whitespace-nowrap">{{ $trig->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="py-4 px-5 text-xs font-medium text-[#0F172A]">{{ $trig->actor?->display_name ?? 'Quản trị viên' }}</td>
                            <td class="py-4 px-5 text-xs font-semibold text-[#148F68]">
                                {{ $trig->reason }}
                            </td>
                            <td class="py-4 px-5 font-mono text-xs text-[#64748B] max-w-md truncate">
                                {{ json_encode($trig->new_values, JSON_UNESCAPED_UNICODE) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-8 text-center text-sm text-[#64748B]">Chưa có lượt chạy nào.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
