
window.initNotificationsPage = async function (root, signal, updateBadge) {
    if (!root) {
        return;
    }

    // 1. Lấy các thành phần giao diện
    function get(selector) {
        return root.querySelector(selector);
    }

    const list = get('[data-list]');
    const status = get('[data-status]');
    const all = get('[data-read-all]');
    const more = get('[data-more]');

    let data = null;
    let filter = 'all';
    let limit = 20;
    let busy = false;

    // 2. Phân loại thông báo
    function category(notification) {
        const type = String(notification.type).toLowerCase();
        const title = String(notification.title).toLowerCase();

        if (
            /request_new|new_request|claim_new|new_claim|new_return/.test(type)
            || /yêu cầu.*mới/.test(title)
        ) {
            return 'new';
        }

        if (
            /post/.test(type)
            || /bài đăng|tin đăng/.test(title)
        ) {
            return 'post';
        }

        if (
            /request|claim|return|evidence_required|handover_completed/.test(type)
            || /yêu cầu|nhận đồ|trả đồ|bổ sung/.test(title)
        ) {
            return 'request';
        }

        return 'other';
    }

    // 3. Định dạng thời gian thông báo
    function time(value) {
        const date = new Date(
            String(value).replace(' ', 'T')
        );

        if (!Number.isFinite(date.getTime())) {
            return String(value || '');
        }

        const minutes = Math.floor(
            (Date.now() - date.getTime()) / 60000
        );

        if (minutes >= 0 && minutes < 1) {
            return 'Vừa xong';
        }

        if (minutes >= 1 && minutes < 60) {
            return minutes + ' phút trước';
        }

        if (minutes >= 60 && minutes < 1440) {
            return Math.floor(minutes / 60) + ' giờ trước';
        }

        return date.toLocaleString('vi-VN');
    }

    // 4. Hiển thị danh sách thông báo
    function render() {
        if (signal.aborted || !data) {
            return;
        }

        get('[data-total]').textContent = data.total;
        get('[data-unread]').textContent = data.unread;

        updateBadge(data.unread);

        all.disabled = busy || !data.unread;

        list.replaceChildren();

        const rows = [];

        for (const notification of data.items) {
            if (filter === 'all') {
                rows.push(notification);

            } else if (filter === 'unread') {
                if (!notification.is_read) {
                    rows.push(notification);
                }

            } else if (category(notification) === filter) {
                rows.push(notification);
            }
        }

        status.textContent = '';

        if (rows.length === 0) {
            status.textContent = 'Không có thông báo phù hợp.';
        }

        more.hidden = rows.length <= limit;

        for (const notification of rows.slice(0, limit)) {

            const button = document.createElement('button');

            button.type = 'button';
            button.className = 'nt-item';

            if (!notification.is_read) {
                button.classList.add('unread');
            }

            button.disabled = busy;

            button.innerHTML = `
                <span class="nt-icon">
                    <i data-lucide="bell"></i>
                </span>

                <span class="nt-body">
                    <strong></strong>
                    <span></span>
                    <small></small>
                </span>

                <span class="nt-dot" hidden></span>

                <i data-lucide="chevron-right"></i>
            `;

            button.querySelector('strong').textContent =
                notification.title;

            button.querySelector('.nt-body span').textContent =
                notification.message;

            button.querySelector('small').textContent =
                time(notification.created_at);

            button.querySelector('.nt-dot').hidden =
                notification.is_read;

            const type = category(notification);

            let icon = 'bell';

            if (type === 'new') {
                icon = 'mail';

            } else if (type === 'request') {
                icon = 'circle-check';

            } else if (type === 'post') {
                icon = 'clipboard-check';
            }

            button.querySelector('.nt-icon i').dataset.lucide =
                icon;

            // Mở nội dung chi tiết thông báo
            button.onclick = async function () {
                if (busy) {
                    return;
                }

                if (!notification.is_read) {

                    const success = await load(
                        'read',
                        notification.id
                    );

                    if (!success) {
                        return;
                    }
                }

                if (signal.aborted) {
                    return;
                }

                get('[data-detail-title]').textContent =
                    notification.title;

                get('[data-detail-message]').textContent =
                    notification.message;

                get('[data-detail-time]').textContent =
                    time(notification.created_at);

                get('dialog').showModal();
            };

            list.append(button);
        }

        if (window.lucide) {
            window.lucide.createIcons();
        }
    }

    // 5. Gửi yêu cầu đến PHP
    async function load(action, id) {

        if (busy) {
            return false;
        }

        busy = true;
        all.disabled = true;

        try {

            const options = {
                signal: signal,
                credentials: 'same-origin',
                cache: 'no-store'
            };

            if (action) {

                options.method = 'POST';

                options.body = new URLSearchParams({
                    action: action,
                    id: id || '',
                    csrf_token: data.csrf_token
                });
            }

            const response = await fetch(
                '/timkiemdothatlac/backend/php/notifications.php',
                options
            );

            // Phiên đăng nhập hết hạn
            if (response.status === 401) {

                location.replace(
                    '/timkiemdothatlac/frontend/html/login.html'
                );

                return false;
            }

            const result = await response.json();

            if (!response.ok || !result.success) {

                throw new Error(
                    result.message || 'Không thể tải thông báo.'
                );
            }

            data = result;
            busy = false;

            render();

            return true;

        } catch (error) {

            if (!signal.aborted) {

                busy = false;

                render();

                status.textContent =
                    error.message || 'Không thể tải thông báo.';
            }

            return false;

        } finally {

            busy = false;
        }
    }

    // 6. Xử lý các bộ lọc thông báo
    const filters = root.querySelectorAll('[data-filter]');

    for (const button of filters) {

        button.onclick = function () {

            filter = button.dataset.filter;

            limit = 20;

            for (const item of filters) {

                item.setAttribute(
                    'aria-pressed',
                    String(item === button)
                );
            }

            render();
        };
    }

    // 7. Đánh dấu tất cả thông báo đã đọc
    all.onclick = function () {
        load('read_all');
    };

    // 8. Tải thêm thông báo
    more.onclick = function () {

        limit += 20;

        render();
    };

    // 9. Khởi tạo dữ liệu
    await load();
};
