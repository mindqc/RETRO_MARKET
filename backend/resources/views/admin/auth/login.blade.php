<!DOCTYPE html>
<html lang="vi" class="h-full bg-[#F8FAFC]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Đăng nhập quản trị | izithrift</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full font-sans antialiased bg-[#F8FAFC] text-[#0F172A] flex items-center justify-center p-4">
    <div class="max-w-md w-full">
        <!-- Logo and Brand -->
        <div class="text-center mb-7">
            <div class="inline-flex items-center justify-center mb-3">
                @include('partials.izithrift-logo', ['size' => 48, 'showWordmark' => true])
            </div>
            <p class="mt-1.5 text-sm text-[#64748B] font-medium">Trang quản trị izithrift</p>
        </div>

        <!-- Login Card -->
        <div class="bg-white rounded-xl border border-[#E2E8F0] shadow-xs p-8">
            <div class="mb-6">
                <h2 class="text-xl font-bold text-[#0F172A] tracking-tight">Đăng nhập nhân viên</h2>
                <p class="text-xs text-[#64748B] mt-1">Vui lòng dùng tài khoản nội bộ để truy cập</p>
            </div>

            <!-- Flash Alerts -->
            @if (session('success'))
                <div class="mb-5 p-3.5 bg-emerald-50 border border-emerald-200 rounded-lg text-emerald-900 text-xs font-medium">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-5 p-3.5 bg-rose-50 border border-rose-200 rounded-lg text-rose-900 text-xs font-medium">
                    @if ($errors->has('email'))
                        {{ $errors->first('email') }}
                    @else
                        {{ $errors->first() }}
                    @endif
                </div>
            @endif

            <!-- Form -->
            <form method="POST" action="{{ route('admin.login.submit') }}" class="space-y-5">
                @csrf

                <div>
                    <label for="email" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                        Email
                    </label>
                    <input type="email"
                           id="email"
                           name="email"
                           value="{{ old('email') }}"
                           required
                           autofocus
                           autocomplete="username"
                           placeholder="ten@izithrift.vn"
                           class="w-full px-3.5 py-2.5 rounded-lg border border-[#E2E8F0] focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68] focus:outline-hidden text-sm text-[#0F172A] placeholder-[#94A3B8] transition-colors bg-white">
                </div>

                <div>
                    <label for="password" class="block text-xs font-semibold text-[#0F172A] mb-1.5">
                        Mật khẩu
                    </label>
                    <input type="password"
                           id="password"
                           name="password"
                           required
                           autocomplete="current-password"
                           placeholder="••••••••"
                           class="w-full px-3.5 py-2.5 rounded-lg border border-[#E2E8F0] focus:ring-2 focus:ring-[#148F68]/20 focus:border-[#148F68] focus:outline-hidden text-sm text-[#0F172A] placeholder-[#94A3B8] transition-colors bg-white">
                </div>

                <div class="flex items-center text-xs">
                    <label class="flex items-center text-[#64748B] cursor-pointer">
                        <input type="checkbox" name="remember" class="rounded border-[#CBD5E1] text-[#148F68] focus:ring-[#148F68]">
                        <span class="ml-2 font-medium">Ghi nhớ đăng nhập</span>
                    </label>
                </div>

                <button type="submit"
                        class="w-full py-2.5 px-4 rounded-lg bg-[#148F68] hover:bg-[#0F7655] text-white text-sm font-semibold transition-colors focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-[#148F68] cursor-pointer">
                    Đăng nhập
                </button>
            </form>
        </div>

        <div class="mt-6 text-center text-xs text-[#64748B]">
            &copy; 2026 izithrift
        </div>
    </div>
</body>
</html>
