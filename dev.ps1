<#
.SYNOPSIS
    Khoi dong nhanh moi truong phat trien cuc bo cho Retro Market (izithrift):
    Docker (PostgreSQL, Redis, Mailpit) + Laravel API & Admin (8000) + Flutter Web (3001) + ngrok.

.DESCRIPTION
    Dat file nay tai thu muc goc du an RETRO_MARKET (cung cap voi backend/, mobile/, docker-compose.yml).

.PARAMETER Release
    Chay Flutter Web o che do Demo (Release) voi co --release de tang toc do trinh dien.

.PARAMETER Pull
    Tu dong chay git pull origin main truoc khi khoi dong cac dich vu.

.PARAMETER WebServer
    Chay Flutter bang -d web-server thay vi tu mo cua so Chrome moi (-d chrome).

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

# Cau hinh ngrok (uu tien port 3001 cho Flutter Web)
$NgrokDomain = "subject-breath-undertow.ngrok-free.dev"
$NgrokPort   = 3001

# Xac dinh duong dan goc dua tren vi tri dat file dev.ps1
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
    Write-Host "[CANH BAO] $Message" -ForegroundColor Yellow
}

function Write-Err($Message) {
    Write-Host "[LOI] $Message" -ForegroundColor Red
}

function Test-PortInUse([int]$Port) {
    $conn = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    return ($null -ne $conn)
}

Write-Host "==================================================" -ForegroundColor Magenta
Write-Host "  RETRO MARKET (izithrift) - Local Dev Launcher" -ForegroundColor Magenta
Write-Host "==================================================" -ForegroundColor Magenta

# 1. Kiem tra cau truc thu muc
if (-not (Test-Path $BackendDir) -or -not (Test-Path $MobileDir)) {
    Write-Err "Khong tim thay thu muc backend hoac mobile tai: $RootDir"
    Write-Host "Hay dat file dev.ps1 ngay tai thu muc goc cua du an RETRO_MARKET."
    exit 1
}

# 2. Tuy chon dong bo code moi nhat tu GitHub
if ($Pull) {
    Write-Step "Dang dong bo code moi nhat tu GitHub (git pull origin main)..."
    Push-Location $RootDir
    try {
        git pull origin main
        Write-Ok "Da cap nhat code moi nhat."
    } finally {
        Pop-Location
    }
}

# 3. Kiem tra file backend\.env
if (-not (Test-Path $EnvFile)) {
    Write-Warn "Chua tim thay file backend\.env."
    $EnvExample = Join-Path $BackendDir ".env.example"
    if (Test-Path $EnvExample) {
        Write-Host "Dang tu dong tao backend\.env tu .env.example va sinh APP_KEY..."
        Copy-Item $EnvExample $EnvFile
        Push-Location $BackendDir
        try {
            php artisan key:generate
            php artisan config:clear
            Write-Ok "Da tao .env va sinh APP_KEY. Hay dam bao DB_CONNECTION=pgsql trong backend\.env."
        } finally {
            Pop-Location
        }
    } else {
        Write-Err "Khong tim thay ca .env lan .env.example trong thu muc backend."
        exit 1
    }
}

# 4. Kiem tra va khoi dong Docker (PostgreSQL, Redis, Mailpit)
Write-Step "Kiem tra va khoi dong Docker Compose (PostgreSQL, Redis, Mailpit)..."
try {
    docker info *>$null
} catch {
    Write-Err "Docker chua chay. Hay mo Docker Desktop truoc roi chay lai .\dev.ps1."
    exit 1
}

Push-Location $RootDir
try {
    docker compose up -d
    Write-Ok "Cac container Docker da san sang."
} finally {
    Pop-Location
}

# 5. Xoa sach cache Laravel va khoi dong Laravel API Server (cong 8000) trong cua so PowerShell rieng
Write-Step "Xoa cache Laravel (php artisan optimize:clear)..."
Push-Location $BackendDir
try {
    php artisan optimize:clear
    Write-Ok "Da xoa sach cache route/view/config cua Laravel."
} finally {
    Pop-Location
}

Write-Step "Kiem tra Laravel API Server (http://127.0.0.1:8000)..."
if (Test-PortInUse -Port 8000) {
    Write-Warn "Cong 8000 dang co tien trinh chay san. Bo qua buoc mo Laravel moi."
} else {
    $SafeBackendDir = $BackendDir -replace "'", "''"
    $LaravelCmd = "Set-Location -LiteralPath '$SafeBackendDir'; Write-Host '=== LARAVEL API (127.0.0.1:8000) ===' -ForegroundColor Green; php artisan serve --host=127.0.0.1 --port=8000"
    Start-Process powershell -ArgumentList "-NoExit", "-Command", $LaravelCmd
    Write-Ok "Da mo cua so Laravel API tren cong 8000."
}

# 6. Doi cong 8000 san sang va tu dong mo Web Admin tren trinh duyet
Write-Step "Dang kiem tra cong 8000 de mo Web Admin (http://127.0.0.1:8000/admin)..."
$LaravelReady = $false
for ($i = 0; $i -lt 15; $i++) {
    if (Test-PortInUse -Port 8000) {
        $LaravelReady = $true
        break
    }
    Start-Sleep -Seconds 1
}

if ($LaravelReady) {
    Start-Process "http://127.0.0.1:8000/admin"
    Write-Ok "Da mo Web Admin tren trinh duyet: http://127.0.0.1:8000/admin"
} else {
    Write-Warn "Cong 8000 khoi dong cham hon du kien. Ban co the mo thu cong: http://127.0.0.1:8000/admin"
}

# 7. Khoi dong Flutter Web (cong 3001) trong cua so PowerShell rieng
$FlutterModeLabel = if ($Release) { "Demo (Release)" } else { "Debug (Hot Reload / Hot Restart)" }
Write-Step "Kiem tra Flutter Web (http://localhost:3001) - Che do: $FlutterModeLabel..."
if (Test-PortInUse -Port 3001) {
    Write-Warn "Cong 3001 dang co tien trinh chay san. Bo qua buoc mo Flutter moi."
} else {
    $TargetDevice = if ($WebServer) { "web-server" } else { "chrome" }
    $SafeMobileDir = $MobileDir -replace "'", "''"
    if ($Release) {
        Write-Host "[INFO] Dang khoi dong Flutter Web o che do Demo (Release)..." -ForegroundColor Yellow
        $FlutterCmd = "Set-Location -LiteralPath '$SafeMobileDir'; Write-Host '=== FLUTTER WEB (localhost:3001) - CHE DO DEMO (RELEASE) ===' -ForegroundColor Yellow; flutter run -d $TargetDevice --web-port 3001 --release"
    } else {
        $FlutterCmd = "Set-Location -LiteralPath '$SafeMobileDir'; Write-Host '=== FLUTTER WEB (localhost:3001) - Nhan R (viet hoa) de Hot Restart ===' -ForegroundColor Cyan; flutter run -d $TargetDevice --web-port 3001"
    }
    Start-Process powershell -ArgumentList "-NoExit", "-Command", $FlutterCmd
    Write-Ok "Da mo cua so Flutter Web tren cong 3001 (device: $TargetDevice, che do: $FlutterModeLabel)."
}

# 8. Tu dong bat ngrok trong cua so PowerShell rieng (uu tien ngrok.exe o thu muc goc, sau do moi tim trong PATH)
Write-Step "Kiem tra va khoi dong ngrok (https://$NgrokDomain -> cong $NgrokPort)..."
$NgrokStarted = $false
$LocalNgrok = Join-Path $PSScriptRoot "ngrok.exe"

if (Test-Path $LocalNgrok) {
    $NgrokScript = "Write-Host '=== NGROK TUNNEL (https://$NgrokDomain -> localhost:$NgrokPort) ===' -ForegroundColor Magenta; & `"$LocalNgrok`" http --url=$NgrokDomain $NgrokPort"
    $EncodedNgrokCmd = [Convert]::ToBase64String([Text.Encoding]::Unicode.GetBytes($NgrokScript))
    Start-Process powershell -ArgumentList "-NoExit", "-EncodedCommand", $EncodedNgrokCmd
    $NgrokStarted = $true
    Write-Ok "Da mo cua so ngrok tu thu muc goc cho cong $NgrokPort. Link cong khai: https://$NgrokDomain"
} else {
    $NgrokCommand = Get-Command ngrok -ErrorAction SilentlyContinue
    if ($null -ne $NgrokCommand) {
        $NgrokScript = "Write-Host '=== NGROK TUNNEL (https://$NgrokDomain -> localhost:$NgrokPort) ===' -ForegroundColor Magenta; ngrok http --url=$NgrokDomain $NgrokPort"
        $EncodedNgrokCmd = [Convert]::ToBase64String([Text.Encoding]::Unicode.GetBytes($NgrokScript))
        Start-Process powershell -ArgumentList "-NoExit", "-EncodedCommand", $EncodedNgrokCmd
        $NgrokStarted = $true
        Write-Ok "Da mo cua so ngrok tu PATH cho cong $NgrokPort. Link cong khai: https://$NgrokDomain"
    } else {
        Write-Warn "Khong tim thay ngrok.exe tai thu muc goc va khong co lenh ngrok trong PATH. Bo qua buoc bat ngrok."
    }
}

Write-Host "`n==================================================" -ForegroundColor Green
Write-Host "  HOAN TAT KHOI DONG MOI TRUONG DEV!" -ForegroundColor Green
Write-Host "  - Che do App  : $FlutterModeLabel" -ForegroundColor White
Write-Host "  - Laravel API : http://127.0.0.1:8000/api/v1/home" -ForegroundColor White
Write-Host "  - Admin Web   : http://127.0.0.1:8000/admin" -ForegroundColor White
Write-Host "  - Flutter Web : http://localhost:3001" -ForegroundColor White
if ($NgrokStarted) {
    Write-Host "  - Ngrok URL   : https://$NgrokDomain (port $NgrokPort)" -ForegroundColor White
} else {
    Write-Host "  - Ngrok URL   : Khong tim thay ngrok.exe tai thu muc goc hoac trong PATH" -ForegroundColor Yellow
}
Write-Host "  - Mailpit     : http://localhost:8025" -ForegroundColor White
Write-Host "==================================================" -ForegroundColor Green
