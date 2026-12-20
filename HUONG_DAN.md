# MỘC STUDIO — Web Bán Hàng & Quản Trị (PHP + MySQL)

Dự án đã được **đổi tên toàn bộ file sang tiếng Việt không dấu** (dễ tìm, dễ sửa và không lỗi đường dẫn trên Apache/Laragon), **Việt hóa các ghi chú (comment)** trong mã nguồn, và bổ sung 2 tính năng mới:
1. **Chuyển đổi chế độ Sáng / Tối** (lưu bằng `localStorage`, đồng bộ cả trang bán hàng và trang quản trị).
2. **Nút Chỉ đường / Dẫn đường Google Maps** (bấm vào mở sang tab mới, tự lấy vị trí hiện tại để dẫn đường tới cửa hàng).

## 1. Cách chạy dự án trên Laragon / XAMPP

1. Giải nén thư mục dự án vào `C:\laragon\www\moc_studio` (hoặc `C:\xampp\htdocs\moc_studio`).
2. Bật **Apache** và **MySQL** (**Start All** trên Laragon).
3. Chạy trình cài đặt 1 chạm:
   - `http://localhost/moc_studio/cai_dat_csdl.php`
4. Mở trang:
   - **Trang bán hàng:** `http://localhost/moc_studio/` *(tự mở `trang_chu.html`)*
   - **Trang quản trị Admin:** `http://localhost/moc_studio/quan_tri/` *(tự mở `trang_chu_quan_tri.php`)*

> Cấu hình kết nối MySQL nằm tại `cau_hinh/ket_noi_csdl.php`. Nếu muốn mở nhanh giao diện không cần MySQL, bạn chỉ cần mở trực tiếp file `trang_chu.html`.

## 2. Tài khoản mẫu sau khi chạy `cai_dat_csdl.php`

- **Quản trị viên (Admin):** `admin@mocstudio.vn` — Mật khẩu: `admin123`
- **Khách hàng mẫu:** `khach@mocstudio.vn` — Mật khẩu: `123456`

## 3. Cách chỉnh nhanh 2 tính năng mới

- **Đổi địa chỉ / tọa độ Google Maps:** mở file `du_lieu_mau.js`, tìm mục `storeLocation` và sửa `address`, `lat`, `lng`. Cả nút **Chỉ đường** trên Header và link ở Footer đều tự động cập nhật.
- **Đổi màu chế độ Sáng / Tối:** mở file `giao_dien.css` (trang bán hàng) hoặc `quan_tri/giao_dien_quan_tri.css` (trang quản trị), chỉnh các biến màu trong khối `:root` (nền sáng) và `html[data-theme="dark"]` (nền tối).

## 4. Bảng đối chiếu tên file mới & cũ

| Tên mới (tiếng Việt) | Tên cũ | Chức năng |
|---|---|---|
| `trang_chu.html` | `index.html` | Trang bán hàng chính |
| `giao_dien.css` | `styles.css` | Giao diện CSS cửa hàng & Sáng/Tối |
| `du_lieu_mau.js` | `data.js` | Cấu hình cửa hàng, địa chỉ Google Maps & sản phẩm mẫu |
| `xu_ly_cua_hang.js` | `app.js` | Xử lý tìm kiếm, giỏ hàng, thanh toán, Sáng/Tối & Google Maps |
| `cai_dat_csdl.php` | `setup.php` | Cài đặt tự động cơ sở dữ liệu MySQL |
| `cau_hinh/ket_noi_csdl.php` | `config/db.php` | Thông số kết nối PDO MySQL |
| `co_so_du_lieu/cau_truc_bang.sql` | `database/schema.sql` | Lược đồ tạo database và 5 bảng dữ liệu |
| `ham_dung_chung/ho_tro.php` | `includes/helpers.php` | Hàm tiện ích PHP (Session, CSRF, VNĐ, upload ảnh) |
| `api/khoi_tao_du_lieu.php` | `api/bootstrap.php` | API tải sản phẩm, voucher, người dùng khi mở trang |
| `api/tai_khoan.php` | `api/auth.php` | API đăng ký, đăng nhập, đăng xuất, cập nhật hồ sơ |
| `api/don_hang.php` | `api/orders.php` | API lịch sử đơn và tạo đơn hàng mới |
| `quan_tri/giao_dien_quan_tri.css` | `admin/admin.css` | CSS trang quản trị & Sáng/Tối |
| `quan_tri/khung_giao_dien.php` | `admin/layout.php` | Header, Sidebar, Footer & nút Sáng/Tối Admin |
| `quan_tri/trang_chu_quan_tri.php` | `admin/index.php` | Bảng điều khiển tổng quan Admin |
| `quan_tri/dang_nhap.php` | `admin/login.php` | Đăng nhập quản trị |
| `quan_tri/dang_xuat.php` | `admin/logout.php` | Đăng xuất quản trị |
| `quan_tri/san_pham.php` | `admin/products.php` | Quản lý sản phẩm & giá bán |
| `quan_tri/ma_giam_gia.php` | `admin/vouchers.php` | Quản lý voucher theo mùa |
| `quan_tri/tai_khoan.php` | `admin/users.php` | Quản lý tài khoản & phân quyền |
| `quan_tri/don_hang.php` | `admin/orders.php` | Quản lý đơn hàng |
| `tai_nguyen/hinh_anh/` | `assets/images/` | Ảnh sản phẩm có sẵn |
| `tai_nguyen/tai_len/` | `assets/uploads/` | Thư mục lưu ảnh tải lên từ Admin |
| `HUONG_DAN.md` | `README.md` | Tài liệu hướng dẫn sử dụng |
