#Requires -Version 5.1
<#
.SYNOPSIS
    Script cài đặt tự động môi trường chạy cục bộ cho dự án izithrift (RETRO_MARKET).
.DESCRIPTION
    Kiểm tra công cụ cần thiết (PHP, Composer, Flutter), cấu hình Backend Laravel,
    khởi tạo Database & dữ liệu mẫu (idempotent) và tải gói cho Flutter Mobile/Web.
#>

$ErrorActionPreference = "Stop"
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$RootDir    = Split-Path -Parent $MyInvocation.MyCommand.Path
$BackendDir = Join-Path $RootDir "backend"
$MobileDir  = Join-Path $RootDir "mobile"

function Write-Step {
    param([string]$Step, [string]$Message)
    Write-Host ""
    Write-Host "[$Step] $Message" -ForegroundColor Cyan
}

function Write-Ok {
    param([string]$Message)
    Write-Host "  [OK] $Message" -ForegroundColor Green
}

function Write-Warn {
    param([string]$Message)
    Write-Host "  [LƯU Ý] $Message" -ForegroundColor Yellow
}

function Write-Err {
    param([string]$Message)
    Write-Host "  [LỖI] $Message" -ForegroundColor Red
}

function Assert-Command {
    param([string]$Name, [string]$InstallHint)
    if (-not (Get-Command $Name -ErrorAction SilentlyContinue)) {
        Write-Err "Không tìm thấy lệnh '$Name' trong PATH."
        Write-Host "  Hướng dẫn: $InstallHint" -ForegroundColor Yellow
        exit 1
    }
}

function Invoke-Native {
    param(
        [string]$Executable,
        [string[]]$Arguments,
        [string]$ErrorHint = ""
    )
    & $Executable @Arguments
    if ($LASTEXITCODE -ne 0) {
        Write-Err "Lệnh '$Executable $($Arguments -join ' ')' thất bại với mã lỗi $LASTEXITCODE."
        if ($ErrorHint) {
            Write-Warn $ErrorHint
        }
        exit $LASTEXITCODE
    }
}

Write-Host "=================================================================" -ForegroundColor Magenta
Write-Host "   IZITHRIFT (RETRO MARKET) - CÀI ĐẶT MÔI TRƯỜNG TỰ ĐỘNG         " -ForegroundColor Magenta
Write-Host "=================================================================" -ForegroundColor Magenta

# ------------------------------------------------------------------------------
# BƯỚC 1: Kiểm tra công cụ bắt buộc (php, composer, flutter)
# ------------------------------------------------------------------------------
Write-Step "1/7" "Kiểm tra công cụ môi trường (php, composer, flutter)..."

Assert-Command -Name "php"      -InstallHint "Cài đặt PHP >= 8.2 (khuyến nghị 8.3+) và thêm vào biến môi trường PATH."
Assert-Command -Name "composer" -InstallHint "Cài đặt Composer từ https://getcomposer.org/download/."
Assert-Command -Name "flutter"  -InstallHint "Cài đặt Flutter SDK từ https://docs.flutter.dev/get-started/install/windows và thêm flutter\bin vào PATH."

$phpVersion = (& php -r "echo PHP_VERSION;")
Write-Ok "PHP: $phpVersion"
Write-Ok "Composer: $((& composer --version) | Select-Object -First 1)"
Write-Ok "Flutter: $((& flutter --version) | Select-Object -First 1)"

if (-not (Test-Path $BackendDir)) {
    Write-Err "Không tìm thấy thư mục backend tại: $BackendDir"
    exit 1
}
if (-not (Test-Path $MobileDir)) {
    Write-Err "Không tìm thấy thư mục mobile tại: $MobileDir"
    exit 1
}

try {
    # --------------------------------------------------------------------------
    # BƯỚC 2: Chuẩn bị file backend/.env
    # --------------------------------------------------------------------------
    Write-Step "2/7" "Kiểm tra file cấu hình backend/.env..."
    Set-Location $BackendDir

    $EnvFile        = Join-Path $BackendDir ".env"
    $EnvExampleFile = Join-Path $BackendDir ".env.example"

    if (-not (Test-Path $EnvFile)) {
        if (-not (Test-Path $EnvExampleFile)) {
            Write-Err "Không tìm thấy file backend/.env.example để sao chép."
            exit 1
        }
        Copy-Item -Path $EnvExampleFile -Destination $EnvFile
        Write-Ok "Đã tạo backend/.env từ backend/.env.example."
        Write-Warn "Hãy kiểm tra lại cấu hình PostgreSQL trong backend/.env (DB_PORT=5432 hoặc 5433, DB_DATABASE=retromarket_db, DB_USERNAME, DB_PASSWORD)."
    } else {
        Write-Ok "Đã tồn tại backend/.env (giữ nguyên cấu hình hiện tại)."
    }

    # --------------------------------------------------------------------------
    # BƯỚC 3: Cài đặt thư viện PHP Backend
    # --------------------------------------------------------------------------
    Write-Step "3/7" "Cài đặt dependencies cho Laravel Backend (composer install)..."
    Invoke-Native -Executable "composer" -Arguments @("install", "--no-interaction", "--prefer-dist")
    Write-Ok "Hoàn tất composer install."

    # --------------------------------------------------------------------------
    # BƯỚC 4: Sinh APP_KEY nếu đang trống
    # --------------------------------------------------------------------------
    Write-Step "4/7" "Kiểm tra APP_KEY trong backend/.env..."
    $envLines = Get-Content -Path $EnvFile -Encoding UTF8
    $appKeyLine = $envLines | Where-Object { $_ -match '^\s*APP_KEY=' } | Select-Object -First 1
    $appKeyValue = ""
    if ($appKeyLine) {
        $appKeyValue = ($appKeyLine -replace '^\s*APP_KEY=', '').Trim()
    }

    if ([string]::IsNullOrWhiteSpace($appKeyValue)) {
        Invoke-Native -Executable "php" -Arguments @("artisan", "key:generate", "--ansi")
        Write-Ok "Đã sinh APP_KEY mới."
    } else {
        Write-Ok "APP_KEY đã tồn tại — bỏ qua key:generate để giữ nguyên phiên đăng nhập."
    }

    # --------------------------------------------------------------------------
    # BƯỚC 5: Tạo symlink storage (bỏ qua an toàn nếu đã tồn tại)
    # --------------------------------------------------------------------------
    Write-Step "5/7" "Tạo liên kết lưu trữ (php artisan storage:link)..."
    $publicStoragePath = Join-Path $BackendDir "public\storage"
    if (Test-Path $publicStoragePath) {
        Write-Ok "Liên kết public/storage đã tồn tại — bỏ qua."
    } else {
        & php artisan storage:link 2>&1 | Out-Host
        if ($LASTEXITCODE -eq 0) {
            Write-Ok "Đã tạo liên kết public/storage thành công."
        } else {
            Write-Warn "Không thể tạo symlink mới (có thể liên kết đã tồn tại hoặc cần quyền Developer Mode/Admin trên Windows). Tiếp tục cài đặt..."
        }
    }

    # --------------------------------------------------------------------------
    # BƯỚC 6: Chạy migration, seed dữ liệu mẫu và dọn cache
    # --------------------------------------------------------------------------
    Write-Step "6/7" "Khởi tạo cơ sở dữ liệu & dữ liệu mẫu (migrate --seed)..."
    Invoke-Native -Executable "php" -Arguments @("artisan", "migrate", "--seed") `
        -ErrorHint "Kiểm tra PostgreSQL đã chạy chưa, đã tạo database 'retromarket_db' chưa, và kiểm tra lại DB_PORT (5432/5433) cùng DB_PASSWORD trong backend/.env rồi chạy lại .\setup.ps1."

    Invoke-Native -Executable "php" -Arguments @("artisan", "optimize:clear")
    Write-Ok "Đã hoàn tất migrate --seed và dọn cache cấu hình."

    # --------------------------------------------------------------------------
    # BƯỚC 7: Cài đặt gói Flutter
    # --------------------------------------------------------------------------
    Write-Step "7/7" "Cài đặt dependencies cho Flutter (flutter pub get)..."
    Set-Location $MobileDir
    Invoke-Native -Executable "flutter" -Arguments @("pub", "get")
    Write-Ok "Hoàn tất flutter pub get."
}
finally {
    Set-Location $RootDir
}

# ------------------------------------------------------------------------------
# BẢNG TỔNG HỢP THÔNG TIN TRUY CẬP & TÀI KHOẢN DEMO
# ------------------------------------------------------------------------------
Write-Host ""
Write-Host "=================================================================" -ForegroundColor Green
Write-Host "   CÀI ĐẶT HOÀN TẤT THÀNH CÔNG!                                  " -ForegroundColor Green
Write-Host "=================================================================" -ForegroundColor Green
Write-Host ""
Write-Host "1. ĐƯỜNG DẪN TRUY CẬP CỤC BỘ" -ForegroundColor Yellow
Write-Host "   - Web Admin & API : http://127.0.0.1:8000/admin"
Write-Host "   - Ứng dụng Flutter: http://localhost:3001"
Write-Host "   - Mã PIN Admin    : 123456 (cấu hình tại ADMIN_SECURITY_PIN trong backend/.env)"
Write-Host ""
Write-Host "2. TÀI KHOẢN DEMO MẶC ĐỊNH (TỪ DatabaseSeeder / PlatformAndUsersSeeder)" -ForegroundColor Yellow
Write-Host "   +----------------------+--------------------------------+-------------+"
Write-Host "   | Vai trò              | Email                          | Mật khẩu    |"
Write-Host "   +----------------------+--------------------------------+-------------+"
Write-Host "   | Admin                | admin@izithrift.local          | Retro@2026  |"
Write-Host "   | Moderator            | moderator@izithrift.local      | Retro@2026  |"
Write-Host "   | Support              | support@izithrift.local        | Retro@2026  |"
Write-Host "   | Seller (Nhà Gấu)     | gau.vintage@izithrift.local    | Retro@2026  |"
Write-Host "   | Seller (Retro Lab)   | retrolab.sg@izithrift.local    | Retro@2026  |"
Write-Host "   | Seller (Shop demo)   | 23520977@gmail.com             | 12345678    |"
Write-Host "   | Buyer (Ngọc Linh)    | buyer.linh@izithrift.local     | Retro@2026  |"
Write-Host "   | Buyer (Tuấn Kiệt)    | buyer.kiet@izithrift.local     | Retro@2026  |"
Write-Host "   | Buyer (Demo cố định) | 23520310@gmail.com             | 12345678    |"
Write-Host "   +----------------------+--------------------------------+-------------+"
Write-Host ""
Write-Host "3. LỆNH KHỞI CHẠY HÀNG NGÀY (Mở 2 cửa sổ terminal song song)" -ForegroundColor Yellow
Write-Host "   - Terminal 1 (Backend): cd backend; php artisan serve --host=127.0.0.1 --port=8000"
Write-Host "   - Terminal 2 (Flutter): cd mobile; flutter run -d chrome --web-port=3001"
Write-Host ""
Write-Host "Xem thêm hướng dẫn chi tiết và xử lý lỗi tại file: HUONG_DAN_KHOI_CHAY.md" -ForegroundColor Cyan
