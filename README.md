# MỘC STUDIO — Demo Web Bán Hàng & Quản Trị Laragon (PHP + MySQL)

Dự án web bán hàng tối giản gồm **trang bán hàng tương tác mượt mà** và **trang quản trị Admin bằng PHP + MySQL (PDO)** tương thích trực tiếp với **Laragon** (đồng thời tự động dự phòng chế độ tĩnh bằng `localStorage` nếu mở file HTML không qua PHP).

## 1. Hướng dẫn cài đặt & chạy trên Laragon (Windows)

1. Copy toàn bộ thư mục dự án vào `C:\laragon\www\webblt`.
2. Mở **Laragon** và bấm **Start All** (chạy Apache/Nginx + MySQL).
3. Mở trình duyệt và truy cập trình cài đặt 1 chạm:
   - `http://webblt.test/setup.php` *(hoặc `http://localhost/webblt/setup.php`)*
4. `setup.php` sẽ tự tạo database `moc_studio` (`utf8mb4`), 5 bảng dữ liệu (`users`, `products`, `vouchers`, `orders`, `order_items`) và dữ liệu mẫu ban đầu.
5. Sau khi cài đặt xong, mở:
   - **Trang bán hàng:** `http://webblt.test/` *(hoặc `http://localhost/webblt/`)*
   - **Trang quản trị Admin:** `http://webblt.test/admin/index.php` *(hoặc `http://localhost/webblt/admin/index.php`)*

> Cấu hình kết nối MySQL mặc định của Laragon (`host: 127.0.0.1`, `user: root`, `pass: ''`, `dbname: moc_studio`) nằm tại [config/db.php](config/db.php). Có thể tự import [database/schema.sql](database/schema.sql) nếu muốn.

## 2. Tài khoản mẫu sau khi chạy `setup.php`

- **Quản trị viên (Admin):** `admin@mocstudio.vn` — Mật khẩu: `admin123`
- **Khách hàng mẫu:** `khach@mocstudio.vn` — Mật khẩu: `123456`

## 3. Tính năng quản trị Admin (`admin/`)

- **Tổng quan (`admin/index.php`):** Thống kê sản phẩm, tài khoản, voucher đang chạy, đơn hàng và doanh thu.
- **Sản phẩm & Giá tiền (`admin/products.php`):**
  - Thêm sản phẩm mới, chỉnh sửa chi tiết, upload ảnh trực tiếp vào `assets/uploads/`, ẩn/hiện hoặc xóa sản phẩm.
  - Sửa giá bán và giá gốc gạch ngang nhanh ngay trên từng dòng bảng.
- **Voucher giảm giá theo mùa (`admin/vouchers.php`):**
  - Tạo & quản lý mã giảm theo `%`, giảm tiền cố định hoặc Freeship.
  - Gắn nhãn mùa/chiến dịch (`Mùa Xuân`, `Mùa Hè`, `Thu Đông`, `Tết Nguyên Đán`, `Black Friday`, `Giáng Sinh` hoặc tự nhập) cùng ngày bắt đầu/kết thúc.
  - Hiển thị trạng thái tự động (*Đang chạy*, *Sắp diễn ra*, *Hết hạn*, *Đã tắt*) và lọc theo mùa.
- **Quản lý tài khoản (`admin/users.php`):** Tạo tài khoản mới, phân quyền `Admin` / `Khách hàng`, khóa/mở khóa, đặt lại mật khẩu và xóa tài khoản (có bảo vệ tránh tự khóa/xóa chính mình hoặc Admin cuối cùng).
- **Quản lý đơn hàng (`admin/orders.php`):** Xem chi tiết đơn hàng từ cửa hàng và cập nhật trạng thái xử lý đơn.

## 4. Tính năng trải nghiệm người dùng (Storefront)

- Tìm kiếm tiếng Việt không dấu, lọc danh mục động theo sản phẩm từ MySQL, sắp xếp giá/giảm giá.
- Xem nhanh sản phẩm (chọn size/màu, số lượng), giỏ hàng trượt (Cart Drawer) với thanh tiến trình Freeship đơn từ `500.000₫`, chọn từng món thanh toán, nút **Hoàn tác (Undo)** khi xóa.
- Đăng ký / đăng nhập tài khoản qua PHP API (`api/auth.php`), tự động điền thông tin thanh toán, lưu lịch sử đơn hàng vào MySQL (`api/orders.php`), và hỗ trợ mã ưu đãi theo mùa + mã thành viên `MEMBER15`.
