document.addEventListener('DOMContentLoaded', async function () {

    // ==========================================
    // 1. KHAI BÁO ĐƯỜNG DẪN
    // ==========================================

    const BASE_URL = '/timkiemdothatlac/';

    const ADMIN_URL = BASE_URL + 'admin/dashboard.php';

    const API_URL = BASE_URL + 'backend/php/admin-dashboard.php';

    const LOGIN_URL = BASE_URL + 'frontend/html/login.html';

    const LOGOUT_URL = BASE_URL + 'backend/php/logout.php';


    // ==========================================
    // 2. KHAI BÁO CÁC THÀNH PHẦN GIAO DIỆN
    // ==========================================

    const sidebar = document.getElementById('adminSidebar');

    const overlay = document.getElementById('adminOverlay');

    const menuButton = document.getElementById('adminMenuButton');

    const content = document.getElementById('adminContent');

    const logoutButton = document.getElementById('adminLogout');

    const searchForm = document.getElementById('adminSearchForm');

    const searchInput = document.getElementById('adminSearchInput');

    const notificationButton = document.getElementById(
        'adminNotificationButton'
    );

    let csrfToken = '';

    let controller = null;

    let pageVersion = 0;


    // ==========================================
    // 3. KHAI BÁO CÁC TRANG ADMIN
    // ==========================================

    const pages = {

        dashboard: {
            title: 'Tổng quan',
            file: 'admin-dashboard.html',
            ready: true
        },

        users: {
            title: 'Quản lý người dùng',
            file: 'admin-users.html',
            ready: true
        },

        posts: {
            title: 'Quản lý & Kiểm duyệt tin đăng',
            file: 'admin-posts.html',
            ready: true
        },

        requests: {
            title: 'Giám sát yêu cầu nhận đồ',
            file: 'admin-requests.html',
            ready: true
        },

        categories: {
            title: 'Quản lý danh mục & Cài đặt',
            file: 'admin-categories.html',
            ready: true
        },

        settings: {
            title: 'Quản lý danh mục & Cài đặt',
            file: 'admin-settings.html',
            ready: true
        },

        reports: {
            title: 'Báo cáo & Thống kê',
            file: 'admin-reports.html',
            ready: true
        }

    };


    // ==========================================
    // 4. KHỞI TẠO BIỂU TƯỢNG LUCIDE
    // ==========================================

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }


    // ==========================================
    // 5. HIỂN THỊ THÔNG BÁO
    // ==========================================

    function notify(message) {

        const notice = document.getElementById('adminNotice');

        notice.textContent = message;

        notice.hidden = false;

    }


    function clearNotice() {

        const notice = document.getElementById('adminNotice');

        notice.hidden = true;

        notice.textContent = '';

    }


    // ==========================================
    // 6. ĐÓNG / MỞ SIDEBAR TRÊN MOBILE
    // ==========================================

    function closeSidebar() {

        sidebar.classList.remove('is-open');

        overlay.hidden = true;

        menuButton.setAttribute('aria-expanded', 'false');

    }


    menuButton.addEventListener('click', function () {

        const opened = sidebar.classList.toggle('is-open');

        overlay.hidden = !opened;

        menuButton.setAttribute('aria-expanded', String(opened));

    });


    overlay.addEventListener('click', closeSidebar);


    // ==========================================
    // 7. HIỂN THỊ THÔNG TIN ADMIN
    // ==========================================

    function renderAdmin(user) {

        document.getElementById('adminFullName').textContent =
            user.full_name;

        const initials = user.full_name
            .trim()
            .split(/\s+/)
            .slice(-2)
            .map(function (word) {

                return word.charAt(0).toUpperCase();

            })
            .join('');

        document.getElementById('adminAvatar').textContent =
            initials || 'AD';

    }


    // ==========================================
    // 8. LẤY THÔNG TIN TÀI KHOẢN
    // ==========================================

    async function loadAdmin() {

        const response = await fetch(

            API_URL + '?action=profile',

            {
                credentials: 'same-origin',
                cache: 'no-store'
            }

        );

        if (response.status === 401) {

            window.location.replace(LOGIN_URL);

            return false;

        }

        if (response.status === 403) {

            window.location.replace(
                BASE_URL + 'backend/php/home.php'
            );

            return false;

        }

        const data = await response.json();

        if (!response.ok || !data.success) {

            throw new Error(data.message || 'Không thể tải tài khoản.');

        }

        csrfToken = data.csrf_token;

        renderAdmin(data.user);

        document.getElementById('adminNotificationCount').textContent =
            data.unread_count;

        document.getElementById('adminNotificationCount').hidden =
            Number(data.unread_count) === 0;

        return true;

    }


    // ==========================================
    // 9. ĐÁNH DẤU MENU ĐANG TRUY CẬP
    // ==========================================

    function updateActiveMenu(page) {

        const activePage = page === 'settings'
            ? 'categories'
            : page;

        document.querySelectorAll('.admin-nav-item')
            .forEach(function (item) {

                const active = item.dataset.page === activePage;

                item.classList.toggle('active', active);

                if (active) {

                    item.setAttribute('aria-current', 'page');

                } else {

                    item.removeAttribute('aria-current');

                }

            });

    }


    // ==========================================
    // 10. ĐIỀU HƯỚNG CÁC TRANG ADMIN
    // ==========================================

    async function navigateTo(page, pushHistory = true, params = {}) {

        if (!Object.prototype.hasOwnProperty.call(pages, page)) {

            page = 'dashboard';

        }

        if (controller) {

            controller.abort();

        }

        controller = new AbortController();

        const signal = controller.signal;

        const version = ++pageVersion;

        const config = pages[page];

        clearNotice();

        updateActiveMenu(page);

        closeSidebar();

        document.title = config.title + ' - Campus Lost & Found';

        if (pushHistory) {

            const query = new URLSearchParams({
                ...params,
                page: page
            });

            history.pushState(

                { page: page },

                '',

                ADMIN_URL + '?' + query.toString()

            );

        }

        // Các module chưa xây dựng sẽ hiển thị thông báo.
        // Không sử dụng dữ liệu hoặc chức năng giả.

        if (!config.ready) {

            content.innerHTML = `
                <section class="admin-card admin-empty-page">
                    <i data-lucide="construction"></i>
                    <h2></h2>
                    <p>Chức năng đang được xây dựng.</p>
                </section>
            `;

            content.querySelector('h2').textContent = config.title;

            initializeIcons();

            return;

        }

        content.innerHTML = `
            <div class="admin-loading">
                <span class="admin-spinner"></span>
                Đang tải dữ liệu...
            </div>
        `;

        try {

            const response = await fetch(

                BASE_URL + 'frontend/html/' + config.file,

                {
                    signal: signal,
                    cache: 'no-store'
                }

            );

            if (!response.ok) {

                throw new Error('Không thể tải giao diện.');

            }

            const html = await response.text();

            if (signal.aborted || version !== pageVersion) {

                return;

            }

            content.innerHTML = html;

            // Khởi tạo chức năng riêng của từng trang

            if (page === 'dashboard') {

                await window.initAdminDashboardPage(

                    content.querySelector('#adminDashboardPage'),

                    signal

                );

            }

            // Khởi tạo trang quản lý và kiểm duyệt tin đăng

            if (page === 'posts') {


                await window.initAdminPostsPage(

                    content.querySelector('#adminPostsPage'),

                    signal

                );

            }
            // Khởi tạo trang quản lý người dùng

            if (page === 'users') {

                await window.initAdminUsersPage(

                    content.querySelector('#adminUsersPage'),

                    signal

                );

            }
            // Khởi tạo trang giám sát yêu cầu nhận đồ

            if (page === 'requests') {

                await window.initAdminRequestsPage(

                    content.querySelector('#adminRequestsPage'),

                    signal

                );

            }
            // Khởi tạo trang quản lý danh mục và cài đặt

            if (page === 'categories') {

                await window.initAdminCategoriesPage(

                    content.querySelector('#adminCategoriesPage'),

                    signal

                );

            }
            // Khởi tạo trang Báo cáo và Thống kê

            if (page === 'reports') {

                await window.initAdminReportsPage(

                    content.querySelector('#adminReportsPage'),

                    signal

                );

            }

            if (signal.aborted || version !== pageVersion) {

                return;

            }

            initializeIcons();

            window.scrollTo({
                top: 0,
                behavior: 'instant'
            });

        } catch (error) {

            if (signal.aborted || version !== pageVersion) {

                return;

            }

            content.replaceChildren();

            const message = document.createElement('div');

            message.className = 'admin-error';

            message.textContent = error.message;

            content.appendChild(message);

        }

    }


    // ==========================================
    // 11. XỬ LÝ CLICK MENU VÀ LIÊN KẾT
    // ==========================================

    document.addEventListener('click', function (event) {

        const link = event.target.closest('a[data-admin-page]');

        if (!link) return;

        if (
            event.metaKey ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey
        ) return;

        event.preventDefault();

        const page = link.dataset.adminPage;

        const url = new URL(link.href, window.location.origin);

        const params = Object.fromEntries(url.searchParams);

        delete params.page;

        navigateTo(page, true, params);

    });


    // ==========================================
    // 12. TÌM KIẾM TOÀN HỆ THỐNG
    // ==========================================

    searchForm.addEventListener('submit', function (event) {

        event.preventDefault();

        const keyword = searchInput.value.trim();

        if (!keyword) {

            searchInput.focus();

            return;

        }

        // Tích hợp tìm kiếm tin đăng ở giai đoạn 9.2

        navigateTo('posts', true, {
            keyword: keyword
        });

    });


    // ==========================================
    // 13. THÔNG BÁO QUẢN TRỊ
    // ==========================================

    notificationButton.addEventListener('click', function () {

        // Tạm thời chuyển đến khu vực công việc ưu tiên

        navigateTo('dashboard').then(function () {

            const priority = document.getElementById('adminPriority');

            if (priority) {

                priority.scrollIntoView({
                    behavior: 'smooth'
                });

            }

        });

    });


    // ==========================================
    // 14. ĐĂNG XUẤT
    // ==========================================

    logoutButton.addEventListener('click', async function () {

        if (!window.confirm('Bạn có muốn đăng xuất không?')) {

            return;

        }

        logoutButton.disabled = true;

        try {

            const body = new FormData();

            body.append('csrf_token', csrfToken);

            const response = await fetch(LOGOUT_URL, {

                method: 'POST',

                credentials: 'same-origin',

                body: body

            });

            const data = await response.json();

            if (!response.ok || !data.success) {

                throw new Error(
                    data.message || 'Đăng xuất không thành công.'
                );

            }

            window.location.replace(LOGIN_URL);

        } catch (error) {

            notify(error.message);

            logoutButton.disabled = false;

        }

    });


    // ==========================================
    // 15. XỬ LÝ NÚT BACK / FORWARD
    // ==========================================

    window.addEventListener('popstate', function () {

        const params = new URLSearchParams(window.location.search);

        navigateTo(params.get('page') || 'dashboard', false);

    });


    // ==========================================
    // 16. KHỞI ĐỘNG PHÂN HỆ ADMIN
    // ==========================================

    initializeIcons();

    try {

        const authorized = await loadAdmin();

        if (!authorized) return;

        const params = new URLSearchParams(window.location.search);

        await navigateTo(

            params.get('page') || 'dashboard',

            false

        );

    } catch (error) {

        notify(error.message);

    }

});