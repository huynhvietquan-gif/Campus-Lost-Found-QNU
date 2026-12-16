window.initAdminPostsPage = async function (root, signal) {

    if (!root) return;

    // ==========================================
    // 1. KHAI BÁO ĐƯỜNG DẪN VÀ BIẾN
    // ==========================================

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL = BASE_URL + 'backend/php/admin-posts.php';

    const get = id => root.querySelector('#' + id);

    let csrfToken = '';
    let currentPage = 1;
    let totalPages = 1;
    let currentPost = null;
    let currentFilter = 'all';
    let busy = false;
    let listVersion = 0;
    let detailVersion = 0;

    const statusLabels = {
        pending: 'Chờ duyệt',
        searching: 'Đang tìm kiếm',
        finding_owner: 'Đang tìm chủ',
        returned: 'Đã trả lại',
        rejected: 'Bị từ chối'
    };

    const statusClasses = {
        pending: 'status-warning',
        searching: 'status-danger',
        finding_owner: 'status-info',
        returned: 'status-success',
        rejected: 'status-neutral'
    };

    // ==========================================
    // 2. HÀM HỖ TRỢ
    // ==========================================

    function initializeIcons() {

        if (window.lucide) {
            window.lucide.createIcons();
        }

    }

    function notify(message, error = false) {

        const box = get('apMessage');

        box.textContent = message;

        box.className = error
            ? 'ap-message ap-error'
            : 'ap-message ap-success';

        box.hidden = false;

    }

    function formatDate(value) {

        if (!value) return '—';

        const parts = value.substring(0, 10).split('-');

        return parts.reverse().join('/')
            + ' · ' + value.substring(11, 16);

    }

    function postCode(id) {

        return 'TD-' + String(id).padStart(3, '0');

    }

    function createElement(tag, className, text) {

        const element = document.createElement(tag);

        if (className) element.className = className;

        if (text !== undefined) {
            element.textContent = text;
        }

        return element;

    }

    function safeImage(path) {

        if (!path) return null;

        try {

            const url = new URL(
                BASE_URL + path.replace(/^\/+/, ''),
                window.location.origin
            );

            if (
                url.origin === window.location.origin &&
                url.pathname.startsWith(BASE_URL + 'uploads/posts/')
            ) {
                return url.href;
            }

        } catch (error) {
            return null;
        }

        return null;

    }

    function createImage(path) {

        const box = createElement('div', 'ap-image');

        const url = safeImage(path);

        if (url) {

            const image = document.createElement('img');

            image.src = url;
            image.alt = 'Hình ảnh đồ vật';

            image.addEventListener('error', function () {

                box.replaceChildren();

                const icon = document.createElement('i');

                icon.setAttribute('data-lucide', 'image');

                box.appendChild(icon);

                initializeIcons();

            });

            box.appendChild(image);

        } else {

            const icon = document.createElement('i');

            icon.setAttribute('data-lucide', 'image');

            box.appendChild(icon);

        }

        return box;

    }

    function createStatus(status) {

        return createElement(
            'span',
            'admin-status ' +
            (statusClasses[status] || 'status-neutral'),
            statusLabels[status] || status
        );

    }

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

            throw new Error('Phiên đăng nhập đã hết hạn.');

        }

        if (response.status === 403) {

            throw new Error('Không có quyền thực hiện thao tác.');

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
    // 3. LẤY THÔNG TIN BỘ LỌC
    // ==========================================

    function getFilters() {

        return new URLSearchParams({

            keyword: get('apKeyword').value.trim(),

            post_type: get('apType').value,

            category_id: get('apCategory').value,

            status: currentFilter,

            from_date: get('apFromDate').value,

            to_date: get('apToDate').value,

            page: String(currentPage)

        });

    }

    function setFilter(status) {

        currentFilter = status;

        get('apStatus').value = status;

        root.querySelectorAll('[data-post-filter]')
            .forEach(button => {

                button.classList.toggle(
                    'active',
                    button.dataset.postFilter === status
                );

            });

    }

    // ==========================================
    // 4. HIỂN THỊ SỐ LIỆU THỐNG KÊ
    // ==========================================

    function renderStatistics(stats) {

        get('apTotal').textContent = stats.total;

        get('apPending').textContent = stats.pending;

        get('apApproved').textContent = stats.approved;

        get('apReturned').textContent = stats.returned;

        get('apRejected').textContent = stats.rejected;

    }

    function renderCategories(categories) {

        const select = get('apCategory');

        const editSelect = get('apEditCategory');

        const selected = select.value;

        select.replaceChildren(
            new Option('Danh mục: Tất cả', 'all')
        );

        editSelect.replaceChildren();

        categories.forEach(category => {

            select.add(
                new Option(category.name, category.id)
            );

            editSelect.add(
                new Option(
                    category.name +
                    (category.status === 'inactive'
                        ? ' (Ngừng sử dụng)' : ''),
                    category.id
                )
            );

        });

        if (
            Array.from(select.options)
                .some(option => option.value === selected)
        ) {
            select.value = selected;
        }

    }

    // ==========================================
    // 5. HIỂN THỊ DANH SÁCH TIN ĐĂNG
    // ==========================================

    function renderPosts(posts) {

        const tbody = get('apTableBody');

        tbody.replaceChildren();

        get('apEmpty').hidden = posts.length > 0;

        posts.forEach(post => {

            const tr = document.createElement('tr');

            // Đồ vật và mã tin

            const itemCell = document.createElement('td');

            const item = createElement('div', 'ap-item');

            const information = createElement('div');

            information.append(

                createElement(
                    'strong',
                    'ap-item-title',
                    post.title
                ),

                createElement(
                    'small',
                    'ap-muted',
                    postCode(post.id) + ' · ' + post.location
                )

            );

            item.append(
                createImage(post.image_path),
                information
            );

            itemCell.appendChild(item);

            // Loại tin

            const typeCell = document.createElement('td');

            typeCell.appendChild(

                createElement(
                    'span',
                    post.post_type === 'lost'
                        ? 'ap-type-lost'
                        : 'ap-type-found',
                    post.post_type === 'lost'
                        ? 'Mất đồ'
                        : 'Nhặt được'
                )

            );

            // Người đăng

            const ownerCell = document.createElement('td');

            ownerCell.append(

                createElement(
                    'strong',
                    '',
                    post.full_name
                ),

                createElement(
                    'small',
                    'ap-muted',
                    post.student_code || '—'
                )

            );

            // Thời gian đăng

            const dateCell = createElement(
                'td',
                '',
                formatDate(post.created_at)
            );

            // Trạng thái

            const statusCell = document.createElement('td');

            statusCell.appendChild(
                createStatus(post.status)
            );

            if (Number(post.is_hidden) === 1) {

                statusCell.appendChild(
                    createElement(
                        'small',
                        'ap-hidden-label',
                        'Đang ẩn'
                    )
                );

            }

            // Thao tác

            const actionCell = document.createElement('td');

            const button = createElement(
                'button',
                'ap-text-button',
                'Chi tiết'
            );

            button.type = 'button';

            button.addEventListener('click', function () {

                openDetail(post.id);

            });

            actionCell.appendChild(button);

            tr.append(
                itemCell,
                typeCell,
                ownerCell,
                dateCell,
                statusCell,
                actionCell
            );

            tbody.appendChild(tr);

        });

        initializeIcons();

    }

    // ==========================================
    // 6. PHÂN TRANG
    // ==========================================

    function renderPagination(total, perPage) {

        totalPages = Math.max(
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

        get('apResultCount').textContent =
            `Hiển thị ${start}–${end} / ${total} tin đăng`;

        const pagination = get('apPagination');

        pagination.replaceChildren();

        function addButton(label, page, disabled = false) {

            const button = createElement(
                'button',
                'ap-page-button',
                label
            );

            button.type = 'button';
            button.disabled = disabled;

            if (page === currentPage && /^\d+$/.test(label)) {
                button.classList.add('active');
            }

            button.addEventListener('click', function () {

                currentPage = page;

                loadPosts();

            });

            pagination.appendChild(button);

        }

        addButton('‹', currentPage - 1, currentPage === 1);

        const first = Math.max(1, currentPage - 2);

        const last = Math.min(totalPages, currentPage + 2);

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
    // 7. TẢI DANH SÁCH TỪ DATABASE
    // ==========================================

    async function loadPosts() {

        const version = ++listVersion;

        get('apLoading').hidden = false;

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
    !Array.isArray(data.posts) ||
    !Array.isArray(data.categories) ||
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
        'Dữ liệu danh sách bài đăng không hợp lệ.'
    );

}

csrfToken = data.csrf_token;

currentPage = data.page;

renderCategories(data.categories);

renderStatistics(data.statistics);

renderPosts(data.posts);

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

                get('apLoading').hidden = true;

            }

        }

    }

    // ==========================================
    // 8. XEM CHI TIẾT BÀI ĐĂNG
    // ==========================================

    async function openDetail(id) {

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
    !data.post ||
    typeof data.post !== 'object' ||
    Array.isArray(data.post) ||
    String(data.post.id) !== String(id) ||
    !['lost', 'found'].includes(data.post.post_type) ||
    ![
        'pending',
        'searching',
        'finding_owner',
        'returned',
        'rejected'
    ].includes(data.post.status) ||
    typeof data.post.event_time !== 'string' ||
    typeof data.post.version !== 'string' ||
    !/^[a-f0-9]{64}$/.test(data.post.version) ||
    !Array.isArray(data.images) ||
    typeof data.csrf_token !== 'string' ||
    !data.csrf_token
) {

    throw new Error(
        'Dữ liệu chi tiết bài đăng không hợp lệ.'
    );

}

currentPost = data.post;

csrfToken = data.csrf_token;

const post = currentPost;

            get('apDetailTitle').textContent = post.title;

            get('apDetailCode').textContent =
                postCode(post.id);

            get('apDetailStatus').replaceChildren(
                createStatus(post.status)
            );

            get('apDetailOwner').textContent =
                post.full_name + ' · ' +
                (post.student_code || '—');

            get('apDetailType').textContent =
                post.post_type === 'lost'
                    ? 'Mất đồ'
                    : 'Nhặt được';

            get('apDetailCategory').textContent =
                post.category_name;

            get('apDetailLocation').textContent =
                post.location;

            get('apDetailTime').textContent =
                formatDate(post.event_time);

            get('apDetailDescription').textContent =
                post.description;

            get('apDetailReason').textContent =
                post.rejection_reason || 'Không có';

            get('apDetailVisibility').textContent =
                Number(post.is_hidden)
                    ? 'Đang ẩn'
                    : 'Không bị ẩn';

            const gallery = get('apDetailImages');

            gallery.replaceChildren();

            data.images.forEach(image => {

                const url = safeImage(image.image_path);

                if (!url) return;

                const link = document.createElement('a');

                link.href = url;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';

                link.appendChild(
                    createImage(image.image_path)
                );

                gallery.appendChild(link);

            });

            if (!gallery.children.length) {

                gallery.textContent =
                    'Bài đăng không có hình ảnh.';

            }

            // Chỉ tin chờ duyệt mới được duyệt hoặc từ chối

            // Chỉ tin chờ duyệt mới được duyệt hoặc từ chối

get('apApprove').hidden =
    post.status !== 'pending';

get('apReject').hidden =
    post.status !== 'pending';

// Không chỉnh sửa hoặc yêu cầu cập nhật
// đối với tin đã trả lại

get('apEdit').hidden =
    post.status === 'returned';

get('apRequestUpdate').hidden =
    post.status === 'returned';

get('apToggleHidden').textContent =
    Number(post.is_hidden)
        ? 'Hiện lại tin'
        : 'Ẩn tin';

            get('apActionReason').value = '';

            get('apDetailError').hidden = true;

            get('apEditForm').hidden = true;

            get('apEditTitle').value = post.title;

            get('apEditCategory').value =
                String(post.category_id);

            get('apEditLocation').value = post.location;

            get('apEditDescription').value =
                post.description;

            get('apEditTime').value =
                post.event_time.substring(0, 16)
                    .replace(' ', 'T');

            if (!get('apDetailDialog').open) {

                get('apDetailDialog').showModal();

            }

            initializeIcons();

        } catch (error) {

            if (!signal.aborted) {
                notify(error.message, true);
            }

        }

    }

    // ==========================================
    // 9. THỰC HIỆN THAO TÁC QUẢN TRỊ
    // ==========================================

    async function performAction(action) {

        if (!currentPost || busy) return;

        const reason = get('apActionReason').value.trim();

        const errorBox = get('apDetailError');

        errorBox.hidden = true;

        if (!reason || Array.from(reason).length > 1000) {

    errorBox.textContent = !reason
        ? 'Vui lòng nhập lý do thực hiện thao tác.'
        : 'Lý do không được vượt quá 1000 ký tự.';

    errorBox.hidden = false;

    get('apActionReason').focus();

    return;

}

        const confirmations = {

            approve: 'Bạn có chắc chắn muốn duyệt tin này?',

            reject: 'Bạn có chắc chắn muốn từ chối tin này?',

            request_update: 'Gửi yêu cầu cập nhật cho người đăng?',

            hide: 'Bạn có chắc chắn muốn ẩn tin này?',

            show: 'Bạn có muốn hiện lại tin này?',

            delete: 'Bạn có chắc chắn muốn xóa tin này?',

            edit: 'Bạn có muốn lưu nội dung đã chỉnh sửa?'

        };

        if (!window.confirm(confirmations[action])) {

            return;

        }

        busy = true;

        const buttons = get('apDetailDialog')
            .querySelectorAll('button');

        buttons.forEach(button => button.disabled = true);

        const body = new FormData();

        body.append('action', action);

        body.append('id', currentPost.id);

        body.append('csrf_token', csrfToken);

        body.append('reason', reason);

        body.append('version', currentPost.version);

        if (action === 'edit') {

            body.append('title', get('apEditTitle').value);

            body.append(
                'category_id',
                get('apEditCategory').value
            );

            body.append(
                'location',
                get('apEditLocation').value
            );

            body.append(
                'event_time',
                get('apEditTime').value
            );

            body.append(
                'description',
                get('apEditDescription').value
            );

        }

        try {

            const data = await request(API_URL, {

                method: 'POST',

                body: body

            });

            if (signal.aborted) return;

            get('apDetailDialog').close();

            currentPost = null;

            notify(data.message);

            await loadPosts();

        } catch (error) {

            if (!signal.aborted) {

                errorBox.textContent = error.message;

                errorBox.hidden = false;

            }

        } finally {

            busy = false;

            buttons.forEach(
                button => button.disabled = false
            );

        }

    }

    // ==========================================
    // 10. SỰ KIỆN KIỂM DUYỆT
    // ==========================================

    get('apApprove').addEventListener(
        'click',
        () => performAction('approve')
    );

    get('apReject').addEventListener(
        'click',
        () => performAction('reject')
    );

    get('apRequestUpdate').addEventListener(
        'click',
        () => performAction('request_update')
    );

    get('apDelete').addEventListener(
        'click',
        () => performAction('delete')
    );

    get('apToggleHidden').addEventListener(
        'click',
        function () {

            if (!currentPost) return;

            performAction(
                Number(currentPost.is_hidden)
                    ? 'show'
                    : 'hide'
            );

        }
    );

    get('apEdit').addEventListener('click', function () {

        get('apEditForm').hidden =
            !get('apEditForm').hidden;

    });

    get('apEditForm').addEventListener(
        'submit',
        function (event) {

            event.preventDefault();

            performAction('edit');

        }
    );

    get('apCloseDetail').addEventListener(
        'click',
        function () {

            if (!busy) {
                get('apDetailDialog').close();
            }

        }
    );

    get('apDetailDialog').addEventListener(
        'cancel',
        function (event) {

            if (busy) event.preventDefault();

        }
    );

    // ==========================================
    // 11. SỰ KIỆN TÌM KIẾM VÀ LỌC
    // ==========================================

    get('apFilterForm').addEventListener(
        'submit',
        function (event) {

            event.preventDefault();

            currentPage = 1;

            setFilter(get('apStatus').value);

            loadPosts();

        }
    );

    root.querySelectorAll('[data-post-filter]')
        .forEach(button => {

            button.addEventListener('click', function () {

                setFilter(button.dataset.postFilter);

                currentPage = 1;

                loadPosts();

            });

        });

    get('apReset').addEventListener('click', function () {

        get('apFilterForm').reset();

        setFilter('all');

        currentPage = 1;

        loadPosts();

    });

    // ==========================================
    // 12. XUẤT DỮ LIỆU CSV
    // ==========================================

    get('apExport').addEventListener('click', function () {

        const filters = getFilters();

        filters.set('action', 'export');

        window.location.href =
            API_URL + '?' + filters.toString();

    });

    // ==========================================
    // 13. KHỞI TẠO TRANG
    // ==========================================

    const params = new URLSearchParams(
        window.location.search
    );

    get('apKeyword').value =
        params.get('keyword') || '';

    await loadPosts();

    const postId = params.get('id');

    if (
        !signal.aborted &&
        postId &&
        /^\d+$/.test(postId)
    ) {

        await openDetail(postId);

    }

    signal.addEventListener('abort', function () {

        if (get('apDetailDialog').open) {

            get('apDetailDialog').close();

        }

    }, { once: true });

};