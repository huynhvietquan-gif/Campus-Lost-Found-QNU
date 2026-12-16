-- =============================================
-- CAMPUS LOST & FOUND - QNU
-- DỮ LIỆU KHỞI TẠO PHỤC VỤ KIỂM THỬ
-- Chỉ sử dụng trong môi trường localhost
-- =============================================

SET NAMES utf8mb4;

START TRANSACTION;

-- =============================================
-- 1. KHỞI TẠO DANH MỤC ĐỒ VẬT
-- =============================================

INSERT INTO categories
(name, description, icon, status)
VALUES
(
    'Điện thoại',
    'Điện thoại và thiết bị di động',
    'smartphone',
    'active'
),
(
    'Ví tiền',
    'Ví tiền và bóp cá nhân',
    'wallet',
    'active'
),
(
    'Balo - Túi xách',
    'Balo, túi xách và túi đựng đồ',
    'backpack',
    'active'
),
(
    'Laptop',
    'Máy tính xách tay',
    'laptop',
    'active'
),
(
    'Chìa khóa',
    'Chìa khóa xe, nhà và phòng học',
    'key',
    'active'
),
(
    'Thẻ sinh viên',
    'Thẻ sinh viên và thẻ cá nhân',
    'id-card',
    'active'
),
(
    'Thẻ giữ xe',
    'Thẻ gửi xe trong trường',
    'ticket',
    'active'
),
(
    'Tai nghe',
    'Tai nghe có dây và không dây',
    'headphones',
    'active'
),
(
    'Sách - Tài liệu',
    'Sách, giáo trình và tài liệu học tập',
    'book',
    'active'
),
(
    'Khác',
    'Các loại đồ vật khác',
    'package',
    'active'
);


-- =============================================
-- 2. KHỞI TẠO CẤU HÌNH HỆ THỐNG
-- =============================================

INSERT INTO system_settings
(setting_key, setting_value, description)
VALUES
(
    'site_name',
    'Campus Lost & Found',
    'Tên website'
),
(
    'university_name',
    'Đại học Quy Nhơn',
    'Tên trường đại học'
),
(
    'max_post_images',
    '5',
    'Số lượng ảnh tối đa cho mỗi bài đăng'
),
(
    'max_image_size_mb',
    '5',
    'Dung lượng tối đa mỗi ảnh tính bằng MB'
),
(
    'posts_per_page',
    '12',
    'Số bài đăng hiển thị trên mỗi trang'
),
(
    'notification_enabled',
    '1',
    'Bật thông báo hệ thống'
),
(
    'content_rules',
    'Đăng tin trung thực, không xâm phạm quyền riêng tư.',
    'Quy định nội dung bài đăng'
);


-- =============================================
-- 3. KHỞI TẠO TÀI KHOẢN KIỂM THỬ
-- =============================================
-- Mật khẩu chung: QNU@Test2026
-- Mật khẩu đã được băm bằng PHP password_hash
-- Không sử dụng tài khoản này trong môi trường thật
-- =============================================

SET @test_password =
'$2y$12$6u468GgJC7zPmG3mTGeLteX3KtdPrw3us3dRdIg7VMAJzULHXySPm';

INSERT INTO users
(
    full_name,
    student_code,
    email,
    password,
    role,
    status
)
VALUES
(
    'Quản trị viên kiểm thử',
    NULL,
    'admin@example.test',
    @test_password,
    'admin',
    'active'
),
(
    'Sinh viên kiểm thử 01',
    '9999990001',
    'student01@example.test',
    @test_password,
    'user',
    'active'
),
(
    'Sinh viên kiểm thử 02',
    '9999990002',
    'student02@example.test',
    @test_password,
    'user',
    'active'
);

SET @test_password = NULL;

COMMIT;

-- =============================================
-- KẾT THÚC KHỞI TẠO DỮ LIỆU
-- =============================================