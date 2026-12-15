window.initRequestsPage = async function (root, signal) {

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/requests.php';

    const list = root.querySelector('#rqList');
    const search = root.querySelector('#rqSearch');
    const message = root.querySelector('#rqMessage');
    const loading = root.querySelector('#rqLoading');
    const empty = root.querySelector('#rqEmpty');

    const dialog = root.querySelector('#rqCancelDialog');
    const confirmButton = root.querySelector('#rqConfirmCancel');
    const closeButton = root.querySelector('#rqCloseCancel');

    let requests = [];
    let csrfToken = '';

    let selectedType = 'all';
    let selectedStatus = 'all';

    let selectedRequestId = null;
    let cancelling = false;

    // ======================================
    // 1. DANH SÁCH TRẠNG THÁI
    // ======================================

    const statuses = {

        processing: 'Đang xử lý',

        confirmed: 'Đã xác nhận',

        cancelled: 'Đã hủy',

        disputed: 'Đang tranh chấp',

        rejected: 'Bị từ chối',

        completed: 'Đã xác nhận'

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
    // 3. TẠO PHẦN TỬ HTML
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

        if (!value) return '';

        return value.substring(0, 10)
            .split('-')
            .reverse()
            .join('/');

    }

    // ======================================
    // 5. HIỂN THỊ THÔNG BÁO
    // ======================================

    function notify(text, error = true) {

        message.textContent = text;

        message.hidden = !text;

        message.classList.toggle('error', error);

    }

    // ======================================
    // 6. GỌI API
    // ======================================

    async function request(options = {}) {

    let response;

    // Kiểm tra kết nối đến máy chủ
    try {

        response = await fetch(API_URL, {

            credentials: 'same-origin',

            cache: 'no-store',

            signal: signal,

            ...options

        });

    } catch (error) {

        // Giữ nguyên lỗi khi người dùng chuyển trang
        if (error.name === 'AbortError' || signal.aborted) {

            throw error;

        }

        throw new Error(

            'Không thể kết nối đến máy chủ. '
            + 'Vui lòng kiểm tra kết nối và thử lại.'

        );

    }

    // Kiểm tra phiên đăng nhập
    if (response.status === 401) {

        window.location.replace(

            BASE_URL + 'frontend/html/login.html'

        );

        throw new Error('Phiên đăng nhập đã hết hạn.');

    }

    let data;

    // Kiểm tra định dạng phản hồi
    try {

        data = await response.json();

    } catch (error) {

        if (error.name === 'AbortError' || signal.aborted) {

            throw error;

        }

        if (response.status >= 500) {

            throw new Error(

                'Máy chủ đang gặp sự cố. '
                + 'Vui lòng thử lại sau.'

            );

        }

        throw new Error(

            'Dữ liệu phản hồi từ máy chủ không hợp lệ.'

        );

    }

    // Kiểm tra cấu trúc dữ liệu
    if (

        !data

        || typeof data !== 'object'

        || Array.isArray(data)

    ) {

        throw new Error(

            'Dữ liệu phản hồi từ máy chủ không hợp lệ.'

        );

    }

    // Kiểm tra kết quả xử lý
    if (!response.ok || !data.success) {

        const error = new Error(

            typeof data.message === 'string'
                && data.message.trim()

                ? data.message

                : 'Không thể xử lý yêu cầu.'

        );

        error.status = response.status;

        throw error;

    }

    return data;

}

    // ======================================
    // 7. CẬP NHẬT THỐNG KÊ
    // ======================================

    function renderStatistics() {

        const total = requests.length;

        const processing = requests.filter(

            item => item.status === 'processing'

        ).length;

        const confirmed = requests.filter(

            item => item.status === 'confirmed'
                || item.status === 'completed'

        ).length;

        root.querySelector('#rqTotal').textContent =
            total;

        root.querySelector('#rqProcessing').textContent =
            processing;

        root.querySelector('#rqConfirmed').textContent =
            confirmed;

    }

    // ======================================
    // 8. TẠO HÌNH ẢNH ĐỒ VẬT
    // ======================================

    function createImage(item) {

        const wrapper = createElement(

            'div',

            'rq-item-image'

        );

        const placeholder = createElement(

            'div',

            'rq-image-placeholder'

        );

        placeholder.append(

            createIcon('image'),

            createElement('span', '', 'Ảnh đồ vật')

        );

        wrapper.appendChild(placeholder);

        if (

            typeof item.image_path !== 'string'

            || !item.image_path.startsWith('uploads/posts/')

        ) {

            return wrapper;

        }

        try {

            const url = new URL(

                item.image_path,

                window.location.origin + BASE_URL

            );

            if (

                url.origin !== window.location.origin

                || !url.pathname.startsWith(

                    BASE_URL + 'uploads/posts/'

                )

            ) {

                return wrapper;

            }

            const image = document.createElement('img');

            image.alt = item.title;

            image.hidden = true;

            image.addEventListener('load', function () {

                image.hidden = false;

                placeholder.hidden = true;

            });

            image.addEventListener('error', function () {

                image.hidden = true;

                placeholder.hidden = false;

            });

            image.src = url.href;

            wrapper.appendChild(image);

        } catch {

            // Giữ ảnh mặc định nếu đường dẫn không hợp lệ.

        }

        return wrapper;

    }

    // ======================================
    // 9. TẠO DÒNG THÔNG TIN
    // ======================================

    function createMeta(iconName, text) {

        const row = createElement('div', 'rq-meta');

        row.append(

            createIcon(iconName),

            createElement('span', '', text)

        );

        return row;

    }

    // ======================================
    // 10. TẠO THẺ YÊU CẦU
    // ======================================

    function createRequestCard(item) {

        const card = createElement(

            'article',

            'rq-request-card'

        );

        const image = createImage(item);

        const content = createElement(

            'div',

            'rq-request-content'

        );

        // Tiêu đề và trạng thái

        const heading = createElement(

            'div',

            'rq-request-heading'

        );

        const title = createElement(

            'h3',

            'rq-item-title',

            item.title

        );

        const status = createElement(

            'span',

            'rq-status status-' + item.status,

            statuses[item.status] || ''

        );

        heading.append(title, status);

        // Loại yêu cầu

        const type = createElement(

            'span',

            'rq-request-type',

            item.request_type === 'claim'

                ? 'Nhận lại đồ'

                : 'Trả đồ'

        );

        // Thông tin đồ vật

        const metadata = createElement(

            'div',

            'rq-metadata'

        );

        metadata.append(

            createMeta('map-pin', item.location),

            createMeta(

                'calendar-days',

                'Ngày gửi: ' + formatDate(item.created_at)

            ),

            createMeta(

                'user-round',

                'Người đăng: ' + item.owner_name

            )

        );
        // Hiển thị ngày xác nhận yêu cầu
        if (item.confirmed_at) {

            metadata.appendChild(

                createMeta(

                    'calendar-check',

                    'Ngày xác nhận: '
                        + formatDate(item.confirmed_at)

                )

            );

        }

        // Hiển thị ngày hoàn tất trao trả đồ vật
        if (

            item.status === 'completed'

            && item.completed_at

        ) {

            metadata.appendChild(

                createMeta(

                    'circle-check',

                    'Ngày hoàn tất: '
                        + formatDate(item.completed_at)

                )

            );

        }
        // Hiển thị ngày cập nhật gần nhất
        if (

            item.updated_at

            && item.updated_at !== item.created_at

        ) {

            metadata.appendChild(

                createMeta(

                    'clock',

                    'Cập nhật: '
                        + formatDate(item.updated_at)

                )

            );

        }

        // Lời nhắn

        const note = createElement(

            'div',

            'rq-note'

        );

        note.append(

            createElement('strong', '', 'Lời nhắn: '),

            createElement(

                'span',

                '',

                item.message || 'Không có lời nhắn.'

            )

        );

        // Kết quả xử lý

        const result = createElement(

            'div',

            'rq-result'

        );

        if (item.response_message) {

            result.append(

                createElement('strong', '', 'Kết quả xử lý: '),

                createElement('span', '', item.response_message)

            );

        }

        if (item.status === 'completed') {

            result.appendChild(

                createElement(

                    'p',

                    '',

                    'Đồ vật đã được trao trả thành công.'

                )

            );

        }

        result.hidden = !result.hasChildNodes();

        // Các nút chức năng

        const actions = createElement(

            'div',

            'rq-card-actions'

        );

        if (item.can_cancel) {

            const cancelButton = createElement(

                'button',

                'rq-button rq-button-cancel',

                'Hủy yêu cầu'

            );

            cancelButton.type = 'button';

            cancelButton.addEventListener('click', function () {

                openCancelDialog(item);

            });

            actions.appendChild(cancelButton);

        }

        const detail = createElement(

            'a',

            'rq-button rq-button-primary',

            'Xem chi tiết'

        );

        detail.href =

            BASE_URL

            + 'backend/php/home.php?page=request-detail&id='

            + encodeURIComponent(item.id);

        actions.appendChild(detail);

        content.append(

            heading,

            type,

            metadata,

            note,

            result,

            actions

        );

        card.append(image, content);

        return card;

    }

    // ======================================
    // 11. CHUẨN HÓA TỪ KHÓA TÌM KIẾM
    // ======================================

    function normalizeText(value) {

        return String(value || '')

            .normalize('NFD')

            .replace(/[\u0300-\u036f]/g, '')

            .replace(/đ/g, 'd')

            .replace(/Đ/g, 'D')

            .toLowerCase()

            .trim();

    }

    // ======================================
    // 12. TÌM KIẾM VÀ LỌC YÊU CẦU
    // ======================================

    function filterRequests() {

    const keyword = normalizeText(search.value);

    // Tách từ khóa thành từng cụm tìm kiếm
    const keywords = keyword
        .split(/\s+/)
        .filter(Boolean);

    return requests.filter(function (item) {

        // Tổng hợp các trường dữ liệu có thể tìm kiếm
        const searchableText = normalizeText([

            item.title,

            item.location,

            item.owner_name,

            item.message,

            statuses[item.status],

            item.request_type === 'claim'
                ? 'Nhận lại đồ'
                : 'Trả đồ'

        ].join(' '));

        // Tất cả từ khóa phải xuất hiện trong dữ liệu
        const matchKeyword = keywords.every(

            word => searchableText.includes(word)

        );

        const matchType =

            selectedType === 'all'

            || item.request_type === selectedType;

        const matchStatus =

            selectedStatus === 'all'

            || item.status === selectedStatus

            || (

                selectedStatus === 'confirmed'

                && item.status === 'completed'

            );

        return matchKeyword && matchType && matchStatus;

    });

}

    // ======================================
    // 13. HIỂN THỊ DANH SÁCH
    // ======================================

    function renderRequests() {

        const filtered = filterRequests();

        list.replaceChildren();

        root.querySelector('#rqResultCount').textContent =

            filtered.length + ' yêu cầu';

        empty.hidden = filtered.length !== 0;

        if (filtered.length === 0) {

            root.querySelector('#rqEmptyText').textContent =

                requests.length === 0

                    ? 'Bạn chưa gửi yêu cầu nào.'

                    : 'Không tìm thấy yêu cầu phù hợp.';

        }

        filtered.forEach(function (item) {

            list.appendChild(createRequestCard(item));

        });

        initializeIcons();

    }

    // ======================================
    // 14. BỘ LỌC LOẠI YÊU CẦU
    // ======================================

    const typeButtons = root.querySelectorAll(

        '[data-request-type]'

    );

    typeButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            selectedType = button.dataset.requestType;

            typeButtons.forEach(function (item) {

                item.classList.toggle(

                    'active',

                    item === button

                );

                item.setAttribute(

                    'aria-pressed',

                    String(item === button)

                );

            });

            renderRequests();

        });

    });

    // ======================================
    // 15. BỘ LỌC TRẠNG THÁI
    // ======================================

    const statusButtons = root.querySelectorAll(

        '[data-request-status]'

    );

    statusButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            selectedStatus = button.dataset.requestStatus;

            statusButtons.forEach(function (item) {

                item.classList.toggle(

                    'active',

                    item === button

                );

                item.setAttribute(

                    'aria-pressed',

                    String(item === button)

                );

            });

            renderRequests();

        });

    });

    // ======================================
    // 16. TÌM KIẾM
    // ======================================

    search.addEventListener('input', renderRequests);

    // ======================================
    // 17. MỞ HỘP THOẠI HỦY YÊU CẦU
    // ======================================

    function openCancelDialog(item) {

        if (cancelling) return;

        selectedRequestId = item.id;

        root.querySelector('#rqCancelText').textContent =

            'Bạn có chắc chắn muốn hủy yêu cầu đối với đồ vật "'

            + item.title

            + '" không?';

        dialog.showModal();

    }

    // ======================================
    // 18. ĐÓNG HỘP THOẠI
    // ======================================

    closeButton.addEventListener('click', function () {

        if (cancelling) return;

        dialog.close();

    });

    dialog.addEventListener('cancel', function (event) {

        if (cancelling) {

            event.preventDefault();

        }

    });

    dialog.addEventListener('close', function () {

        selectedRequestId = null;

    });

    // ======================================
    // 19. XÁC NHẬN HỦY YÊU CẦU
    // ======================================

    confirmButton.addEventListener('click', async function () {

        if (!selectedRequestId || cancelling) return;

        cancelling = true;

        confirmButton.disabled = true;

        closeButton.disabled = true;

        confirmButton.textContent = 'Đang xử lý...';

        const body = new FormData();

        body.append('action', 'cancel');

        body.append('request_id', selectedRequestId);

        body.append('csrf_token', csrfToken);

        try {

            const data = await request({

                method: 'POST',

                body: body

            });

            if (signal.aborted) return;

            dialog.close();

            notify(data.message, false);

            await loadRequests(false);

        } catch (error) {

            if (!signal.aborted) {

                dialog.close();

                notify(error.message);

                await loadRequests(false);

            }

        } finally {

            cancelling = false;

            confirmButton.disabled = false;

            closeButton.disabled = false;

            confirmButton.textContent = 'Xác nhận hủy';

        }

    });

    // ======================================
    // 20. TẢI DANH SÁCH TỪ DATABASE
    // ======================================

    async function loadRequests(clearMessage = true) {

        loading.hidden = false;

        list.hidden = true;

        empty.hidden = true;

        if (clearMessage) {

            notify('');

        }

        try {

            const data = await request();

            if (signal.aborted) return;

            csrfToken = data.csrf_token;

            requests = data.requests;

            renderStatistics();

            renderRequests();

            list.hidden = false;

        } catch (error) {

            if (!signal.aborted) {

                notify(error.message);

            }

        } finally {

            loading.hidden = true;

        }

    }

    // ======================================
    // 21. KHỞI TẠO TRANG
    // ======================================

    initializeIcons();

    await loadRequests();

};