@extends('layouts.admin')

@section('title', 'Hướng dẫn sử dụng')
@section('header_title', 'Hướng dẫn sử dụng')

@section('content')
@php
    use App\Support\AdminPermission;
    $user = auth('web')->user();
@endphp

<div class="space-y-6">
    <!-- Header -->
    <div class="bg-white rounded-xl border border-[#E2E8F0] p-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[#0F172A]">Hướng dẫn làm việc hằng ngày</h1>
                <p class="text-sm text-[#64748B] mt-1.5 leading-relaxed">
                    Tài liệu nhanh dành cho nhân viên quản trị izithrift, tóm tắt 5 công việc chính cần nắm khi vận hành sàn.
                </p>
            </div>
            <a href="{{ route('admin.dashboard') }}"
               class="inline-flex items-center justify-center px-4 py-2 rounded-lg border border-[#E2E8F0] bg-white text-sm font-semibold text-[#0F172A] hover:bg-[#F8FAFC] transition-colors shrink-0">
                Quay lại Tổng quan
            </a>
        </div>
    </div>

    <!-- 4 Core Daily Workflows Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- 1. Duyệt sản phẩm mới đăng -->
        <section class="bg-white rounded-xl border border-[#E2E8F0] p-6 flex flex-col justify-between">
            <div class="space-y-4">
                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-lg bg-[#ECFDF5] border border-[#A7F3D0] text-[#148F68] flex items-center justify-center font-bold text-base shrink-0">
                        1
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-[#0F172A]">Duyệt sản phẩm mới đăng</h2>
                        <p class="text-sm text-[#64748B] mt-1">
                            Kiểm tra bài đăng của người bán trước khi hiển thị công khai trên ứng dụng.
                        </p>
                    </div>
                </div>

                <ul class="space-y-2.5 text-sm text-[#0F172A] leading-relaxed pl-1">
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Kiểm tra hình ảnh:</strong> Ảnh rõ nét, chụp sản phẩm thật, không mờ nhòe, không chứa thông tin liên hệ ngoài sàn hoặc nội dung phản cảm.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Đối chiếu hồ sơ xác thực hàng thật:</strong> Khi kiểm duyệt cả sản phẩm Mua ngay và Đấu giá, bắt buộc đối chiếu ảnh tem mác và ảnh kèm giấy viết tay ghi tên shop cùng ngày đăng khớp với sản phẩm.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Kiểm tra giá và độ mới:</strong> Giá bán hợp lý, tình trạng độ mới và mô tả khuyết điểm khớp với hình ảnh thực tế.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Khi nào bấm Duyệt:</strong> Sản phẩm hợp lệ, đủ thông tin và không thuộc danh mục hàng cấm hay hàng giả.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Khi nào bấm Từ chối:</strong> Ảnh thiếu rõ ràng, sai danh mục hoặc vi phạm quy định. Luôn nhập lý do cụ thể, dễ hiểu để người bán biết cách sửa lại.</span>
                    </li>
                </ul>
            </div>

            <div class="pt-5 mt-6 border-t border-[#E2E8F0] flex items-center justify-between gap-3">
                @if (AdminPermission::can($user, 'products.view'))
                    <a href="{{ route('admin.moderation.products.index') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-sm font-semibold transition-colors">
                        Đi tới Hàng đợi Kiểm duyệt
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                @else
                    <span class="text-xs text-[#64748B]">Mục này dành cho bộ phận kiểm duyệt sản phẩm.</span>
                @endif
            </div>
        </section>

        <!-- 2. Theo dõi đơn hàng & tiền tạm giữ -->
        <section class="bg-white rounded-xl border border-[#E2E8F0] p-6 flex flex-col justify-between">
            <div class="space-y-4">
                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-lg bg-[#ECFDF5] border border-[#A7F3D0] text-[#148F68] flex items-center justify-center font-bold text-base shrink-0">
                        2
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-[#0F172A]">Theo dõi đơn hàng &amp; tiền tạm giữ</h2>
                        <p class="text-sm text-[#64748B] mt-1">
                            Nắm rõ đường đi của đơn hàng và dòng tiền để hỗ trợ khách mua và người bán chính xác.
                        </p>
                    </div>
                </div>

                <!-- Visual 4-step Money Flow -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 bg-[#F8FAFC] border border-[#E2E8F0] rounded-lg p-3.5">
                    <div class="bg-white rounded-lg border border-[#E2E8F0] p-2.5 text-center">
                        <div class="text-xs font-bold text-[#148F68] mb-0.5">Bước 1</div>
                        <div class="text-xs font-semibold text-[#0F172A]">Khách thanh toán</div>
                    </div>
                    <div class="bg-white rounded-lg border border-[#E2E8F0] p-2.5 text-center">
                        <div class="text-xs font-bold text-[#148F68] mb-0.5">Bước 2</div>
                        <div class="text-xs font-semibold text-[#0F172A]">Sàn giữ tiền tạm</div>
                    </div>
                    <div class="bg-white rounded-lg border border-[#E2E8F0] p-2.5 text-center">
                        <div class="text-xs font-bold text-[#148F68] mb-0.5">Bước 3</div>
                        <div class="text-xs font-semibold text-[#0F172A]">Khách nhận hàng</div>
                    </div>
                    <div class="bg-white rounded-lg border border-[#E2E8F0] p-2.5 text-center">
                        <div class="text-xs font-bold text-[#148F68] mb-0.5">Bước 4</div>
                        <div class="text-xs font-semibold text-[#0F172A]">Chuyển cho shop</div>
                    </div>
                </div>

                <ul class="space-y-2.5 text-sm text-[#0F172A] leading-relaxed pl-1">
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span>Khi người mua trả tiền, izithrift sẽ tạm giữ khoản tiền đó để đảm bảo an toàn cho cả hai bên, chưa chuyển ngay cho shop.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span>Chỉ sau khi khách xác nhận đã nhận hàng đúng mô tả hoặc hết thời gian chờ mà không có khiếu nại, tiền mới được chuyển về ví người bán.</span>
                    </li>
                </ul>
            </div>

            <div class="pt-5 mt-6 border-t border-[#E2E8F0] flex flex-wrap items-center gap-3">
                @if (AdminPermission::can($user, 'orders.view'))
                    <a href="{{ route('admin.orders.index') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-sm font-semibold transition-colors">
                        Đi tới Đơn hàng
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                @endif
                @if (AdminPermission::can($user, 'escrow.view'))
                    <a href="{{ route('admin.escrow.index') }}"
                       class="inline-flex items-center px-4 py-2.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-[#0F172A] text-sm font-semibold transition-colors">
                        Xem tiền tạm giữ
                    </a>
                @endif
                @if (!AdminPermission::can($user, 'orders.view') && !AdminPermission::can($user, 'escrow.view'))
                    <span class="text-xs text-[#64748B]">Mục này dành cho bộ phận theo dõi đơn hàng.</span>
                @endif
            </div>
        </section>

        <!-- 3. Xử lý khiếu nại & tranh chấp -->
        <section class="bg-white rounded-xl border border-[#E2E8F0] p-6 flex flex-col justify-between">
            <div class="space-y-4">
                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-lg bg-[#ECFDF5] border border-[#A7F3D0] text-[#148F68] flex items-center justify-center font-bold text-base shrink-0">
                        3
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-[#0F172A]">Xử lý khiếu nại &amp; tranh chấp</h2>
                        <p class="text-sm text-[#64748B] mt-1">
                            Làm trọng tài công bằng khi người mua báo hàng lỗi, sai mô tả hoặc thiếu sản phẩm.
                        </p>
                    </div>
                </div>

                <ul class="space-y-2.5 text-sm text-[#0F172A] leading-relaxed pl-1">
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Xem kỹ bằng chứng 2 bên:</strong> Đối chiếu ảnh/video mở hộp của người mua với ảnh đăng bán và bằng chứng đóng gói của người bán.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Hỏi thêm nếu còn thiếu:</strong> Khi chưa đủ căn cứ kết luận, hãy gửi yêu cầu bổ sung ảnh rõ hơn hoặc hóa đơn vận chuyển trước khi chốt.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Chốt phương án xử lý:</strong> Quyết định <strong>Hoàn tiền cho người mua</strong> nếu hàng sai/hư hỏng rõ ràng, hoặc <strong>Giải ngân cho người bán</strong> nếu shop giao đúng mô tả.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Chính sách hoàn tiền:</strong> Đơn hàng quá <strong>14 ngày</strong> kể từ khi hoàn tất sẽ không còn hỗ trợ trả hàng hoàn tiền.</span>
                    </li>
                </ul>
            </div>

            <div class="pt-5 mt-6 border-t border-[#E2E8F0] flex items-center justify-between gap-3">
                @if (AdminPermission::can($user, 'disputes.view'))
                    <a href="{{ route('admin.disputes.index') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-sm font-semibold transition-colors">
                        Đi tới Tranh chấp &amp; Khiếu nại
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                @else
                    <span class="text-xs text-[#64748B]">Mục này dành cho bộ phận giải quyết khiếu nại.</span>
                @endif
            </div>
        </section>

        <!-- 4. Quản lý tài khoản & vi phạm -->
        <section class="bg-white rounded-xl border border-[#E2E8F0] p-6 flex flex-col justify-between">
            <div class="space-y-4">
                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-lg bg-[#ECFDF5] border border-[#A7F3D0] text-[#148F68] flex items-center justify-center font-bold text-base shrink-0">
                        4
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-[#0F172A]">Quản lý tài khoản &amp; vi phạm</h2>
                        <p class="text-sm text-[#64748B] mt-1">
                            Giữ cộng đồng mua bán an toàn bằng cách kiểm tra tài khoản bất thường và xử lý báo cáo.
                        </p>
                    </div>
                </div>

                <ul class="space-y-2.5 text-sm text-[#0F172A] leading-relaxed pl-1">
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Kiểm tra hồ sơ người dùng:</strong> Xem nhanh số đơn đã mua/bán, tỷ lệ hủy đơn, tranh chấp gần đây và các sản phẩm đang đăng.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Xử lý báo cáo vi phạm:</strong> Xem các phản ánh về hàng giả, ngôn từ không phù hợp hoặc lừa đảo để ẩn bài viết kịp thời.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#148F68] mt-2 shrink-0"></span>
                        <span><strong>Khóa tài khoản gian lận:</strong> Tạm khóa hoặc khóa vĩnh viễn các tài khoản cố tình lừa đảo, bùng đơn nhiều lần và luôn ghi rõ lý do khóa.</span>
                    </li>
                </ul>
            </div>

            <div class="pt-5 mt-6 border-t border-[#E2E8F0] flex flex-wrap items-center gap-3">
                @if (AdminPermission::can($user, 'users.view'))
                    <a href="{{ route('admin.users.index') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-sm font-semibold transition-colors">
                        Đi tới Quản lý Người dùng
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                @endif
                @if (AdminPermission::can($user, 'reports.view'))
                    <a href="{{ route('admin.moderation.reports.index') }}"
                       class="inline-flex items-center px-4 py-2.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-[#0F172A] text-sm font-semibold transition-colors">
                        Xem báo cáo vi phạm
                    </a>
                @endif
                @if (!AdminPermission::can($user, 'users.view') && !AdminPermission::can($user, 'reports.view'))
                    <span class="text-xs text-[#64748B]">Mục này dành cho bộ phận quản lý tài khoản.</span>
                @endif
            </div>
        </section>
    </div>

    <!-- 5. Lưu ý cho nhân viên mới -->
    <section class="bg-white rounded-xl border border-[#E2E8F0] p-6">
        <div class="flex flex-col md:flex-row md:items-start justify-between gap-5">
            <div class="flex items-start gap-3.5">
                <div class="w-10 h-10 rounded-lg bg-amber-50 border border-amber-200 text-amber-700 flex items-center justify-center font-bold text-base shrink-0">
                    5
                </div>
                <div class="space-y-3">
                    <div>
                        <h2 class="text-lg font-bold text-[#0F172A]">Lưu ý quan trọng cho nhân viên mới</h2>
                        <p class="text-sm text-[#64748B] mt-1">
                            Một vài nguyên tắc nhỏ giúp bạn làm việc chính xác và tránh rủi ro không đáng có.
                        </p>
                    </div>

                    <ul class="space-y-2 text-sm text-[#0F172A] leading-relaxed">
                        <li class="flex items-start gap-2.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 mt-2 shrink-0"></span>
                            <span>Mọi thao tác quan trọng như <strong>duyệt bài, từ chối sản phẩm, xử lý khiếu nại hay khóa tài khoản</strong> đều được hệ thống lưu lại đầy đủ trong mục <strong>Lịch sử thao tác</strong> cùng tên nhân viên và thời gian thực hiện.</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 mt-2 shrink-0"></span>
                            <span>Luôn kiểm tra kỹ thông tin đơn hàng, hình ảnh và số tiền trước khi bấm nút xác nhận, đặc biệt ở các thao tác hoàn tiền hoặc khóa tài khoản.</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 mt-2 shrink-0"></span>
                            <span>Nếu gặp trường hợp khó hoặc chưa chắc chắn cách xử lý, hãy trao đổi lại với quản lý trực tiếp trước khi bấm chốt.</span>
                        </li>
                    </ul>
                </div>
            </div>

            @if (AdminPermission::can($user, 'audit_logs.view'))
                <div class="shrink-0">
                    <a href="{{ route('admin.audit_logs.index') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-[#F8FAFC] text-[#0F172A] text-sm font-semibold transition-colors whitespace-nowrap">
                        Xem Lịch sử thao tác
                        <svg class="w-4 h-4 text-[#64748B]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                </div>
            @endif
        </div>
    </section>
</div>
@endsection
