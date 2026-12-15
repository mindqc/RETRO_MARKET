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

    <style>
        .admin-filter-card{background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:12px 16px;display:flex;flex-direction:column;gap:10px}
        .quick-filter-pills{display:flex;flex-wrap:wrap;align-items:center;gap:6px}
        .quick-filter-pill{display:inline-flex;align-items:center;gap:6px;height:30px;padding:0 12px;border-radius:9999px;border:1px solid #E2E8F0;background:#F8FAFC;color:#475569;font-size:12px;font-weight:600;line-height:1;white-space:nowrap;text-decoration:none;transition:all .15s ease}
        .quick-filter-pill:hover{background:#F1F5F9;border-color:#CBD5E1;color:#0F172A}
        .quick-filter-pill.is-active{background:#148F68;border-color:#148F68;color:#fff}
        .quick-filter-pill.is-active:hover{background:#0F7655;border-color:#0F7655;color:#fff}
        .quick-filter-pill-count{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;padding:0 5px;border-radius:9999px;font-size:11px;font-weight:600;font-variant-numeric:tabular-nums;background:#E2E8F0;color:#475569}
        .quick-filter-pill.is-active .quick-filter-pill-count{background:rgba(255,255,255,.22);color:#fff}
        .admin-filter-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
        .admin-filter-search{position:relative;flex:1 1 220px;min-width:190px}
        .admin-filter-search-icon{position:absolute;left:10px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:#64748B;pointer-events:none}
        .admin-filter-input,.admin-filter-date,.admin-filter-select{height:36px;border:1px solid #E2E8F0;border-radius:8px;background:#fff;color:#0F172A;font-size:13px;line-height:1.25;padding:0 10px;transition:border-color .15s ease,box-shadow .15s ease}
        .admin-filter-input::placeholder{color:#94A3B8}
        .admin-filter-input:focus,.admin-filter-date:focus,.admin-filter-select:focus{outline:none;border-color:#148F68;box-shadow:0 0 0 2px rgba(20,143,104,.16)}
        .admin-filter-search .admin-filter-input{width:100%;padding-left:32px;padding-right:10px}
        .admin-filter-date-group{display:inline-flex;align-items:center;gap:5px;flex:0 0 auto}
        .admin-filter-date-label{font-size:11px;font-weight:600;color:#64748B;white-space:nowrap}
        .admin-filter-date{width:132px;padding:0 8px;font-variant-numeric:tabular-nums}
        .admin-filter-select{flex:0 0 auto;min-width:120px;max-width:185px}
        .admin-filter-select-sort{width:116px;min-width:116px}
        .admin-filter-btn{display:inline-flex;align-items:center;justify-content:center;height:36px;padding:0 14px;border-radius:8px;background:#148F68;border:1px solid #148F68;color:#fff;font-size:13px;font-weight:600;white-space:nowrap;cursor:pointer;flex:0 0 auto;transition:background-color .15s ease}
        .admin-filter-btn:hover{background:#0F7655;border-color:#0F7655}
        .admin-filter-reset{display:inline-flex;align-items:center;justify-content:center;height:36px;padding:0 12px;border-radius:8px;background:#fff;border:1px solid #E2E8F0;color:#475569;font-size:13px;font-weight:600;white-space:nowrap;text-decoration:none;flex:0 0 auto;transition:all .15s ease}
        .admin-filter-reset:hover{background:#F8FAFC;border-color:#CBD5E1;color:#0F172A}
        @media (max-width:767px) {
            .admin-filter-search { flex: 1 1 100%; }
            .admin-filter-date-group { flex: 1 1 calc(50% - 4px); }
            .admin-filter-date { width: 100%; min-width: 0; }
            .admin-filter-select, .admin-filter-select-sort { flex: 1 1 140px; max-width: none; }
        }
    </style>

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
