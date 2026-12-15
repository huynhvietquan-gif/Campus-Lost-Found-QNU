window.initNotificationsPage = async function (
    root,
    signal,
    updateBadge
) {

    if (!root || signal.aborted) {
        return;
    }

    // 1. Cấu hình

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/notifications.php';

    const HOME_URL =
        BASE_URL + 'backend/php/home.php';

    // 2. Thành phần giao diện

    function get(selector) {
        return root.querySelector(selector);
    }

    const list = get('[data-list]');
    const status = get('[data-status]');
    const all = get('[data-read-all]');
    const more = get('[data-more]');
    const dialog = get('dialog');
    const detailOpen = get('[data-detail-open]');

    const filters =
        root.querySelectorAll('[data-filter]');

    let data = null;
    let filter = 'all';
    let busy = false;

    // 3. Phân loại thông báo

    function category(notification) {

        const type = notification.type;

        if (type === 'new_request') {
            return 'new';
        }

        if (
            type === 'post_approved'
            || type === 'post_rejected'
        ) {
            return 'post';
        }

        if ([
            'request_confirmed',
            'request_rejected',
            'request_cancelled',
            'request_disputed',
            'evidence_required',
            'handover_completed'
        ].includes(type)) {

            return 'request';
        }

        return 'other';
    }

    // 4. Định dạng thời gian

    function time(value) {

        const date = new Date(
            String(value).replace(' ', 'T')
            + '+07:00'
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

            return Math.floor(minutes / 60)
                + ' giờ trước';
        }

        return date.toLocaleString('vi-VN');
    }

    // 5. Tạo đường dẫn nội dung liên quan

    function targetUrl(target) {

        if (!target) {
            return null;
        }

        const allowedPages = [
            'request-detail',
            'request-process',
            'my-posts',
            'detail'
        ];

        if (!allowedPages.includes(target.page)) {
            return null;
        }

        const url = new URL(
            HOME_URL,
            window.location.origin
        );

        url.searchParams.set(
            'page',
            target.page
        );

        if (target.page !== 'my-posts') {

            const id = Number(target.id);

            if (!Number.isSafeInteger(id) || id < 1) {
                return null;
            }

            url.searchParams.set('id', id);
        }

        if (target.page === 'request-process') {

            const requestId =
                Number(target.request_id);

            if (
                !Number.isSafeInteger(requestId)
                || requestId < 1
            ) {
                return null;
            }

            url.searchParams.set(
                'request_id',
                requestId
            );
        }

        return url.href;
    }

    // 6. Hiển thị chi tiết thông báo

    function openDetail(notification) {

        if (signal.aborted) {
            return;
        }

        get('[data-detail-title]').textContent =
            notification.title;

        get('[data-detail-message]').textContent =
            notification.message;

        get('[data-detail-time]').textContent =
            time(notification.created_at);

        const url = targetUrl(
            notification.target
        );

        detailOpen.hidden = !url;

        detailOpen.onclick = function () {

            if (url) {
                window.location.assign(url);
            }
        };

        if (!dialog.open) {
            dialog.showModal();
        }
    }

    // 7. Quản lý trạng thái tải

    function setBusy(value) {

        busy = value;

        all.disabled =
            busy || !data || !data.unread;

        more.disabled = busy;

        for (const button of filters) {
            button.disabled = busy;
        }

        for (const button of list.querySelectorAll(
            '.nt-item'
        )) {
            button.disabled = busy;
        }
    }

    // 8. Tạo một thông báo

    function createItem(notification) {

        const button =
            document.createElement('button');

        button.type = 'button';
        button.className = 'nt-item';

        if (!notification.is_read) {
            button.classList.add('unread');
        }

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

        button.querySelector('.nt-icon i')
            .dataset.lucide = icon;

        // Đánh dấu đã đọc và mở chi tiết

        button.onclick = async function () {

            if (busy || signal.aborted) {
                return;
            }

            if (!notification.is_read) {

                const success = await load({
                    action: 'read',
                    id: notification.id
                });

                if (!success) {
                    return;
                }
            }

            openDetail(notification);
        };

        return button;
    }

    // 9. Hiển thị danh sách

    function render() {

        if (signal.aborted || !data) {
            return;
        }

        get('[data-total]').textContent =
            data.total;

        get('[data-unread]').textContent =
            data.unread;

        if (typeof updateBadge === 'function') {

            updateBadge(data.unread);
        }

        list.replaceChildren();

        for (const notification of data.items) {

            list.append(
                createItem(notification)
            );
        }

        status.textContent =
            data.items.length === 0
                ? 'Không có thông báo phù hợp.'
                : '';

        more.hidden =
            !data.pagination.has_more;

        setBusy(busy);

        if (window.lucide) {
            window.lucide.createIcons();
        }
    }

    // 10. Gửi yêu cầu đến API

    async function load({

        action = null,
        id = null,
        append = false

    } = {}) {

        if (busy || signal.aborted) {
            return false;
        }

        if (action && !data) {
            return false;
        }

        setBusy(true);

        status.textContent =
            'Đang tải thông báo...';

        try {

            const url = new URL(
                API_URL,
                window.location.origin
            );

            url.searchParams.set(
                'filter',
                filter
            );

            if (append) {

                const cursor =
                    data?.pagination?.next_cursor;

                if (!cursor) {
                    return false;
                }

                url.searchParams.set(
                    'before_id',
                    cursor
                );
            }

            const options = {

                signal: signal,

                credentials: 'same-origin',

                cache: 'no-store'

            };

            if (action) {

                options.method = 'POST';

                options.body =
                    new URLSearchParams({

                        action: action,

                        id: id || '',

                        csrf_token:
                            data.csrf_token

                    });
            }

            const response = await fetch(
                url.href,
                options
            );

            if (response.status === 401) {

                location.replace(
                    BASE_URL
                    + 'frontend/html/login.html'
                );

                return false;
            }

            let result;

            try {

                result = await response.json();

            } catch {

                throw new Error(
                    'Phản hồi máy chủ không hợp lệ.'
                );
            }

            if (!response.ok || !result.success) {

                throw new Error(

                    result.message
                    || 'Không thể tải thông báo.'

                );
            }

            if (
                !Array.isArray(result.items)
                || !result.pagination
            ) {

                throw new Error(
                    'Dữ liệu thông báo không hợp lệ.'
                );
            }

            if (signal.aborted) {
                return false;
            }

            if (append && data) {

                const existingIds = new Set(
                    data.items.map(item => item.id)
                );

                result.items = [

                    ...data.items,

                    ...result.items.filter(
                        item => !existingIds.has(item.id)
                    )

                ];
            }

            data = result;

            render();

            return true;

        } catch (error) {

            if (!signal.aborted) {

                status.textContent =

                    error.message
                    || 'Không thể tải thông báo.';
            }

            return false;

        } finally {

            if (!signal.aborted) {

                setBusy(false);
            }
        }
    }

    // 11. Xử lý bộ lọc

    for (const button of filters) {

        button.onclick = async function () {

            if (busy) {
                return;
            }

            const previousFilter = filter;

            filter = button.dataset.filter;

            const success = await load();

            if (signal.aborted) {
                return;
            }

            if (!success) {

                filter = previousFilter;

                return;
            }

            for (const item of filters) {

                item.setAttribute(

                    'aria-pressed',

                    String(item === button)

                );
            }
        };
    }

    // 12. Đánh dấu tất cả đã đọc

    all.onclick = function () {

        load({
            action: 'read_all'
        });
    };

    // 13. Tải thêm thông báo

    more.onclick = function () {

        if (
            !busy
            && data?.pagination?.has_more
        ) {

            load({
                append: true
            });
        }
    };

    // 14. Khởi tạo dữ liệu

    await load();
};