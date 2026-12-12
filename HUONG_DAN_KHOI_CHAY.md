# Hướng Dẫn Cài Đặt & Khởi Chạy `izithrift` (Windows)

Tài liệu hướng dẫn ngắn gọn giúp thành viên mới cài đặt và khởi chạy toàn bộ hệ thống **izithrift** (Laravel Backend + Web Admin + Flutter Web) trên Windows.

---

## 1. Yêu cầu môi trường

Cài đặt sẵn các công cụ sau và đảm bảo đã thêm vào biến môi trường `PATH`:

- **PHP >= 8.2** (khuyến nghị PHP 8.3+, bật các extension `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`).
- **Composer** (trình quản lý gói PHP).
- **PostgreSQL** (khuyến nghị bản 15 – 18, kèm `psql` hoặc `pgAdmin`).
- **Flutter SDK** (hỗ trợ chạy Chrome Web) và trình duyệt **Google Chrome**.

### Cấu hình `php.ini` để tải lên video mở hộp (khiếu nại)

Mặc định PHP chỉ cho phép upload file tối đa `2M`. Để người mua/người bán tải lên được video bằng chứng khiếu nại không bị lỗi, hãy mở file `php.ini` (tìm đường dẫn bằng lệnh `php --ini`) và chỉnh 3 dòng sau:

```ini
upload_max_filesize = 64M
post_max_size = 80M
memory_limit = 256M
```

> Sau khi lưu `php.ini`, hãy tắt và mở lại terminal chạy `php artisan serve` để áp dụng cấu hình mới.

---

## 2. Cài đặt lần đầu (1 lệnh)

1. **Tạo cơ sở dữ liệu PostgreSQL** tên `retromarket_db` (dùng pgAdmin hoặc lệnh `psql`):
   ```sql
   CREATE DATABASE retromarket_db;
   ```
2. **Kiểm tra cấu hình kết nối DB** *(nếu PostgreSQL có mật khẩu hoặc chạy cổng khác `5432`)*:
   - Sao chép `backend\.env.example` thành `backend\.env` (nếu chưa làm bước này, `setup.ps1` sẽ tự tạo giúp bạn).
   - Cập nhật `DB_PORT` (`5432` hoặc `5433`), `DB_USERNAME`, và `DB_PASSWORD` trong `backend\.env`.
3. **Chạy script cài đặt tự động** bằng PowerShell tại thư mục gốc dự án:
   ```powershell
   .\setup.ps1
   ```

> Nếu PowerShell báo lỗi chặn chạy script (`ExecutionPolicy`), hãy chạy lệnh sau trước rồi chạy lại `.\setup.ps1`:
> ```powershell
> Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass
> ```

---

## 3. Khởi chạy ứng dụng hàng ngày

Mở **2 cửa sổ PowerShell song song** tại thư mục gốc dự án:

### Terminal 1 — Chạy Backend API & Web Admin (cổng `8000`)
```powershell
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```
- Truy cập Web Admin: **`http://127.0.0.1:8000/admin`**

### Terminal 2 — Chạy ứng dụng Flutter Web (cổng `3001`)
```powershell
cd mobile
flutter run -d chrome --web-port=3001
```
- Truy cập ứng dụng mua/bán: **`http://localhost:3001`**

### Các lệnh Artisan chạy tác vụ tự động (Escrow & Khiếu nại)
Chạy trong thư mục `backend` khi cần kích hoạt/kiểm thử luồng hẹn giờ:
```powershell
# Tự động hoàn tất đơn & giải ngân Escrow sau 3 ngày giao hàng
php artisan escrow:auto-release

# Tự động xử lý hồ sơ khiếu nại quá hạn trả hàng 6 ngày
php artisan disputes:expire-returns
```

---

## 4. Bảng tài khoản demo mặc định

Các tài khoản dưới đây được tạo tự động khi chạy `.\setup.ps1` (`php artisan migrate --seed` → `PlatformAndUsersSeeder`):

| Vai trò | Tên hiển thị | Email | Mật khẩu |
| :--- | :--- | :--- | :--- |
| **Admin** | Quản Trị Viên Tối Cao | `admin@izithrift.local` | `Retro@2026` |
| **Moderator** | Kiểm Duyệt Viên Minh Anh | `moderator@izithrift.local` | `Retro@2026` |
| **Support** | Hỗ Trợ Viên Hoàng Nam | `support@izithrift.local` | `Retro@2026` |
| **Seller (Shop)** | Tiệm Đồ Si Nhà Gấu | `gau.vintage@izithrift.local` | `Retro@2026` |
| **Seller (Shop)** | Sài Gòn Retro Lab | `retrolab.sg@izithrift.local` | `Retro@2026` |
| **Seller (Shop)** | Tiệm Nhỏ Trên Mây | `tiemnhamay@izithrift.local` | `Retro@2026` |
| **Seller (Demo)** | Nguyễn Hữu Phương Nam | `23520977@gmail.com` | `12345678` |
| **Buyer** | Nguyễn Ngọc Linh | `buyer.linh@izithrift.local` | `Retro@2026` |
| **Buyer** | Trần Tuấn Kiệt | `buyer.kiet@izithrift.local` | `Retro@2026` |
| **Buyer** | Lê Thanh Hà | `buyer.ha@izithrift.local` | `Retro@2026` |
| **Buyer (Demo)** | Nguyễn Minh Đức | `23520310@gmail.com` | `12345678` |

- **Mã PIN bảo mật Admin** (dùng khi giải ngân Escrow thủ công hoặc thao tác Công cụ Dev Demo): **`123456`** (đọc từ biến `ADMIN_SECURITY_PIN` trong `backend/.env`).
- *Lưu ý:* Tài khoản người dùng thường trên `izithrift` dùng chung 1 tài khoản cho cả hai vai trò **Người mua & Người bán**. Ngoài bộ trên, nếu nhóm có chạy thêm các seeder nhân sự riêng (`AdminUserSeeder`, `UpdateStaffAndDisputeDemoSeeder`, `UpdateStaffOperationsSeeder`), các tài khoản `admin@izithrift.vn`, `domixi@izithrift.vn`, `tusena@izithrift.vn`, `minhtk@izithrift.vn`, `phamcongdoan@izithrift.vn` đều dùng mật khẩu `12345678`.

---

## 5. Xử lý nhanh 4 lỗi thường gặp

1. **Lỗi kết nối PostgreSQL (`SQLSTATE[08006]` / Connection refused):**
   - Kiểm tra dịch vụ PostgreSQL đã khởi động trong Windows Services chưa.
   - Nếu máy cài nhiều phiên bản PostgreSQL, cổng thực tế thường là **`5433`** thay vì `5432`. Mở `backend/.env`, sửa `DB_PORT=5433` (và đúng `DB_PASSWORD`), rồi chạy `php artisan config:clear`.

2. **Lỗi `422 Unprocessable Content` hoặc thất bại khi upload video > 2MB:**
   - Do PHP mặc định giới hạn file tải lên là `2M`. Mở `php.ini` (xem đường dẫn qua `php --ini`), đặt `upload_max_filesize = 64M` và `post_max_size = 80M`, sau đó khởi động lại lệnh `php artisan serve`.

3. **Lỗi mất kết nối khi Hot Restart trên Flutter Web (`WipError` / Chrome Debug Service):**
   - Thường xảy ra khi bấm `R` (Hot Restart) nhiều lần hoặc đóng/chuyển tab Chrome debug.
   - Cách xử lý: nhấn `q` ở terminal Flutter để dừng hẳn, đóng cửa sổ Chrome debug cũ, rồi chạy lại `flutter run -d chrome --web-port=3001`.

4. **Muốn xóa toàn bộ dữ liệu cũ và làm sạch lại Database từ đầu:**
   - Chạy lệnh sau trong thư mục `backend` (chú ý lệnh này sẽ xóa sạch dữ liệu cũ và nạp lại bộ dữ liệu mẫu):
   ```powershell
   cd backend
   php artisan migrate:fresh --seed
   php artisan optimize:clear
   ```
