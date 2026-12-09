<#
.SYNOPSIS
    Khởi động nhanh môi trường phát triển cục bộ cho Retro Market (izithrift):
    Docker (PostgreSQL, Redis, Mailpit) + Laravel API (8000) + Flutter Web (3001).

.DESCRIPTION
    Đặt file này tại thư mục gốc dự án RETRO_MARKET (cùng cấp với backend/, mobile/, docker-compose.yml).

.PARAMETER Pull
    Tự động chạy `git pull origin main` trước khi khởi động các dịch vụ.

.PARAMETER WebServer
    Chạy Flutter bằng `-d web-server` thay vì tự mở cửa sổ Chrome mới (`-d chrome`).

.PARAMETER Release
    Chạy Flutter Web ở chế độ Demo (Release) với cờ `--release` để tăng tốc độ trình diễn.

.EXAMPLE
    .\dev.ps1
    .\dev.ps1 -Release
    .\dev.ps1 -Pull
    .\dev.ps1 -WebServer
#>

param(
    [switch]$Release,
    [switch]$Pull,
    [switch]$WebServer
)

$ErrorActionPreference = "Stop"

# Xác định đường dẫn gốc dựa trên vị trí đặt file dev.ps1 (an toàn với đường dẫn có dấu tiếng Việt / khoảng trắng)
$RootDir    = $PSScriptRoot
$BackendDir = Join-Path $RootDir "backend"
$MobileDir  = Join-Path $RootDir "mobile"
$EnvFile    = Join-Path $BackendDir ".env"

function Write-Step($Message) {
    Write-Host "`n==> $Message" -ForegroundColor Cyan
}

function Write-Ok($Message) {
    Write-Host "[OK] $Message" -ForegroundColor Green
}

function Write-Warn($Message) {
    Write-Host "[CẢNH BÁO] $Message" -ForegroundColor Yellow
}

function Write-Err($Message) {
    Write-Host "[LỖI] $Message" -ForegroundColor Red
}

function Test-PortInUse([int]$Port) {
    $conn = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    return ($null -ne $conn)
}

Write-Host "==================================================" -ForegroundColor Magenta
Write-Host "  RETRO MARKET (izithrift) - Local Dev Launcher" -ForegroundColor Magenta
Write-Host "==================================================" -ForegroundColor Magenta

# 1. Kiểm tra cấu trúc thư mục
if (-not (Test-Path $BackendDir) -or -not (Test-Path $MobileDir)) {
    Write-Err "Không tìm thấy thư mục 'backend' hoặc 'mobile' tại: $RootDir"
    Write-Host "Hãy đặt file dev.ps1 ngay tại thư mục gốc của dự án RETRO_MARKET."
    exit 1
}

# 2. Tùy chọn đồng bộ code mới nhất từ GitHub
if ($Pull) {
    Write-Step "Đang đồng bộ code mới nhất từ GitHub (git pull origin main)..."
    Push-Location $RootDir
    try {
        git pull origin main
        Write-Ok "Đã cập nhật code mới nhất."
    } finally {
        Pop-Location
    }
}

# 3. Kiểm tra file backend\.env
if (-not (Test-Path $EnvFile)) {
    Write-Warn "Chưa tìm thấy file backend\.env."
    $EnvExample = Join-Path $BackendDir ".env.example"
    if (Test-Path $EnvExample) {
        Write-Host "Đang tự động tạo backend\.env từ .env.example và sinh APP_KEY..."
        Copy-Item $EnvExample $EnvFile
        Push-Location $BackendDir
        try {
            php artisan key:generate
            php artisan config:clear
            Write-Ok "Đã tạo .env và sinh APP_KEY. Hãy đảm bảo DB_CONNECTION=pgsql trong backend\.env."
        } finally {
            Pop-Location
        }
    } else {
        Write-Err "Không tìm thấy cả .env lẫn .env.example trong thư mục backend."
        exit 1
    }
}

# 4. Kiểm tra và khởi động Docker (PostgreSQL, Redis, Mailpit)
Write-Step "Kiểm tra và khởi động Docker Compose (PostgreSQL, Redis, Mailpit)..."
try {
    docker info *>$null
} catch {
    Write-Err "Docker chưa chạy. Hãy mở Docker Desktop trước rồi chạy lại .\dev.ps1."
    exit 1
}

Push-Location $RootDir
try {
    docker compose up -d
    Write-Ok "Các container Docker đã sẵn sàng."
} finally {
    Pop-Location
}

# 5. Xóa sạch cache Laravel và khởi động Laravel API Server (cổng 8000) trong cửa sổ PowerShell riêng
Write-Step "Xóa cache Laravel (php artisan optimize:clear)..."
Push-Location $BackendDir
try {
    php artisan optimize:clear
    Write-Ok "Đã xóa sạch cache route/view/config của Laravel."
} finally {
    Pop-Location
}

Write-Step "Kiểm tra Laravel API Server (http://127.0.0.1:8000)..."
if (Test-PortInUse -Port 8000) {
    Write-Warn "Cổng 8000 đang có tiến trình chạy sẵn. Bỏ qua bước mở Laravel mới."
} else {
    $LaravelCmd = "Set-Location -LiteralPath '$BackendDir'; Write-Host '=== LARAVEL API (127.0.0.1:8000) ===' -ForegroundColor Green; php artisan serve --host=127.0.0.1 --port=8000"
    Start-Process powershell -ArgumentList "-NoExit", "-Command", $LaravelCmd
    Write-Ok "Đã mở cửa sổ Laravel API trên cổng 8000."
    Start-Sleep -Seconds 2
}

# 6. Khởi động Flutter Web (cổng 3001) trong cửa sổ PowerShell riêng
$FlutterModeLabel = if ($Release) { "Demo (Release)" } else { "Debug (Hot Reload / Hot Restart)" }
Write-Step "Kiểm tra Flutter Web (http://localhost:3001) - Chế độ: $FlutterModeLabel..."
if (Test-PortInUse -Port 3001) {
    Write-Warn "Cổng 3001 đang có tiến trình chạy sẵn. Bỏ qua bước mở Flutter mới."
} else {
    $TargetDevice = if ($WebServer) { "web-server" } else { "chrome" }
    if ($Release) {
        Write-Host "[INFO] Đang khởi động Flutter Web ở chế độ Demo (Release)..." -ForegroundColor Yellow
        $FlutterCmd = "Set-Location -LiteralPath '$MobileDir'; Write-Host '=== FLUTTER WEB (localhost:3001) - CHẾ ĐỘ DEMO (RELEASE) ===' -ForegroundColor Yellow; flutter run -d $TargetDevice --web-port 3001 --release"
    } else {
        $FlutterCmd = "Set-Location -LiteralPath '$MobileDir'; Write-Host '=== FLUTTER WEB (localhost:3001) - Nhấn R (viết hoa) để Hot Restart ===' -ForegroundColor Cyan; flutter run -d $TargetDevice --web-port 3001"
    }
    Start-Process powershell -ArgumentList "-NoExit", "-Command", $FlutterCmd
    Write-Ok "Đã mở cửa sổ Flutter Web trên cổng 3001 (device: $TargetDevice, chế độ: $FlutterModeLabel)."
}

Write-Host "`n==================================================" -ForegroundColor Green
Write-Host "  HOÀN TẤT KHỞI ĐỘNG MÔI TRƯỜNG DEV!" -ForegroundColor Green
Write-Host "  - Chế độ App  : $FlutterModeLabel" -ForegroundColor White
Write-Host "  - Laravel API : http://127.0.0.1:8000/api/v1/home" -ForegroundColor White
Write-Host "  - Admin Web   : http://127.0.0.1:8000/admin" -ForegroundColor White
Write-Host "  - Flutter Web : http://localhost:3001" -ForegroundColor White
Write-Host "  - Mailpit     : http://localhost:8025" -ForegroundColor White
Write-Host "==================================================" -ForegroundColor Green
