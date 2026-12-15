window.initMyPostsPage = async function (root, signal) {

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL = BASE_URL + 'backend/php/my-posts.php';

    const HOME_URL = BASE_URL + 'backend/php/home.php';

    const get = id => root.querySelector('#' + id);

    const searchInput = get('mpSearch');

    const results = get('mpResults');

    const filters = get('mpFilters');

    const message = get('mpMessage');

    const loading = get('mpLoading');

    const empty = get('mpEmpty');

    const deleteDialog = get('mpDeleteDialog');

    const confirmDelete = get('mpConfirmDelete');

    const cancelDelete = get('mpCancelDelete');

    let currentTab = 'posts';

    let currentFilter = 'all';

    let posts = [];

    let requests = [];

    let csrfToken = '';

    let selectedPost = null;

    let busy = false;

    let deleting = false;


    // =========================================
    // 1. TRẠNG THÁI BÀI ĐĂNG
    // =========================================

    const postStatuses = {

        pending: 'Chờ duyệt',

        searching: 'Đang tìm kiếm',

        finding_owner: 'Đang tìm chủ',

        returned: 'Đã trả lại',

        rejected: 'Bị từ chối'

    };


    // =========================================
    // 2. TRẠNG THÁI YÊU CẦU
    // =========================================

    const requestStatuses = {

        processing: 'Đang xử lý',

        confirmed: 'Đã xác nhận',

        cancelled: 'Đã hủy',

        disputed: 'Đang tranh chấp',

        rejected: 'Bị từ chối',

        completed: 'Đã xác nhận'

    };


    // =========================================
    // 3. BỘ LỌC
    // =========================================

    const postFilters = [

        ['all', 'Tất cả'],

        ['searching', 'Đang tìm kiếm'],

        ['finding_owner', 'Đang tìm chủ'],

        ['pending', 'Chờ duyệt'],

        ['returned', 'Đã trả lại'],

        ['rejected', 'Bị từ chối']

    ];

    const requestFilters = [

        ['all', 'Tất cả'],

        ['claim', 'Yêu cầu nhận'],

        ['return', 'Yêu cầu hoàn trả']

    ];


    // =========================================
    // 4. HÀM TẠO PHẦN TỬ
    // =========================================

    function createElement(tag, className = '', text = '') {

        const element = document.createElement(tag);

        if (className) {

            element.className = className;

        }

        element.textContent = text;

        return element;

    }


    // =========================================
    // 5. TẠO ICON
    // =========================================

    function createIcon(name) {

        const icon = document.createElement('i');

        icon.setAttribute('data-lucide', name);

        return icon;

    }

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }


    // =========================================
    // 6. ĐỊNH DẠNG NGÀY
    // =========================================

    function formatDate(value) {

        if (!value) return '—';

        return value.substring(0, 10)

            .split('-')

            .reverse()

            .join('/');

    }


    // =========================================
    // 7. THỜI GIAN TƯƠNG ĐỐI
    // =========================================

    function relativeTime(value) {

        if (!value) return '';

        const date = new Date(

            value.replace(' ', 'T') + '+07:00'

        );

        const seconds = Math.max(

            0,

            Math.floor((Date.now() - date.getTime()) / 1000)

        );

        if (!Number.isFinite(seconds)) {

            return formatDate(value);

        }

        if (seconds < 60) {

            return 'Vừa xong';

        }

        const minutes = Math.floor(seconds / 60);

        if (minutes < 60) {

            return minutes + ' phút trước';

        }

        const hours = Math.floor(minutes / 60);

        if (hours < 24) {

            return hours + ' giờ trước';

        }

        const days = Math.floor(hours / 24);

        return days + ' ngày trước';

    }


    // =========================================
    // 8. HIỂN THỊ THÔNG BÁO
    // =========================================

    function notify(text, error = false) {

        message.textContent = text;

        message.hidden = !text;

        message.classList.toggle('error', error);

    }


    // =========================================
    // 9. GỌI API
    // =========================================

    async function request(options = {}) {

        const response = await fetch(API_URL, {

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

        typeof data.message === 'string'

            ? data.message

            : 'Không thể xử lý dữ liệu.'

    );

}

return data;

    }


    // =========================================
// 10. TẠO HÌNH ẢNH BÀI ĐĂNG
// =========================================

function createImage(path, title) {

    const wrapper = createElement(
        'div',
        'mp-post-image'
    );

    const placeholder = createElement(
        'div',
        'mp-image-placeholder'
    );

    placeholder.append(
        createIcon('image'),
        createElement('span', '', 'Ảnh đồ vật')
    );

    wrapper.appendChild(placeholder);

    // Kiểm tra đường dẫn ảnh.
    if (typeof path !== 'string') {
        return wrapper;
    }

    path = path.trim();

    if (!path.startsWith('uploads/posts/')) {
        return wrapper;
    }

    let url;

    try {

        url = new URL(
            path,
            window.location.origin + BASE_URL
        );

    } catch (error) {

        return wrapper;

    }

    // Kiểm tra an toàn đường dẫn ảnh.
    if (
        url.origin !== window.location.origin ||
        !url.pathname.startsWith(
            BASE_URL + 'uploads/posts/'
        )
    ) {
        return wrapper;
    }

    // Khởi tạo hình ảnh.
    const image = document.createElement('img');

    image.alt = title || 'Ảnh đồ vật';

    image.loading = 'eager';

    image.decoding = 'async';

    image.hidden = false;

    // Hiển thị ảnh khi tải thành công.
    function showImage() {

        image.hidden = false;

        placeholder.hidden = true;

        placeholder.style.display = 'none';

    }

    // Hiển thị ảnh mặc định khi tải thất bại.
    function showPlaceholder() {

        image.hidden = true;

        placeholder.hidden = false;

        placeholder.style.display = '';

        console.warn(
            'Không thể tải ảnh đồ vật:',
            url.href
        );

    }

    // Đăng ký sự kiện tải ảnh.
    image.addEventListener('load', showImage);

    image.addEventListener('error', showPlaceholder);

    wrapper.appendChild(image);

    image.src = url.href;

    // Xử lý ảnh đã có trong bộ nhớ đệm.
    if (image.complete) {

        if (image.naturalWidth > 0) {

            showImage();

        } else {

            showPlaceholder();

        }

    }

    return wrapper;

}


    // =========================================
    // 11. TẠO BADGE TRẠNG THÁI
    // =========================================

    function createStatus(status, type = 'post') {

        const labels = type === 'post'

            ? postStatuses

            : requestStatuses;

        return createElement(

            'span',

            'mp-status status-' + status,

            labels[status] || '—'

        );

    }


    // =========================================
    // 12. TẠO THÔNG TIN CÓ ICON
    // =========================================

    function createMeta(iconName, text) {

        const meta = createElement('div', 'mp-meta');

        meta.append(

            createIcon(iconName),

            createElement('span', '', text)

        );

        return meta;

    }


    // =========================================
    // 13. TẠO NÚT CHỨC NĂNG
    // =========================================

    function createLink(text, iconName, href, className) {

        const link = createElement(

            'a',

            'mp-button ' + className

        );

        link.href = href;

        link.append(

            createIcon(iconName),

            createElement('span', '', text)

        );

        return link;

    }

    function createButton(text, iconName, className) {

        const button = createElement(

            'button',

            'mp-button ' + className

        );

        button.type = 'button';

        button.append(

            createIcon(iconName),

            createElement('span', '', text)

        );

        return button;

    }


    // =========================================
    // 14. MỞ HỘP THOẠI XÓA
    // =========================================

    function openDeleteDialog(post) {

        selectedPost = post;

        get('mpDeleteName').textContent = post.title;

        deleteDialog.showModal();

    }


    // =========================================
    // 15. TẠO THẺ BÀI ĐĂNG
    // =========================================

    function createPostCard(post) {

        const card = createElement(

            'article',

            'mp-post-card'

        );

        const image = createImage(

            post.image_path,

            post.title

        );

        const content = createElement(

            'div',

            'mp-post-content'

        );

        const header = createElement(

            'div',

            'mp-post-header'

        );

        const title = createElement(

            'h3',

            'mp-post-title',

            post.title

        );

        header.append(

            title,

            createStatus(post.status)

        );


        // Loại tin

        const type = createElement(

            'span',

            'mp-post-type type-' + post.post_type,

            post.post_type === 'lost'

                ? 'Đồ bị mất'

                : 'Nhặt được'

        );


        // Thông tin bài đăng

        const meta = createElement(

            'div',

            'mp-post-meta'

        );

        meta.append(

            createMeta('map-pin', post.location),

            createMeta(

                'calendar-days',

                'Ngày đăng: ' + formatDate(post.created_at)

            )

        );

        content.append(header, type, meta);


        // Số yêu cầu

        if (Number(post.request_count) > 0) {

            content.appendChild(

                createMeta(

                    'clipboard-list',

                    post.request_count + ' yêu cầu'

                )

            );

        }


        // Lý do từ chối

        if (

            post.status === 'rejected'

            && post.rejection_reason

        ) {

            const reason = createElement(

                'div',

                'mp-rejection-reason',

                'Lý do từ chối: ' + post.rejection_reason

            );

            content.appendChild(reason);

        }


        // Tin bị quản trị viên ẩn

        if (Number(post.is_hidden) === 1) {

            content.appendChild(

                createElement(

                    'div',

                    'mp-rejection-reason',

                    'Bài đăng đang bị quản trị viên ẩn.'

                )

            );

        }


        // Các nút chức năng

        const actions = createElement(

            'div',

            'mp-post-actions'

        );


        // Xem chi tiết

        const viewButton = createButton(

            'Xem chi tiết',

            'eye',

            'mp-button-secondary'

        );

        viewButton.addEventListener('click', function () {

            showPostDetail(post);

        });

        actions.appendChild(viewButton);


        // Xử lý yêu cầu

        if (Number(post.request_count) > 0) {

            const processButton = createLink(

                'Xử lý yêu cầu',

                'clipboard-check',

                HOME_URL

                    + '?page=request-process&id='

                    + encodeURIComponent(post.id),

                'mp-button-primary'

            );

            actions.appendChild(processButton);

        }


        // Chỉnh sửa bài đăng

        if (post.can_edit) {

            const editButton = createLink(

                'Sửa',

                'pencil',

                HOME_URL

                    + '?page=post-edit&id='

                    + encodeURIComponent(post.id),

                'mp-button-secondary'

            );

            actions.appendChild(editButton);

        }


        // Xóa bài đăng

        const deleteButton = createButton(

            'Xóa',

            'trash-2',

            'mp-button-danger'

        );

        deleteButton.disabled = !post.can_delete;

        if (!post.can_delete) {

            deleteButton.title =

                'Bài đăng đang có yêu cầu chưa hoàn tất.';

        }

        deleteButton.addEventListener('click', function () {

            openDeleteDialog(post);

        });

        actions.appendChild(deleteButton);

        content.appendChild(actions);

        card.append(image, content);

        return card;

    }


    // =========================================
    // 16. XEM CHI TIẾT TIN CÁ NHÂN
    // =========================================

    function showPostDetail(post) {

        const container = get('mpDetailContent');

        container.replaceChildren();

        const image = createImage(

            post.image_path,

            post.title

        );

        const title = createElement(

            'h3',

            'mp-detail-title',

            post.title

        );

        const status = createStatus(post.status);

        const description = createElement(

            'p',

            'mp-description',

            post.description

        );

        container.append(

            image,

            title,

            status,

            createMeta('tag', post.category_name),

            createMeta('map-pin', post.location),

            createMeta(

                'calendar-days',

                'Thời gian: ' + formatDate(post.event_time)

            ),

            createMeta(

                'clock',

                'Ngày đăng: ' + formatDate(post.created_at)

            ),

            createElement('h4', '', 'Mô tả đồ vật'),

            description

        );

        if (post.rejection_reason) {

            container.appendChild(

                createElement(

                    'div',

                    'mp-rejection-reason',

                    'Lý do từ chối: ' + post.rejection_reason

                )

            );

        }

        initializeIcons();

        get('mpDetailDialog').showModal();

    }


    // =========================================
    // 17. TẠO THẺ YÊU CẦU
    // =========================================

    function createRequestCard(item) {

        const card = createElement(

            'article',

            'mp-request-card'

        );

        const icon = createElement(

            'div',

            'mp-request-icon'

        );

        icon.appendChild(

            createIcon(

                item.request_type === 'claim'

                    ? 'hand-helping'

                    : 'package-check'

            )

        );

        const content = createElement(

            'div',

            'mp-request-content'

        );

        let heading;

        if (item.status === 'processing') {

            heading = item.request_type === 'claim'

                ? 'Có yêu cầu nhận đồ mới'

                : 'Có yêu cầu trả đồ mới';

        } else {

            heading = item.request_type === 'claim'

                ? 'Yêu cầu nhận đồ'

                : 'Yêu cầu hoàn trả';

        }

        content.append(

            createElement('h3', '', heading),

            createElement(

                'p',

                'mp-request-item-title',

                item.title

            ),

            createMeta(

                'clipboard-list',

                'Mã yêu cầu: YC'

                    + String(item.id).padStart(3, '0')

            ),

            createMeta(

                'user-round',

                'Người yêu cầu: ' + item.requester_name

            ),

            createMeta(

                'calendar-days',

                'Ngày gửi: ' + formatDate(item.created_at)

            )

        );


        // Khu vực trạng thái và thao tác

        const side = createElement(

            'div',

            'mp-request-side'

        );

        const time = createElement(

            'span',

            'mp-relative-time',

            relativeTime(item.created_at)

        );

        const status = createStatus(

            item.status,

            'request'

        );

        const processButton = createLink(

            'Xử lý yêu cầu',

            'arrow-right',

            HOME_URL

                + '?page=request-process&id='

                + encodeURIComponent(item.post_id)

                + '&request_id='

                + encodeURIComponent(item.id),

            'mp-button-primary'

        );

        side.append(time, status, processButton);

        card.append(icon, content, side);

        return card;

    }


    // =========================================
    // 18. HIỂN THỊ BỘ LỌC
    // =========================================

    function renderFilters() {

        filters.replaceChildren();

        const items = currentTab === 'posts'

            ? postFilters

            : requestFilters;

        items.forEach(function ([value, label]) {

            const button = createElement(

                'button',

                'mp-filter-button',

                label

            );

            button.type = 'button';

            button.classList.toggle(

                'active',

                currentFilter === value

            );

            button.setAttribute(

                'aria-pressed',

                String(currentFilter === value)

            );

            button.addEventListener('click', function () {

                currentFilter = value;

                renderFilters();

                renderResults();

            });

            filters.appendChild(button);

        });

    }


    // =========================================
    // 19. TÌM KIẾM VÀ LỌC
    // =========================================

   function normalize(value) {

    return String(value ?? '')

        .toLowerCase()

        .normalize('NFD')

        .replace(/[\u0300-\u036f]/g, '')

        .replace(/đ/g, 'd')

        .replace(/\s+/g, ' ')

        .trim();

}

    function renderResults() {

        results.replaceChildren();

        const keyword = normalize(

            searchInput.value.trim()

        );

        const source = currentTab === 'posts'

            ? posts

            : requests;

        const filtered = source.filter(function (item) {

            const searchableTitle = normalize(item.title);

const keywords = keyword
    .split(' ')
    .filter(Boolean);

const matchesKeyword = keywords.every(
    function (word) {

        return searchableTitle.includes(word);

    }
);

            const value = currentTab === 'posts'

                ? item.status

                : item.request_type;

            const matchesFilter =

                currentFilter === 'all'

                || currentFilter === value;

            return matchesKeyword && matchesFilter;

        });

        get('mpResultCount').textContent =

            filtered.length

            + (

                currentTab === 'posts'

                    ? ' bài đăng'

                    : ' yêu cầu'

            );

        empty.hidden = filtered.length !== 0;

        get('mpEmptyTitle').textContent =

            currentTab === 'posts'

                ? 'Không tìm thấy bài đăng phù hợp'

                : 'Không tìm thấy yêu cầu phù hợp';

        filtered.forEach(function (item) {

            results.appendChild(

                currentTab === 'posts'

                    ? createPostCard(item)

                    : createRequestCard(item)

            );

        });

        initializeIcons();

    }


    // =========================================
    // 20. CHUYỂN TAB
    // =========================================

    function switchTab(tab) {

        currentTab = tab;

        currentFilter = 'all';

        searchInput.value = '';

        root.querySelectorAll('[data-mp-tab]')

            .forEach(function (button) {

                const active =

                    button.dataset.mpTab === tab;

                button.classList.toggle(

                    'active',

                    active

                );

                button.setAttribute(

                    'aria-selected',

                    String(active)

                );

            });

        searchInput.placeholder = tab === 'posts'

            ? 'Tìm bài đăng của bạn...'

            : 'Tìm kiếm yêu cầu theo tên đồ vật...';

        renderFilters();

        renderResults();

    }


    // =========================================
    // 21. HIỂN THỊ THỐNG KÊ
    // =========================================

    function renderStatistics(statistics) {

        get('mpTotalPosts').textContent =

            statistics.total_posts;

        get('mpPendingPosts').textContent =

            statistics.pending_posts;

        get('mpActivePosts').textContent =

            statistics.active_posts;

        get('mpTotalRequests').textContent =

            statistics.total_requests;

    }


    // =========================================
    // 22. TẢI DỮ LIỆU
    // =========================================

    async function loadData() {

        if (busy) return;

        busy = true;

        loading.hidden = false;

        results.hidden = true;

        empty.hidden = true;

        try {

            const data = await request();

if (signal.aborted) return;

if (
    !Array.isArray(data.posts) ||
    !Array.isArray(data.requests) ||
    !data.statistics ||
    typeof data.statistics !== 'object' ||
    Array.isArray(data.statistics) ||
    typeof data.csrf_token !== 'string'
) {

    throw new Error(
        'Dữ liệu danh sách bài đăng không hợp lệ.'
    );

}

csrfToken = data.csrf_token;

posts = data.posts;

requests = data.requests;

renderStatistics(data.statistics);

            renderFilters();

            renderResults();

            results.hidden = false;

        } catch (error) {

            if (!signal.aborted) {

                notify(error.message, true);

            }

        } finally {

            loading.hidden = true;

            busy = false;

        }

    }


    // =========================================
    // 23. XÓA BÀI ĐĂNG
    // =========================================

    async function deletePost() {

        if (!selectedPost || deleting) return;

        deleting = true;

        confirmDelete.disabled = true;

        cancelDelete.disabled = true;

        confirmDelete.textContent = 'Đang xóa...';

        const body = new FormData();

        body.append('action', 'delete');

        body.append('post_id', selectedPost.id);

        body.append('csrf_token', csrfToken);

        try {

            const data = await request({

                method: 'POST',

                body: body

            });

            if (signal.aborted) return;

            deleteDialog.close();

            selectedPost = null;

            notify(data.message);

            await loadData();

        } catch (error) {

            if (!signal.aborted) {

                deleteDialog.close();

                notify(error.message, true);

            }

        } finally {

            deleting = false;

            confirmDelete.disabled = false;

            cancelDelete.disabled = false;

            confirmDelete.textContent = 'Xóa bài đăng';

        }

    }


    // =========================================
    // 24. SỰ KIỆN
    // =========================================

    root.querySelectorAll('[data-mp-tab]')

        .forEach(function (button) {

            button.addEventListener('click', function () {

                switchTab(button.dataset.mpTab);

            });

        });

    searchInput.addEventListener('input', renderResults);

    get('mpSearchForm').addEventListener(

        'submit',

        function (event) {

            event.preventDefault();

            renderResults();

        }

    );

    confirmDelete.addEventListener('click', deletePost);

    cancelDelete.addEventListener('click', function () {

        if (!deleting) {

            deleteDialog.close();

            selectedPost = null;

        }

    });

    deleteDialog.addEventListener('cancel', function (event) {

        if (deleting) {

            event.preventDefault();

        }

    });

    get('mpCloseDetail').addEventListener(

        'click',

        function () {

            get('mpDetailDialog').close();

        }

    );


    // =========================================
    // 25. KHỞI TẠO TRANG
    // =========================================

    initializeIcons();

    renderFilters();

    await loadData();

};