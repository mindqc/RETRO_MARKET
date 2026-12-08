<!DOCTYPE html>
<html lang="vi" class="h-full bg-[#F4F5F7]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Admin Dashboard') | izithrift</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/izithrift-logo.svg') }}">

    <!-- Google Fonts: Be Vietnam Pro -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <script>
        (function () {
            try {
                if (localStorage.getItem('izithrift_admin_sidebar_collapsed') === '1') {
                    document.documentElement.classList.add('sidebar-collapsed', 'sidebar-no-transition');
                }
            } catch (e) {}
        })();
    </script>
</head>
<body class="h-full font-sans text-[#231F20] antialiased bg-[#F4F5F7] flex overflow-hidden">
    <!-- Sidebar Navigation -->
    <div id="admin-sidebar-shell" class="admin-sidebar-shell shrink-0 h-full overflow-hidden">
        @include('admin.partials.sidebar')
    </div>

    <!-- Main Content Area -->
    <div id="admin-main-content" class="admin-main-content flex-1 flex flex-col min-w-0 overflow-hidden">
        <!-- Topbar -->
        <div id="admin-topbar-slot" class="admin-topbar-slot shrink-0">
            @include('admin.partials.topbar')
        </div>

        <button type="button"
                id="admin-sidebar-toggle"
                class="admin-sidebar-toggle-btn"
                aria-label="Thu gọn hoặc mở rộng thanh điều hướng"
                aria-controls="admin-sidebar-shell"
                aria-expanded="true"
                title="Thu gọn thanh điều hướng">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
        </button>

        <script>
            (function () {
                const STORAGE_KEY = 'izithrift_admin_sidebar_collapsed';
                const root = document.documentElement;
                const topbarSlot = document.getElementById('admin-topbar-slot');
                const toggleBtn = document.getElementById('admin-sidebar-toggle');

                if (topbarSlot && toggleBtn) {
                    const header = topbarSlot.querySelector('header') || topbarSlot.firstElementChild;
                    if (header) {
                        const row = (header.children.length === 1 && header.firstElementChild && header.firstElementChild.tagName === 'DIV')
                            ? header.firstElementChild
                            : header;

                        const heading = row.querySelector('h1, h2');
                        let leftBlock = heading;
                        while (leftBlock && leftBlock.parentElement && leftBlock.parentElement !== row) {
                            leftBlock = leftBlock.parentElement;
                        }

                        if (leftBlock && leftBlock.parentElement === row) {
                            const leftGroup = document.createElement('div');
                            leftGroup.className = 'admin-header-left';
                            row.insertBefore(leftGroup, leftBlock);
                            leftGroup.appendChild(toggleBtn);
                            leftGroup.appendChild(leftBlock);
                        } else {
                            row.insertBefore(toggleBtn, row.firstChild);
                        }
                    }
                }

                const syncButtonState = () => {
                    if (!toggleBtn) {
                        return;
                    }
                    const isCollapsed = root.classList.contains('sidebar-collapsed');
                    toggleBtn.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
                    toggleBtn.setAttribute('title', isCollapsed ? 'Mở rộng thanh điều hướng' : 'Thu gọn thanh điều hướng');
                };

                syncButtonState();

                if (toggleBtn) {
                    toggleBtn.addEventListener('click', () => {
                        root.classList.remove('sidebar-no-transition');
                        const isCollapsed = root.classList.toggle('sidebar-collapsed');
                        try {
                            localStorage.setItem(STORAGE_KEY, isCollapsed ? '1' : '0');
                        } catch (e) {}
                        syncButtonState();
                    });
                }

                window.requestAnimationFrame(() => {
                    window.requestAnimationFrame(() => {
                        root.classList.remove('sidebar-no-transition');
                    });
                });
            })();
        </script>

        <!-- Page Body -->
        <main class="flex-1 overflow-y-auto p-6 lg:p-8">
            <div class="admin-main-container max-w-7xl mx-auto space-y-6">
                <!-- Session Alerts & Validation Errors -->
                @include('admin.partials.alerts')
                @include('admin.partials.errors')

                <!-- Yield Content -->
                @yield('content')
            </div>
        </main>
    </div>

    @stack('scripts')
</body>
</html>
