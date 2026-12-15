window.initSearchPage = async function (root, signal) {

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/search.php';

    const form = root.querySelector('#searchForm');
    const keyword = root.querySelector('#searchKeyword');
    const category = root.querySelector('#searchCategory');
    const location = root.querySelector('#searchLocation');
    const type = root.querySelector('#searchType');
    const status = root.querySelector('#searchStatus');
    const time = root.querySelector('#searchTime');
    const dateRange = root.querySelector('#searchDateRange');
    const fromDate = root.querySelector('#searchFromDate');
    const toDate = root.querySelector('#searchToDate');

    const results = root.querySelector('#searchResults');
    const count = root.querySelector('#searchCount');
    const message = root.querySelector('#searchMessage');
    const more = root.querySelector('#searchMore');
    const clear = root.querySelector('#searchClear');
    const submit = root.querySelector('#searchSubmit');

    let offset = 0;
let busy = false;
let hasMore = false;

// Lưu bộ lọc của lần tìm kiếm hiện tại
let activeSearchParams = null;

const limit = 4;

    // ======================================
    // 1. TRẠNG THÁI BÀI ĐĂNG
    // ======================================

    const statuses = {

        searching: 'Đang tìm kiếm',

        finding_owner: 'Đang tìm chủ',

        returned: 'Đã trả lại'

    };

    // ======================================
    // 2. KHỞI TẠO ICON
    // ======================================

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }
    }

    // ======================================
    // 3. TẠO PHẦN TỬ HTML AN TOÀN
    // ======================================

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

    function createIcon(name) {

        const icon = document.createElement('i');

        icon.setAttribute('data-lucide', name);

        return icon;
    }

    // ======================================
    // 4. ĐỊNH DẠNG NGÀY
    // ======================================

    function formatDate(value) {

        if (!value) {

            return '';

        }

        const date = value.substring(0, 10);

        const parts = date.split('-');

        if (parts.length !== 3) {

            return date;

        }

        return parts[2] + '/'
            + parts[1] + '/'
            + parts[0];
    }

    // ======================================
    // 5. KIỂM TRA ĐƯỜNG DẪN ẢNH
    // ======================================

    function getImageUrl(path) {

        if (
            typeof path !== 'string'
            || !path.startsWith('uploads/posts/')
        ) {

            return null;

        }

        try {

            const url = new URL(
                path,
                window.location.origin + BASE_URL
            );

            if (
                url.origin !== window.location.origin
                || !url.pathname.startsWith(
                    BASE_URL + 'uploads/posts/'
                )
            ) {

                return null;

            }

            return url.href;

        } catch {

            return null;

        }
    }

    // ======================================
    // 6. TẠO ẢNH ĐỒ VẬT
    // ======================================

    function createImage(post) {

        const wrapper = createElement(
            'div',
            'search-card-image'
        );

        const placeholder = createElement(
            'div',
            'search-image-placeholder'
        );

        placeholder.append(
            createIcon('image'),
            createElement('span', '', 'Ảnh đồ vật')
        );

        wrapper.appendChild(placeholder);

        const imageUrl = getImageUrl(post.image_path);

        if (imageUrl) {

            const image = document.createElement('img');

            image.alt = post.title;
            image.loading = 'lazy';

            image.addEventListener('load', function () {

                placeholder.hidden = true;

            });

            image.addEventListener('error', function () {

                image.remove();

                placeholder.hidden = false;

            });

            image.src = imageUrl;

            wrapper.appendChild(image);

        }

        return wrapper;
    }

    // ======================================
    // 7. TẠO THẺ BÀI ĐĂNG
    // ======================================

    function createPostCard(post) {

        const card = createElement(
            'article',
            'search-post-card'
        );

        card.appendChild(createImage(post));

        const body = createElement(
            'div',
            'search-card-body'
        );

        const heading = createElement(
            'div',
            'search-card-heading'
        );

        const title = createElement(
            'h3',
            '',
            post.title
        );

        const badge = createElement(
            'span',
            'search-type-badge',
            post.post_type === 'lost'
                ? 'Đã bị mất'
                : 'Nhặt được'
        );

        badge.classList.add(
            post.post_type === 'lost'
                ? 'type-lost'
                : 'type-found'
        );

        heading.append(title, badge);

        const statusBadge = createElement(
            'span',
            'search-status-badge',
            statuses[post.status] || ''
        );

        statusBadge.classList.add(
            'status-' + post.status
        );

        const metadata = createElement(
            'div',
            'search-card-meta'
        );

        const place = createElement(
            'span',
            'search-meta-item'
        );

        place.append(
            createIcon('map-pin'),
            createElement('span', '', post.location)
        );

        const date = createElement(
            'span',
            'search-meta-item'
        );

        date.append(
            createIcon('clock'),
            createElement(
                'span',
                '',
                formatDate(post.created_at)
            )
        );

        metadata.append(place, date);

        const detail = createElement(
            'a',
            'search-detail-button',
            'Xem chi tiết'
        );

        detail.href =
    BASE_URL
    + 'backend/php/home.php?page=detail&id='
    + encodeURIComponent(post.id);

// Lưu bộ lọc trước khi xem chi tiết
detail.addEventListener('click', function () {

    const savedParams =
        activeSearchParams || buildParams();

    sessionStorage.setItem(
        'hao_search_filters',
        savedParams.toString()
    );

});

        body.append(
            heading,
            statusBadge,
            metadata,
            detail
        );

        card.appendChild(body);

        return card;
    }

    // ======================================
    // 8. GỌI API
    // ======================================

    async function request(params) {

        const response = await fetch(
            API_URL + '?' + params.toString(),
            {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                signal: signal
            }
        );

        if (response.status === 401) {

            window.location.replace(
                BASE_URL + 'frontend/html/login.html'
            );

            throw new Error(
                'Phiên đăng nhập đã hết hạn.'
            );

        }

        const data = await response.json();

        if (!response.ok || !data.success) {

            throw new Error(
                data.message
                || 'Không thể tải dữ liệu tìm kiếm.'
            );

        }

        return data;
    }

    // ======================================
    // 9. TẢI DANH MỤC VÀ KHU VỰC
    // ======================================

    async function loadFilters() {

        const params = new URLSearchParams({
            action: 'init'
        });

        const data = await request(params);

        if (signal.aborted) {

            return;

        }

        data.categories.forEach(function (item) {

            const option = document.createElement('option');

            option.value = item.id;
            option.textContent = item.name;

            category.appendChild(option);

        });

        data.locations.forEach(function (item) {

            const option = document.createElement('option');

            option.value = item;
            option.textContent = item;

            location.appendChild(option);

        });
    }

    // ======================================
    // 10. CẬP NHẬT TRẠNG THÁI TẢI
    // ======================================

    function setBusy(value) {

        busy = value;

        Array.from(form.elements).forEach(
            function (element) {

                element.disabled = value;

            }
        );

        clear.disabled = value;
        more.disabled = value;

        submit.textContent = value
            ? 'Đang tải...'
            : 'Tìm kiếm';

        more.textContent = value
            ? 'Đang tải...'
            : 'Tải thêm';
    }

    // ======================================
    // 11. TẠO THAM SỐ TÌM KIẾM
    // ======================================

    function buildParams() {

        const params = new URLSearchParams({

            action: 'search',

            keyword: keyword.value.trim(),

            category_id: category.value,

            location: location.value,

            post_type: type.value,

            status: status.value,

            time: time.value,

            limit: String(limit),

            offset: String(offset)

        });

        if (time.value === 'custom') {

            params.set('from_date', fromDate.value);

            params.set('to_date', toDate.value);

        }

        return params;
    }

    // ======================================
    // 12. KIỂM TRA KHOẢNG THỜI GIAN
    // ======================================

    function validateDates() {

    message.textContent = '';

    // Kiểm tra độ dài từ khóa
    const searchKeyword = keyword.value.trim();

    if (Array.from(searchKeyword).length > 200) {

        message.textContent =
            'Từ khóa không được vượt quá 200 ký tự.';

        keyword.focus();

        return false;

    }

    // Không cần kiểm tra ngày nếu không chọn tùy chỉnh
    if (time.value !== 'custom') {

        return true;

    }

    // Kiểm tra ngày không hợp lệ
    if (
        fromDate.validity.badInput ||
        toDate.validity.badInput
    ) {

        message.textContent =
            'Ngày tìm kiếm không hợp lệ.';

        return false;

    }

    // Kiểm tra đã nhập đầy đủ ngày hay chưa
    if (!fromDate.value || !toDate.value) {

        message.textContent =
            'Vui lòng chọn đầy đủ ngày bắt đầu và ngày kết thúc.';

        return false;

    }

    // Kiểm tra thứ tự ngày
    if (fromDate.value > toDate.value) {

        message.textContent =
            'Ngày bắt đầu không được lớn hơn ngày kết thúc.';

        return false;

    }

    return true;
}

    // ======================================
    // 13. TÌM KIẾM BÀI ĐĂNG
    // ======================================

    async function loadPosts(append = false) {

    if (busy || signal.aborted) {
        return;
    }

    // Tìm kiếm mới
    if (!append) {

        if (!validateDates()) {
            return;
        }

        offset = 0;
        hasMore = false;

        // Lưu bộ lọc của lần tìm kiếm mới
        activeSearchParams = buildParams();

        results.replaceChildren();

        count.textContent = 'Đang tìm kiếm...';

        more.hidden = true;

    } else {

        // Chỉ tải thêm khi còn dữ liệu
        if (!hasMore || !activeSearchParams) {
            return;
        }

    }

    message.textContent = '';

    setBusy(true);

    try {

        // Sử dụng bộ lọc đã được lưu
        const params = new URLSearchParams(
            activeSearchParams
        );

        // Cập nhật vị trí phân trang
        params.set('offset', String(offset));

        params.set('limit', String(limit));

        const data = await request(params);

        if (signal.aborted) {
            return;
        }

        count.textContent =
            'Tìm thấy ' + data.total + ' bài đăng';

        data.posts.forEach(function (post) {

            results.appendChild(
                createPostCard(post)
            );

        });

        offset += data.posts.length;

        // Dừng tải thêm nếu API không còn bài đăng
        hasMore =
            Boolean(data.has_more)
            && data.posts.length > 0;

        more.hidden = !hasMore;

        if (data.total === 0) {

            results.replaceChildren();

            const empty = createElement(
                'div',
                'search-empty'
            );

            empty.append(
                createIcon('search-x'),

                createElement(
                    'h3',
                    '',
                    'Không tìm thấy đồ vật phù hợp'
                ),

                createElement(
                    'p',
                    '',
                    'Hãy thử từ khóa hoặc bộ lọc khác.'
                )
            );

            results.appendChild(empty);

        }

        initializeIcons();

    } catch (error) {

        if (!signal.aborted) {

            message.textContent = error.message;

            if (!append) {

                count.textContent =
                    'Không thể tải kết quả';

            }

        }

    } finally {

        if (!signal.aborted) {

            setBusy(false);

        }

    }
}

    // ======================================
    // 14. XỬ LÝ TÌM KIẾM
    // ======================================

    form.addEventListener('submit', function (event) {

        event.preventDefault();

        loadPosts();

    });

    // ======================================
    // 15. XỬ LÝ BỘ LỌC
    // ======================================

    [category, location, type, status].forEach(
        function (element) {

            element.addEventListener(
                'change',
                function () {

                    loadPosts();

                }
            );

        }
    );

    time.addEventListener('change', function () {

    const isCustom = time.value === 'custom';

    dateRange.hidden = !isCustom;

    message.textContent = '';

    // Kiểm tra khoảng thời gian trước khi tìm kiếm
    if (isCustom && !validateDates()) {

        return;

    }

    loadPosts();

});

// Kiểm tra khi người dùng thay đổi ngày
[fromDate, toDate].forEach(function (element) {

    element.addEventListener('change', function () {

        if (time.value !== 'custom') {

            return;

        }

        if (!validateDates()) {

            return;

        }

        loadPosts();

    });

});

    // ======================================
    // 16. XÓA BỘ LỌC
    // ======================================

    clear.addEventListener('click', function () {

        if (busy) {

            return;

        }

        form.reset();

        dateRange.hidden = true;

        loadPosts();

    });

    // ======================================
    // 17. TẢI THÊM BÀI ĐĂNG
    // ======================================

    more.addEventListener('click', function () {

        if (hasMore) {

            loadPosts(true);

        }

    });

    // ======================================
    // 18. NHẬN TỪ KHÓA TỪ TRANG CHỦ
    // ======================================

    const initialParams = new URLSearchParams(
        window.location.search
    );

    keyword.value =
        initialParams.get('keyword') || '';

    // ======================================
    // 19. KHỞI TẠO TRANG
    // ======================================

    setBusy(true);

    try {

    await loadFilters();

    // Khôi phục bộ lọc khi quay lại từ trang chi tiết
    const shouldRestore = sessionStorage.getItem(
        'hao_restore_search'
    ) === '1';

    const savedFilters = sessionStorage.getItem(
        'hao_search_filters'
    );

    // Chỉ khôi phục một lần
    sessionStorage.removeItem('hao_restore_search');

    sessionStorage.removeItem('hao_search_filters');

    if (
        !signal.aborted &&
        shouldRestore &&
        savedFilters &&
        !initialParams.has('keyword')
    ) {

        const saved = new URLSearchParams(
            savedFilters
        );

        keyword.value =
            saved.get('keyword') || '';

        category.value =
            saved.get('category_id') || '';

        location.value =
            saved.get('location') || '';

        type.value =
            saved.get('post_type') || '';

        status.value =
            saved.get('status') || '';

        time.value =
            saved.get('time') || '';

        fromDate.value =
            saved.get('from_date') || '';

        toDate.value =
            saved.get('to_date') || '';

        dateRange.hidden =
            time.value !== 'custom';

    }

} catch (error) {

        if (!signal.aborted) {

            message.textContent = error.message;

        }

        return;

    } finally {

        if (!signal.aborted) {

            setBusy(false);

        }

    }

    if (!signal.aborted) {

        await loadPosts();

    }
};