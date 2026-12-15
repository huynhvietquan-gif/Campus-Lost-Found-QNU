window.initAdminUsersPage = async function (root, signal) {

    if (!root) return;

    // ==========================================
    // 1. KHAI BÁO BIẾN VÀ ĐƯỜNG DẪN
    // ==========================================

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL = BASE_URL + 'backend/php/admin-users.php';

    const get = id => root.querySelector('#' + id);

    let csrfToken = '';
    let currentPage = 1;
    let currentUser = null;
    let busy = false;
    let listVersion = 0;
    let detailVersion = 0;

    const statusLabels = {
        active: 'Hoạt động',
        locked: 'Bị khóa',
        deleted: 'Đã xóa'
    };

    const roleLabels = {
        user: 'User',
        admin: 'Admin'
    };

    // ==========================================
    // 2. CÁC HÀM HỖ TRỢ
    // ==========================================

    function initializeIcons() {

        if (window.lucide) {
            window.lucide.createIcons();
        }

    }

    function createElement(tag, className, text) {

        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== undefined) {
            element.textContent = text;
        }

        return element;

    }

    function notify(message, error = false) {

        const box = get('auMessage');

        box.textContent = message;

        box.className = error
            ? 'au-message au-error'
            : 'au-message au-success';

        box.hidden = false;

    }

    function formatDate(value) {

        if (!value) return 'Chưa có';

        const date = value.substring(0, 10)
            .split('-')
            .reverse()
            .join('/');

        return date + ' · ' + value.substring(11, 16);

    }

    function createStatus(status) {

        const classes = {
            active: 'status-success',
            locked: 'status-neutral',
            deleted: 'status-danger'
        };

        return createElement(
            'span',
            'admin-status ' +
                (classes[status] || 'status-neutral'),
            statusLabels[status] || status
        );

    }

    function createRole(role) {

        return createElement(
            'span',
            'admin-status ' +
                (role === 'admin'
                    ? 'status-info'
                    : 'status-neutral'),
            roleLabels[role] || role
        );

    }

    // ==========================================
    // 3. XỬ LÝ ẢNH ĐẠI DIỆN
    // ==========================================

    function safeAvatar(path) {

        if (!path) return null;

        try {

            const url = new URL(
                BASE_URL + path.replace(/^\/+/, ''),
                window.location.origin
            );

            if (
                url.origin === window.location.origin &&
                url.pathname.startsWith(
                    BASE_URL + 'uploads/avatars/'
                )
            ) {

                return url.href;

            }

        } catch (error) {

            return null;

        }

        return null;

    }

    function createAvatar(user) {

        const name = user.full_name || 'User';

        const initials = name.trim()
            .split(/\s+/)
            .slice(-2)
            .map(word => word.charAt(0).toUpperCase())
            .join('');

        const avatar = createElement(
            'div',
            'au-avatar',
            initials
        );

        const url = safeAvatar(user.avatar);

        if (url) {

            const image = document.createElement('img');

            image.src = url;
            image.alt = 'Ảnh đại diện';

            image.addEventListener('error', function () {

                avatar.textContent = initials;

            });

            avatar.replaceChildren(image);

        }

        return avatar;

    }

    // ==========================================
    // 4. GỬI YÊU CẦU ĐẾN PHP
    // ==========================================

    async function request(url, options = {}) {

        const response = await fetch(url, {

            credentials: 'same-origin',

            cache: 'no-store',

            signal: signal,

            ...options

        });

        if (response.status === 401) {

            window.location.replace(
                BASE_URL + 'frontend/html/login.html'
            );

            throw new Error(
                'Phiên đăng nhập đã hết hạn.'
            );

        }

        if (response.status === 403) {

            throw new Error(
                'Bạn không có quyền thực hiện thao tác.'
            );

        }

        let data;

try {

    data = await response.json();

} catch (error) {

    if (error.name === 'AbortError') {

        throw error;

    }

    throw new Error(
        'Máy chủ trả về dữ liệu không hợp lệ. Vui lòng thử lại.'
    );

}

if (
    !data ||
    typeof data !== 'object' ||
    Array.isArray(data)
) {

    throw new Error(
        'Dữ liệu phản hồi không hợp lệ.'
    );

}

if (!response.ok || data.success !== true) {

    throw new Error(
        typeof data.message === 'string' && data.message
            ? data.message
            : 'Không thể xử lý yêu cầu.'
    );

}

return data;

    }

    // ==========================================
    // 5. LẤY ĐIỀU KIỆN TÌM KIẾM
    // ==========================================

    function getFilters() {

        return new URLSearchParams({

            keyword: get('auKeyword').value.trim(),

            role: get('auRole').value,

            status: get('auStatus').value,

            page: String(currentPage)

        });

    }

    // ==========================================
    // 6. HIỂN THỊ THỐNG KÊ
    // ==========================================

    function renderStatistics(statistics) {

        get('auTotal').textContent = statistics.total;

        get('auActive').textContent = statistics.active;

        get('auLocked').textContent = statistics.locked;

    }

    // ==========================================
    // 7. TẠO NÚT THAO TÁC
    // ==========================================

    function createAction(label, className, callback) {

        const button = createElement(
            'button',
            'au-action ' + className,
            label
        );

        button.type = 'button';

        button.addEventListener('click', callback);

        return button;

    }

    // ==========================================
    // 8. HIỂN THỊ DANH SÁCH TÀI KHOẢN
    // ==========================================

    function renderUsers(users, perPage) {

        const tbody = get('auTableBody');

        tbody.replaceChildren();

        get('auEmpty').hidden = users.length > 0;

        users.forEach(function (user, index) {

            const tr = document.createElement('tr');

            // Số thứ tự

            const numberCell = createElement(
                'td',
                '',
                String(
                    (currentPage - 1) * perPage + index + 1
                )
            );

            // Họ tên và ảnh đại diện

            const nameCell = document.createElement('td');

            const userBox = createElement(
                'div',
                'au-user'
            );

            const nameBox = createElement('div');

            nameBox.appendChild(

                createElement(
                    'strong',
                    'au-user-name',
                    user.full_name
                )

            );

            if (user.is_current_admin) {

                nameBox.appendChild(

                    createElement(
                        'small',
                        'au-muted',
                        'Tài khoản của bạn'
                    )

                );

            }

            userBox.append(
                createAvatar(user),
                nameBox
            );

            nameCell.appendChild(userBox);

            // Mã số sinh viên

            const studentCell = createElement(
                'td',
                '',
                user.student_code || '—'
            );

            // Email

            const emailCell = createElement(
                'td',
                'au-email',
                user.email
            );

            // Số điện thoại

            const phoneCell = createElement(
                'td',
                '',
                user.phone || '—'
            );

            // Vai trò

            const roleCell = document.createElement('td');

            roleCell.appendChild(
                createRole(user.role)
            );

            // Trạng thái

            const statusCell = document.createElement('td');

            statusCell.appendChild(
                createStatus(user.status)
            );

            // Các thao tác quản trị

            const actionCell = document.createElement('td');

            const actions = createElement(
                'div',
                'au-actions'
            );

            actions.appendChild(

                createAction(
                    'Xem',
                    'au-action-view',
                    () => openDetail(user.id)
                )

            );

            // Không cho khóa hoặc xóa tài khoản Admin

            if (
                user.role === 'user' &&
                user.status !== 'deleted'
            ) {

                const action = user.status === 'locked'
                    ? 'unlock'
                    : 'lock';

                const label = action === 'unlock'
                    ? 'Mở khóa'
                    : 'Khóa';

                actions.appendChild(

                    createAction(
                        label,
                        'au-action-lock',
                        () => openDetail(user.id, action)
                    )

                );

                actions.appendChild(

                    createAction(
                        'Xóa',
                        'au-action-delete',
                        () => openDetail(user.id, 'delete')
                    )

                );

            }

            actionCell.appendChild(actions);

            tr.append(
                numberCell,
                nameCell,
                studentCell,
                emailCell,
                phoneCell,
                roleCell,
                statusCell,
                actionCell
            );

            tbody.appendChild(tr);

        });

        initializeIcons();

    }

    // ==========================================
    // 9. PHÂN TRANG
    // ==========================================

    function renderPagination(total, perPage) {

        const totalPages = Math.max(
            1,
            Math.ceil(total / perPage)
        );

        const start = total
            ? (currentPage - 1) * perPage + 1
            : 0;

        const end = Math.min(
            currentPage * perPage,
            total
        );

        get('auResultCount').textContent =
            `Hiển thị ${start}–${end} / ${total} tài khoản`;

        get('auListCount').textContent = total;

        const pagination = get('auPagination');

        pagination.replaceChildren();

        function addButton(label, page, disabled = false) {

            const button = createElement(
                'button',
                'au-page-button',
                label
            );

            button.type = 'button';

            button.disabled = disabled;

            if (
                page === currentPage &&
                /^\d+$/.test(label)
            ) {

                button.classList.add('active');

            }

            button.addEventListener('click', function () {

                currentPage = page;

                loadUsers();

            });

            pagination.appendChild(button);

        }

        addButton(
            '‹',
            currentPage - 1,
            currentPage === 1
        );

        const first = Math.max(1, currentPage - 2);

        const last = Math.min(
            totalPages,
            currentPage + 2
        );

        for (let page = first; page <= last; page++) {

            addButton(String(page), page);

        }

        addButton(
            '›',
            currentPage + 1,
            currentPage === totalPages
        );

    }

    // ==========================================
    // 10. TẢI DANH SÁCH NGƯỜI DÙNG
    // ==========================================

    async function loadUsers() {

        const version = ++listVersion;

        get('auLoading').hidden = false;

        try {

            const filters = getFilters();

            filters.set('action', 'list');

            const data = await request(
                API_URL + '?' + filters.toString()
            );

            if (
                signal.aborted ||
                version !== listVersion
            ) return;

            if (
    !Array.isArray(data.users) ||
    !data.statistics ||
    typeof data.statistics !== 'object' ||
    Array.isArray(data.statistics) ||
    typeof data.csrf_token !== 'string' ||
    !data.csrf_token ||
    !Number.isInteger(data.page) ||
    data.page < 1 ||
    !Number.isInteger(data.per_page) ||
    data.per_page < 1 ||
    !Number.isInteger(data.total) ||
    data.total < 0
) {

    throw new Error(
        'Dữ liệu danh sách người dùng không hợp lệ.'
    );

}

csrfToken = data.csrf_token;

currentPage = data.page;

renderStatistics(data.statistics);

renderUsers(data.users, data.per_page);

renderPagination(
    data.total,
    data.per_page
);

        } catch (error) {

            if (
                !signal.aborted &&
                version === listVersion
            ) {

                notify(error.message, true);

            }

        } finally {

            if (version === listVersion) {

                get('auLoading').hidden = true;

            }

        }

    }

    // ==========================================
    // 11. XEM CHI TIẾT TÀI KHOẢN
    // ==========================================

    async function openDetail(id, action = null) {

        if (busy) return;

        const version = ++detailVersion;

        try {

            const data = await request(

                API_URL + '?action=detail&id=' +
                encodeURIComponent(id)

            );

            if (
                signal.aborted ||
                version !== detailVersion
            ) return;

            if (
    !data.user ||
    typeof data.user !== 'object' ||
    Array.isArray(data.user) ||
    String(data.user.id) !== String(id) ||
    !['user', 'admin'].includes(data.user.role) ||
    !['active', 'locked', 'deleted'].includes(
        data.user.status
    ) ||
    !data.statistics ||
    typeof data.statistics !== 'object' ||
    Array.isArray(data.statistics) ||
    typeof data.csrf_token !== 'string' ||
    !data.csrf_token
) {

    throw new Error(
        'Dữ liệu chi tiết tài khoản không hợp lệ.'
    );

}

currentUser = data.user;

csrfToken = data.csrf_token;

const user = currentUser;

            get('auDetailAvatar').replaceChildren(
                createAvatar(user)
            );

            get('auDetailName').textContent =
                user.full_name;

            get('auDetailEmail').textContent =
                user.email;

            get('auDetailStudent').textContent =
                user.student_code || '—';

            get('auDetailPhone').textContent =
                user.phone || 'Chưa cập nhật';

            get('auDetailRole').replaceChildren(
                createRole(user.role)
            );

            get('auDetailStatus').replaceChildren(
                createStatus(user.status)
            );

            get('auDetailCreated').textContent =
                formatDate(user.created_at);

            get('auDetailLastLogin').textContent =
                formatDate(user.last_login);

            get('auDetailPosts').textContent =
                data.statistics.posts;

            get('auDetailRequests').textContent =
                data.statistics.requests;

            get('auReason').value = '';

            get('auDetailError').hidden = true;

            const canManage =
                user.role === 'user' &&
                user.status !== 'deleted';

            get('auManagement').hidden = !canManage;

            get('auLock').hidden =
                user.status !== 'active';

            get('auUnlock').hidden =
                user.status !== 'locked';

            get('auProtectedNotice').hidden = canManage;

            get('auProtectedNotice').textContent =
                user.role === 'admin'
                    ? 'Tài khoản Admin được bảo vệ, không thể khóa hoặc xóa tại đây.'
                    : 'Tài khoản đã bị xóa và không thể đăng nhập.';

            if (!get('auDetailDialog').open) {

                get('auDetailDialog').showModal();

            }

            // Nếu nhấn Khóa, Mở khóa hoặc Xóa từ bảng,
            // đưa người dùng đến phần xác nhận thao tác.

            if (action && canManage) {

                get('auReason').focus();

                get('auManagement').scrollIntoView({
                    block: 'nearest'
                });

            }

            initializeIcons();

        } catch (error) {

            if (!signal.aborted) {

                notify(error.message, true);

            }

        }

    }

    // ==========================================
    // 12. KHÓA / MỞ KHÓA / XÓA TÀI KHOẢN
    // ==========================================

    async function performAction(action) {

        if (!currentUser || busy) return;

        const reason = get('auReason').value.trim();

        const errorBox = get('auDetailError');

        errorBox.hidden = true;

        if (!reason || Array.from(reason).length > 1000) {

    errorBox.textContent = !reason
        ? 'Vui lòng nhập lý do thực hiện thao tác.'
        : 'Lý do không được vượt quá 1000 ký tự.';

    errorBox.hidden = false;

    get('auReason').focus();

    return;

}

        const confirmations = {

            lock:
                'Bạn có chắc chắn muốn khóa tài khoản này?',

            unlock:
                'Bạn có muốn mở khóa tài khoản này?',

            delete:
                'Bạn có chắc chắn muốn xóa tài khoản này? '
                + 'Tài khoản sẽ không thể đăng nhập.'

        };

        if (!window.confirm(confirmations[action])) {

            return;

        }

        busy = true;

        const buttons = get('auDetailDialog')
            .querySelectorAll('button');

        buttons.forEach(button => {

            button.disabled = true;

        });

        const body = new FormData();

        body.append('action', action);

        body.append('id', currentUser.id);

        body.append('reason', reason);

        body.append('csrf_token', csrfToken);

        body.append(
            'expected_status',
            currentUser.status
        );

        try {

            const data = await request(API_URL, {

                method: 'POST',

                body: body

            });

            if (signal.aborted) return;

            get('auDetailDialog').close();

            currentUser = null;

            notify(data.message);

            await loadUsers();

        } catch (error) {

            if (!signal.aborted) {

                errorBox.textContent = error.message;

                errorBox.hidden = false;

            }

        } finally {

            busy = false;

            buttons.forEach(button => {

                button.disabled = false;

            });

        }

    }

    // ==========================================
    // 13. SỰ KIỆN CÁC NÚT
    // ==========================================

    get('auLock').addEventListener(
        'click',
        () => performAction('lock')
    );

    get('auUnlock').addEventListener(
        'click',
        () => performAction('unlock')
    );

    get('auDelete').addEventListener(
        'click',
        () => performAction('delete')
    );

    get('auCloseDetail').addEventListener(
        'click',
        function () {

            if (!busy) {

                get('auDetailDialog').close();

            }

        }
    );

    get('auDetailDialog').addEventListener(
        'cancel',
        function (event) {

            if (busy) {

                event.preventDefault();

            }

        }
    );

    // ==========================================
    // 14. TÌM KIẾM VÀ BỘ LỌC
    // ==========================================

    get('auFilterForm').addEventListener(
        'submit',
        function (event) {

            event.preventDefault();

            currentPage = 1;

            loadUsers();

        }
    );

    get('auRole').addEventListener('change', function () {

        currentPage = 1;

        loadUsers();

    });

    get('auStatus').addEventListener('change', function () {

        currentPage = 1;

        loadUsers();

    });

    get('auReset').addEventListener('click', function () {

        get('auFilterForm').reset();

        currentPage = 1;

        loadUsers();

    });

    // Nhấn vào thẻ thống kê để lọc nhanh

    root.querySelectorAll('[data-user-filter]')
        .forEach(button => {

            button.addEventListener('click', function () {

                get('auStatus').value =
                    button.dataset.userFilter;

                currentPage = 1;

                loadUsers();

            });

        });

    // ==========================================
    // 15. XUẤT DANH SÁCH CSV
    // ==========================================

    get('auExport').addEventListener('click', function () {

        const filters = getFilters();

        filters.set('action', 'export');

        window.location.href =
            API_URL + '?' + filters.toString();

    });

    // ==========================================
    // 16. KHỞI TẠO TRANG
    // ==========================================

    const params = new URLSearchParams(
        window.location.search
    );

    get('auKeyword').value =
        params.get('keyword') || '';

    signal.addEventListener('abort', function () {

        if (get('auDetailDialog').open) {

            get('auDetailDialog').close();

        }

    }, { once: true });

    await loadUsers();

};