@extends('layouts.admin')

@section('title', 'Cài đặt hệ thống')
@section('header_title', 'Cài đặt hệ thống')

@section('content')
@php
    $settingLabels = [
        'protection_fee_rate' => 'Tỷ lệ phí bảo vệ người mua',
        'protection_fixed_fee' => 'Phí bảo vệ cố định mỗi đơn',
        'shipping_fee_default' => 'Phí vận chuyển mặc định',
        'seller_commission_rate' => 'Chiết khấu thu từ người bán',
        'auction_payment_window_production_sec' => 'Hạn thanh toán đơn đấu giá chính thức',
        'auction_payment_window_demo_sec' => 'Hạn thanh toán đơn đấu giá chạy thử',
        'auto_complete_window_production_sec' => 'Thời gian tự hoàn tất đơn chính thức',
        'auto_complete_window_demo_sec' => 'Thời gian tự hoàn tất đơn chạy thử',
        'anti_sniping_trigger_window_production_sec' => 'Khoảng kích hoạt gia hạn cuối phiên chính thức',
        'anti_sniping_trigger_window_demo_sec' => 'Khoảng kích hoạt gia hạn cuối phiên chạy thử',
        'anti_sniping_extend_duration_production_sec' => 'Thời gian cộng thêm mỗi lần gia hạn chính thức',
        'anti_sniping_extend_duration_demo_sec' => 'Thời gian cộng thêm mỗi lần gia hạn chạy thử',
    ];
    $cleanText = static fn (?string $text): string => trim(preg_replace('/\s*\([^)]*\)/u', '', (string) $text));
@endphp

<div class="space-y-6">
    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex items-center gap-2 text-xs text-[#64748B] mb-1.5">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-[#0F172A]">Tổng quan</a>
            <span>&rsaquo;</span>
            <span class="text-[#0F172A] font-medium">Cài đặt hệ thống</span>
        </nav>
        <h1 class="text-2xl font-bold text-[#0F172A]">Cài đặt hệ thống</h1>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6">
        @csrf

        @foreach($groups as $groupKey => $group)
            <div class="bg-white rounded-xl border border-[#E2E8F0] p-6">
                <div class="border-b border-[#E2E8F0] pb-3.5 mb-5">
                    <h2 class="text-base font-bold text-[#0F172A]">{{ $cleanText($group['title'] ?? '') }}</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($group['keys'] as $k)
                        @php
                            $setting = $allSettings[$k] ?? null;
                            $isReadOnly = in_array($k, ['shipping_fee_default', 'seller_commission_rate'], true);
                        @endphp
                        @if($setting)
                            <div class="p-4 bg-[#F8FAFC] rounded-lg border border-[#E2E8F0]">
                                <div class="mb-1.5">
                                    <label for="setting_{{ $k }}" class="text-sm font-semibold text-[#0F172A] block">
                                        {{ $settingLabels[$k] ?? $k }}
                                    </label>
                                    @if($setting->description)
                                        <p class="text-xs text-[#64748B] mt-0.5 leading-relaxed">{{ $cleanText($setting->description) }}</p>
                                    @endif
                                </div>

                                <div class="mt-3">
                                    @if($k === 'protection_fee_rate')
                                        <div class="relative">
                                            <input type="number" step="0.0001" min="0.05" max="0.08" id="setting_{{ $k }}"
                                                   name="settings[{{ $k }}]" value="{{ old("settings.{$k}", $setting->value) }}"
                                                   required
                                                   class="w-full py-2.5 pl-3 pr-24 border border-[#E2E8F0] bg-white rounded-lg text-sm font-mono text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                                            <span class="text-xs text-[#64748B] absolute right-3 top-3">Từ 5% đến 8%</span>
                                        </div>
                                    @elseif($k === 'protection_fixed_fee')
                                        <div class="relative">
                                            <input type="number" step="100" min="5000" max="10000" id="setting_{{ $k }}"
                                                   name="settings[{{ $k }}]" value="{{ old("settings.{$k}", $setting->value) }}"
                                                   required
                                                   class="w-full py-2.5 pl-3 pr-24 border border-[#E2E8F0] bg-white rounded-lg text-sm font-mono text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                                            <span class="text-xs text-[#64748B] absolute right-3 top-3">đồng</span>
                                        </div>
                                    @elseif($isReadOnly)
                                        <input type="text" id="setting_{{ $k }}"
                                               name="settings[{{ $k }}]" value="{{ $setting->value }}"
                                               readonly
                                               class="w-full py-2.5 px-3 border border-[#E2E8F0] bg-slate-100 rounded-lg text-sm font-mono text-[#64748B] cursor-not-allowed">
                                    @elseif($setting->value_type === 'INTEGER')
                                        <div class="relative">
                                            <input type="number" step="1" min="1" id="setting_{{ $k }}"
                                                   name="settings[{{ $k }}]" value="{{ old("settings.{$k}", $setting->value) }}"
                                                   required
                                                   class="w-full py-2.5 pl-3 pr-16 border border-[#E2E8F0] bg-white rounded-lg text-sm font-mono text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                                            <span class="text-xs text-[#64748B] absolute right-3 top-3">giây</span>
                                        </div>
                                    @else
                                        <input type="text" id="setting_{{ $k }}"
                                               name="settings[{{ $k }}]" value="{{ old("settings.{$k}", $setting->value) }}"
                                               class="w-full py-2.5 px-3 border border-[#E2E8F0] bg-white rounded-lg text-sm font-mono text-[#0F172A] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]">
                                    @endif
                                </div>

                                @if($setting->updater)
                                    <div class="text-xs text-[#64748B] mt-2 flex items-center justify-between">
                                        <span>Cập nhật bởi {{ $setting->updater->display_name }}</span>
                                        <span class="font-mono tabular-nums">{{ $setting->updated_at ? $setting->updated_at->format('d/m/Y H:i') : '' }}</span>
                                    </div>
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach

        <!-- Save Confirmation Card -->
        <div class="bg-white rounded-xl border border-[#E2E8F0] p-6 space-y-4">
            <div>
                <label for="reason" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                    Lý do thay đổi cài đặt <span class="text-rose-600">*</span>
                </label>
                <textarea id="reason" name="reason" rows="3" required minlength="5" maxlength="1000"
                          placeholder="Ghi ngắn gọn lý do điều chỉnh để lưu lại lịch sử thao tác..."
                          class="w-full p-3 border border-[#E2E8F0] bg-white rounded-lg text-sm text-[#0F172A] placeholder-[#94A3B8] focus:outline-hidden focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68]"></textarea>
            </div>

            <div class="flex justify-end pt-1">
                <button type="submit"
                        onclick="return confirm('Bạn có chắc chắn muốn lưu các thay đổi cài đặt này?')"
                        class="px-6 py-2.5 bg-[#148F68] text-white rounded-lg text-sm font-semibold hover:bg-[#0F7655] transition-colors cursor-pointer">
                    Lưu thay đổi
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
