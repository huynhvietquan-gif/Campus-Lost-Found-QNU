window.initDetailPage = async function (root, signal) {

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/detail.php';

    const params = new URLSearchParams(
        window.location.search
    );

    const postId = params.get('id');

    const loading = root.querySelector('#detailLoading');
    const message = root.querySelector('#detailMessage');
    const content = root.querySelector('#detailContent');

    const title = root.querySelector('#detailTitle');
    const subtitle = root.querySelector('#detailSubtitle');
    const status = root.querySelector('#detailStatus');

    const image = root.querySelector('#detailImage');
    const placeholder = root.querySelector('#detailPlaceholder');

    const previous = root.querySelector('#detailPrevious');
    const next = root.querySelector('#detailNext');
    const counter = root.querySelector('#detailCounter');
    const thumbnails = root.querySelector('#detailThumbnails');

    const actionTitle = root.querySelector('#detailActionTitle');
    const actionText = root.querySelector('#detailActionText');
    const actionButton = root.querySelector('#detailActionButton');

    let images = [];
    let currentImage = 0;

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
    // 3. ĐỊNH DẠNG THỜI GIAN
    // ======================================

    function formatDate(value, includeTime = false) {

        if (!value) {

            return 'Không có thông tin';

        }

        const parts = value.substring(0, 10).split('-');

        if (parts.length !== 3) {

            return value;

        }

        let result =
            parts[2] + '/'
            + parts[1] + '/'
            + parts[0];

        if (includeTime && value.length >= 16) {

            result += ' - ' + value.substring(11, 16);

        }

        return result;
    }

    // ======================================
    // 4. KIỂM TRA ĐƯỜNG DẪN HÌNH ẢNH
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
    // 5. HIỂN THỊ THÔNG BÁO LỖI
    // ======================================

    function showError(text) {

        loading.hidden = true;

        content.hidden = true;

        message.textContent = text;

        message.hidden = false;

    }

    // ======================================
    // 6. HIỂN THỊ HÌNH ẢNH
    // ======================================

    image.addEventListener('load', function () {

        if (!signal.aborted) {

            image.hidden = false;

            placeholder.hidden = true;

        }

    });

    image.addEventListener('error', function () {

        image.hidden = true;

        placeholder.hidden = false;

    });

    function renderImage() {

        image.hidden = true;

        placeholder.hidden = false;

        if (images.length === 0) {

            image.removeAttribute('src');

            previous.hidden = true;
            next.hidden = true;
            counter.hidden = true;
            thumbnails.hidden = true;

            return;

        }

        image.src = images[currentImage];

        previous.hidden = images.length <= 1;
        next.hidden = images.length <= 1;
        counter.hidden = images.length <= 1;

        counter.textContent =
            (currentImage + 1) + ' / ' + images.length;

        thumbnails.querySelectorAll('button').forEach(

            function (button, index) {

                button.classList.toggle(
                    'active',
                    index === currentImage
                );

                button.setAttribute(
                    'aria-pressed',
                    String(index === currentImage)
                );

            }

        );
    }

    // ======================================
    // 7. DANH SÁCH ẢNH THU NHỎ
    // ======================================

    function renderThumbnails() {

        thumbnails.replaceChildren();

        thumbnails.hidden = images.length <= 1;

        images.forEach(function (url, index) {

            const button = document.createElement('button');

            button.type = 'button';

            button.className = 'detail-thumbnail';

            button.setAttribute(
                'aria-label',
                'Xem ảnh ' + (index + 1)
            );

            const thumbnail = document.createElement('img');

thumbnail.alt = 'Ảnh đồ vật ' + (index + 1);

thumbnail.loading = 'lazy';

// Xử lý trường hợp ảnh không tồn tại
thumbnail.addEventListener('error', function () {

    thumbnail.hidden = true;

    const fallback = document.createElement('span');

    fallback.textContent = 'Ảnh lỗi';

    fallback.style.fontSize = '11px';

    button.appendChild(fallback);

}, { once: true });

thumbnail.src = url;

button.appendChild(thumbnail);
            button.addEventListener('click', function () {

                currentImage = index;

                renderImage();

            });

            thumbnails.appendChild(button);

        });
    }

    // ======================================
    // 8. CHUYỂN ẢNH
    // ======================================

    previous.addEventListener('click', function () {

        if (images.length === 0) {

            return;

        }

        currentImage =
            (currentImage - 1 + images.length)
            % images.length;

        renderImage();

    });

    next.addEventListener('click', function () {

        if (images.length === 0) {

            return;

        }

        currentImage =
            (currentImage + 1) % images.length;

        renderImage();

    });

    // ======================================
    // 9. HIỂN THỊ NÚT CHỨC NĂNG
    // ======================================

    function renderAction(post) {

        actionButton.hidden = true;

        actionButton.removeAttribute('href');

        // Đồ vật đã được trao trả

        if (post.status === 'returned') {

            actionTitle.textContent =
                'Đồ vật đã được trả lại';

            actionText.textContent =
                'Bài đăng này đã hoàn tất và không tiếp nhận yêu cầu mới.';

            return;

        }

        // Bài đăng của chính người dùng

        if (post.is_owner) {

            actionTitle.textContent =
                'Đây là bài đăng của bạn';

            actionText.textContent =
                'Bạn không thể gửi yêu cầu đối với bài đăng của chính mình.';

            return;

        }

        // Đồ vật nhặt được

        if (
            post.status === 'finding_owner'
            && post.post_type === 'found'
        ) {

            actionTitle.textContent =
                'Bạn là chủ sở hữu đồ vật này?';

            actionText.textContent =
                'Gửi yêu cầu kèm đặc điểm nhận dạng và bằng chứng sở hữu để người nhặt được xác minh.';

            actionButton.querySelector('span').textContent =
                'Gửi yêu cầu nhận lại';

            actionButton.href =
                BASE_URL
                + 'backend/php/home.php?page=request-create&id='
                + encodeURIComponent(post.id);

            actionButton.hidden = false;

        }

        // Đồ vật bị mất

        else if (
            post.status === 'searching'
            && post.post_type === 'lost'
        ) {

            actionTitle.textContent =
                'Bạn là người nhặt đồ vật này?';

            actionText.textContent =
                'Gửi yêu cầu kèm đặc điểm nhận dạng và hình ảnh vật để người bị mất xác minh.';

            actionButton.querySelector('span').textContent =
                'Thông báo đã nhặt được';

            actionButton.href =
                BASE_URL
                + 'backend/php/home.php?page=request-create&id='
                + encodeURIComponent(post.id);

            actionButton.hidden = false;

        } else {

            actionTitle.textContent =
                'Không thể gửi yêu cầu';

            actionText.textContent =
                'Bài đăng hiện không tiếp nhận yêu cầu mới.';

        }
    }

    // ======================================
    // 10. HIỂN THỊ THÔNG TIN ĐỒ VẬT
    // ======================================

    function renderPost(post) {

        title.textContent = post.title;

        subtitle.textContent =
            post.post_type === 'found'
                ? 'Thông tin đồ vật được nhặt tại trường'
                : 'Thông tin đồ vật bị mất tại trường';

        status.textContent =
            statuses[post.status] || '';

        status.className =
            'detail-status status-' + post.status;

        root.querySelector('#detailCategory').textContent =
            post.category_name;

        root.querySelector('#detailLocation').textContent =
            post.location;

        root.querySelector('#detailEventTime').textContent =
            formatDate(post.event_time, true);

        root.querySelector('#detailCreatedAt').textContent =
            formatDate(post.created_at);

        root.querySelector('#detailOwner').textContent =
            post.owner_name;

        root.querySelector('#detailDescription').textContent =
            post.description;

        image.alt = post.title;

        images = post.images
            .map(getImageUrl)
            .filter(Boolean);

        currentImage = 0;

        renderThumbnails();

        renderImage();

        renderAction(post);

        loading.hidden = true;

        message.hidden = true;

        content.hidden = false;

        initializeIcons();

    }

    // ======================================
    // 11. TẢI DỮ LIỆU TỪ PHP
    // ======================================

    async function loadDetail() {

        if (!postId || !/^[1-9][0-9]*$/.test(postId)) {

            showError('Mã bài đăng không hợp lệ.');

            return;

        }

        try {

            const response = await fetch(

                API_URL + '?id='
                + encodeURIComponent(postId),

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

                return;

            }

            const data = await response.json();

            if (!response.ok || !data.success) {

                throw new Error(
                    data.message
                    || 'Không thể tải thông tin đồ vật.'
                );

            }

            if (signal.aborted) {

                return;

            }

            renderPost(data.post);

        } catch (error) {

            if (!signal.aborted) {

                showError(error.message);

            }

        }
    }

    // ======================================
// 12. KHỞI TẠO TRANG
// ======================================

// Khôi phục bộ lọc khi quay lại tìm kiếm
const backToSearch = root.querySelector(
    '.detail-breadcrumb a[data-page="search"]'
);

if (backToSearch) {

    backToSearch.addEventListener(
        'click',
        function () {

            if (
                sessionStorage.getItem(
                    'hao_search_filters'
                ) !== null
            ) {

                sessionStorage.setItem(
                    'hao_restore_search',
                    '1'
                );

            }

        }
    );

}

initializeIcons();

await loadDetail();

};