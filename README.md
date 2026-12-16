# CAMPUS LOST & FOUND - QNU

## 1. Giới thiệu dự án

Campus Lost & Found - QNU là hệ thống hỗ trợ
tìm kiếm đồ thất lạc dành cho sinh viên
Trường Đại học Quy Nhơn.

Hệ thống cho phép sinh viên đăng tin đồ bị mất,
đồ nhặt được, tìm kiếm đồ vật, gửi yêu cầu nhận đồ
và xác nhận trao trả.

Quản trị viên có thể quản lý người dùng,
kiểm duyệt tin đăng, giám sát yêu cầu,
quản lý danh mục, thống kê và báo cáo.

## 2. Thành viên và phân công nhiệm vụ

| Thành viên | Phân công chức năng |
|---|---|
| Việt Quân | Trang chủ, yêu cầu và thông báo |
| Anh Khoa | Đăng nhập, đăng ký, tài khoản |
| Kim Vạn | Đăng tin, quản lý tin, thống kê |
| Chí Hảo | Tìm kiếm và xem chi tiết đồ vật |

Các thành viên phối hợp thực hiện chức năng
quản trị hệ thống, kiểm thử và sửa lỗi.

## 3. Công nghệ sử dụng

- HTML5
- CSS3
- JavaScript
- PHP 8.2
- MySQL / MariaDB
- PDO
- PHPMailer
- Composer
- XAMPP
- Git và GitHub
- Visual Studio Code

## 4. Yêu cầu môi trường

Trước khi chạy dự án, cần cài đặt:

- XAMPP
- Visual Studio Code
- Git
- Composer
- Trình duyệt Chrome, Edge, Firefox hoặc Safari

## 5. Hướng dẫn cài đặt dự án

### 5.1. Khởi động XAMPP

Khởi động hai dịch vụ:

- Apache
- MySQL

### 5.2. Tải mã nguồn từ GitHub

Đối với Windows, mở Terminal:

```bash
cd C:\xampp\htdocs
```

Đối với macOS:

```bash
cd /Applications/XAMPP/xamppfiles/htdocs
```

Clone dự án:

```bash
git clone https://github.com/huynhvietquan-gif/Campus-Lost-Found-QNU.git timkiemdothatlac
```

Di chuyển vào thư mục dự án:

```bash
cd timkiemdothatlac
```

Chuyển sang nhánh phát triển:

```bash
git switch develop
```

Lưu ý: Thành viên cần được cấp quyền truy cập
repository nếu repository ở chế độ Private.

Không đổi tên thư mục timkiemdothatlac.

### 5.3. Cài đặt thư viện Composer

Chạy lệnh:

```bash
composer install
```

Sau khi cài đặt thành công, thư mục vendor
sẽ được tạo tự động.

### 5.4. Tạo cơ sở dữ liệu

Truy cập:

http://localhost/phpmyadmin

Thực hiện:

1. Chọn tạo cơ sở dữ liệu mới.
2. Đặt tên campus_lost_found.
3. Chọn utf8mb4_unicode_ci.
4. Chọn cơ sở dữ liệu vừa tạo.
5. Chọn Import (Nhập).
6. Import file database/schema.sql.
7. Tiếp tục import file database/seed.sql.

Trong đó:

- schema.sql: Tạo cấu trúc cơ sở dữ liệu.
- seed.sql: Tạo danh mục, cấu hình và tài khoản kiểm thử.

Chỉ import vào cơ sở dữ liệu mới, chưa có dữ liệu.

### 5.5. Cấu hình kết nối cơ sở dữ liệu

Sao chép file:

config/database.example.php

Thành:

config/database.php

Có thể thực hiện trực tiếp trong VS Code.

Mở file config/config.php và kiểm tra:

- DB_HOST: 127.0.0.1
- DB_PORT: 3306
- DB_NAME: campus_lost_found
- DB_USER: root
- DB_PASS: mật khẩu MySQL trên máy cá nhân

Đối với XAMPP mặc định, DB_PASS thường để trống.
### 5.5.1. Tạo thư mục lưu trữ hình ảnh và bằng chứng

Do Git không quản lý các thư mục rỗng và dữ liệu
người dùng tải lên, cần tạo các thư mục sau
trước khi sử dụng hệ thống.

#### Đối với macOS

Mở Terminal tại thư mục dự án:

```bash
mkdir -p uploads/posts uploads/avatars

sudo mkdir -p /Applications/XAMPP/xamppfiles/private/campus_lost_found/evidence

sudo chown daemon:daemon uploads/posts uploads/avatars

sudo chmod 755 uploads/posts uploads/avatars

sudo chown daemon:daemon /Applications/XAMPP/xamppfiles/private/campus_lost_found/evidence

sudo chmod 700 /Applications/XAMPP/xamppfiles/private/campus_lost_found/evidence
```

Các lệnh trên áp dụng khi Apache của XAMPP
chạy bằng tài khoản daemon.

#### Đối với Windows

Tạo các thư mục sau bằng File Explorer:

- C:\xampp\htdocs\timkiemdothatlac\uploads\posts
- C:\xampp\htdocs\timkiemdothatlac\uploads\avatars
- C:\xampp\private\campus_lost_found\evidence

Nếu XAMPP được cài đặt ở ổ đĩa khác,
điều chỉnh đường dẫn tương ứng.

Đảm bảo Apache có quyền đọc và ghi
vào các thư mục lưu trữ.

#### Lưu ý bảo mật

Thư mục evidence phải nằm ngoài htdocs.

Không đưa hình ảnh bằng chứng và dữ liệu
riêng tư của người dùng lên GitHub.

### 5.6. Truy cập website

Mở trình duyệt và truy cập:

http://localhost/timkiemdothatlac/frontend/html/login.html

## 6. Tài khoản kiểm thử

### 6.1. Tài khoản quản trị viên

- Email: admin@example.test
- Mật khẩu: QNU@Test2026
- Vai trò: Admin

### 6.2. Tài khoản sinh viên 01

- Email: student01@example.test
- MSSV: 9999990001
- Mật khẩu: QNU@Test2026
- Vai trò: User

### 6.3. Tài khoản sinh viên 02

- Email: student02@example.test
- MSSV: 9999990002
- Mật khẩu: QNU@Test2026
- Vai trò: User

Các tài khoản trên được tạo khi import seed.sql.

Chỉ sử dụng các tài khoản này trong môi trường
kiểm thử localhost, không sử dụng khi triển khai thật.

## 7. Hướng dẫn kiểm thử chức năng

| STT | Chức năng | Tài khoản |
|---|---|---|
| 1 | Đăng ký tài khoản | Guest |
| 2 | Đăng nhập sinh viên | User 01 hoặc User 02 |
| 3 | Đăng nhập quản trị | Admin |
| 4 | Xem trang chủ | User |
| 5 | Đăng tin đồ thất lạc | User 01 |
| 6 | Kiểm duyệt tin đăng | Admin |
| 7 | Tìm kiếm đồ vật | User 02 |
| 8 | Xem chi tiết đồ vật | User 02 |
| 9 | Gửi yêu cầu nhận đồ | User 02 |
| 10 | Xử lý yêu cầu | User 01 |
| 11 | Xác nhận trao trả | User 01 và User 02 |
| 12 | Xem thông báo | User |
| 13 | Quản lý người dùng | Admin |
| 14 | Giám sát yêu cầu | Admin |
| 15 | Quản lý danh mục | Admin |
| 16 | Thống kê và báo cáo | Admin |

Khi phát hiện lỗi, thành viên cần ghi nhận:

- Mã Test Case.
- Tên chức năng.
- Điều kiện kiểm thử.
- Các bước thực hiện.
- Kết quả mong đợi.
- Kết quả thực tế.
- Trạng thái Pass hoặc Fail.
- Hình ảnh minh chứng nếu có.

## 8. Cấu hình gửi email

Hệ thống sử dụng PHPMailer và Gmail SMTP.

Thông tin SMTP được đọc từ biến môi trường:

- SMTP_USERNAME
- SMTP_PASSWORD

Thành viên cần cấu hình hai biến môi trường này
cho tiến trình PHP/Apache nếu muốn gửi email.

Không ghi trực tiếp mật khẩu Gmail vào mã nguồn.

Các tài khoản example.test là tài khoản giả lập,
không thể nhận email khôi phục mật khẩu.

Muốn kiểm thử chức năng quên mật khẩu,
cần sử dụng tài khoản có email thật và cấu hình SMTP.

## 9. Quy trình quản lý mã nguồn

### 9.1. Các nhánh dự kiến

- main: Phiên bản ổn định.
- develop: Nhánh tích hợp và phát triển.
- feature/quan: Nhánh của Việt Quân.
- feature/khoa: Nhánh của Anh Khoa.
- feature/van: Nhánh của Kim Vạn.
- feature/hao: Nhánh của Chí Hảo.

### 9.2. Quy trình làm việc

1. Cập nhật mã nguồn từ develop.
2. Tạo hoặc chuyển sang nhánh cá nhân.
3. Thực hiện chức năng hoặc sửa lỗi.
4. Kiểm thử chức năng.
5. Commit thay đổi.
6. Push lên nhánh cá nhân.
7. Tạo Pull Request vào develop.
8. Review mã nguồn.
9. Xử lý Merge Conflict nếu phát sinh.
10. Merge sau khi kiểm tra thành công.

Không push trực tiếp lên main khi chưa được
nhóm thống nhất.

## 10. Quy định bảo mật

Không đưa lên GitHub:

- Mật khẩu cá nhân.
- Mật khẩu ứng dụng Gmail.
- GitHub Personal Access Token.
- File .env chứa thông tin bí mật.
- Dữ liệu sinh viên thật.
- Hình ảnh và bằng chứng riêng tư.
- File sao lưu cơ sở dữ liệu thực tế.

## 11. Trạng thái dự án

Dự án đang trong giai đoạn tích hợp,
kiểm thử chức năng và hoàn thiện hệ thống.

## 12. Đơn vị thực hiện

Khoa Công nghệ thông tin
Trường Đại học Quy Nhơn

Campus Lost & Found - QNU