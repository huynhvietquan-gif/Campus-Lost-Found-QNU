window.initRequestProcessPage = async function (root, signal) {

    const BASE_URL = '/timkiemdothatlac/';

    const HOME_URL = BASE_URL + 'backend/php/home.php';

    const params = new URLSearchParams(window.location.search);

    const postId = params.get('id');

    const API_URL = BASE_URL
        + 'backend/php/request-process.php?id='
        + encodeURIComponent(postId || '');

    const get = id => root.querySelector('#' + id);

    let csrfToken = '';
    let post = null;
    let requests = [];
    let selectedId = Number(params.get('request_id')) || null;
    let currentAction = '';
    let busy = false;

    const statusLabels = {
        processing: 'Đang xử lý',
        confirmed: 'Đã xác nhận',
        cancelled: 'Đã hủy',
        disputed: 'Đang tranh chấp',
        rejected: 'Bị từ chối',
        completed: 'Đã hoàn tất'
    };

    const postStatusLabels = {
        pending: 'Chờ duyệt',
        searching: 'Đang tìm kiếm',
        finding_owner: 'Đang tìm chủ',
        returned: 'Đã trả lại',
        rejected: 'Bị từ chối'
    };


    // ==========================================
    // 1. CÁC HÀM HỖ TRỢ
    // ==========================================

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

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }

    function formatDate(value, includeTime = false) {

        if (!value) return '—';

        const parts = String(value).split(' ');

        const date = parts[0].split('-');

        if (date.length !== 3) return value;

        const formatted = date[2]
            + '/' + date[1]
            + '/' + date[0];

        if (includeTime && parts[1]) {

            return formatted
                + ' - '
                + parts[1].substring(0, 5);

        }

        return formatted;

    }

    function formatRequestCode(id) {

        return 'YC' + String(id).padStart(3, '0');

    }

    function formatFileSize(bytes) {

        bytes = Number(bytes) || 0;

        if (bytes >= 1024 * 1024) {

            return (bytes / (1024 * 1024)).toFixed(2)
                + ' MB';

        }

        return Math.ceil(bytes / 1024) + ' KB';

    }

    function notify(text, error = false) {

        const message = get('rpMessage');

        message.textContent = text;

        message.hidden = !text;

        message.classList.toggle('error', error);

    }


    // ==========================================
    // 2. GỌI API
    // ==========================================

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

        const data = await response.json();

        if (!response.ok || !data.success) {

            throw new Error(

                data.message || 'Không thể xử lý yêu cầu.'

            );

        }

        return data;

    }


    // ==========================================
    // 3. KIỂM TRA ĐƯỜNG DẪN ẢNH
    // ==========================================

    function getImageUrl(path) {

        if (

            typeof path !== 'string'

            || !path.startsWith('uploads/posts/')

        ) {

            return null;

        }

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

    }


    // ==========================================
    // 4. HIỂN THỊ TRẠNG THÁI
    // ==========================================

    function createStatus(status) {

        return createElement(

            'span',

            'rp-status status-' + status,

            statusLabels[status] || '—'

        );

    }


    // ==========================================
    // 5. HIỂN THỊ THÔNG TIN BÀI ĐĂNG
    // ==========================================

    function renderPost() {

        get('rpBreadcrumbTitle').textContent = post.title;

        get('rpPostTitle').textContent = post.title;

        get('rpPostLocation').textContent = post.location;

        get('rpPostDate').textContent =

            formatDate(post.event_time);

        const status = get('rpPostStatus');

        status.textContent =

            postStatusLabels[post.status] || '—';

        status.className =

            'rp-status status-' + post.status;

        const image = get('rpPostImage');

        const placeholder = get('rpImagePlaceholder');

        const imageUrl = getImageUrl(post.image_path);

        image.hidden = true;

        placeholder.hidden = false;

        if (imageUrl) {

            image.onload = function () {

                image.hidden = false;

                placeholder.hidden = true;

            };

            image.onerror = function () {

                image.hidden = true;

                placeholder.hidden = false;

            };

            image.src = imageUrl;

        }

        const detailLink = get('rpPostDetail');

        detailLink.href = HOME_URL
            + '?page=detail&id='
            + encodeURIComponent(post.id);

        detailLink.hidden = !post.is_public;

    }


    // ==========================================
    // 6. TẠO THẺ NGƯỜI YÊU CẦU
    // ==========================================

    function createRequestCard(item) {

        const button = createElement(

            'button',

            'rp-request-card'

        );

        button.type = 'button';

        button.disabled = busy;

        const active = Number(item.id) === selectedId;

        button.classList.toggle('active', active);

        button.setAttribute('aria-pressed', String(active));

        const top = createElement('div', 'rp-request-top');

        const avatar = createElement(

            'div',

            'rp-request-avatar'

        );

        avatar.appendChild(createIcon('user-round'));

        const information = createElement(

            'div',

            'rp-request-person'

        );

        information.append(

            createElement(

                'strong',

                '',

                item.requester_name

            ),

            createElement(

                'span',

                '',

                formatRequestCode(item.id)

            )

        );

        top.append(avatar, information);

        const date = createElement(

            'div',

            'rp-request-date'

        );

        date.append(

            createIcon('calendar-days'),

            createElement(

                'span',

                '',

                formatDate(item.created_at, true)

            )

        );

        const bottom = createElement(

            'div',

            'rp-request-bottom'

        );

        bottom.append(

            createStatus(item.status),

            createIcon('chevron-right')

        );

        button.append(top, date, bottom);

        button.addEventListener('click', function () {

            if (busy) return;

            selectedId = Number(item.id);

            renderRequests();

            renderRequestDetail();

            initializeIcons();

        });

        return button;

    }


    // ==========================================
    // 7. HIỂN THỊ DANH SÁCH YÊU CẦU
    // ==========================================

    function renderRequests() {

        const list = get('rpRequestList');

        list.replaceChildren();

        get('rpRequestCount').textContent =

            requests.length + ' yêu cầu';

        if (requests.length === 0) {

            const empty = createElement(

                'div',

                'rp-empty'

            );

            empty.append(

                createIcon('inbox'),

                createElement(

                    'p',

                    '',

                    'Chưa có yêu cầu nào.'

                )

            );

            list.appendChild(empty);

            return;

        }

        requests.forEach(function (item) {

            list.appendChild(

                createRequestCard(item)

            );

        });

    }


    // ==========================================
    // 8. LẤY YÊU CẦU ĐANG CHỌN
    // ==========================================

    function getSelectedRequest() {

        return requests.find(function (item) {

            return Number(item.id) === selectedId;

        });

    }


    // ==========================================
    // 9. HIỂN THỊ BẰNG CHỨNG
    // ==========================================

    function renderEvidence(evidence) {

        const container = get('rpEvidenceList');

        container.replaceChildren();

        if (!evidence || evidence.length === 0) {

            container.appendChild(

                createElement(

                    'p',

                    'rp-muted',

                    'Không có tệp bằng chứng đính kèm.'

                )

            );

            return;

        }

        evidence.forEach(function (file) {

            const link = createElement(

                'a',

                'rp-evidence-file'

            );

            link.href = BASE_URL
                + 'backend/php/request-evidence.php?id='
                + encodeURIComponent(file.id);

            link.target = '_blank';

            link.rel = 'noopener noreferrer';

            const icon = createElement(

                'div',

                'rp-file-icon'

            );

            icon.appendChild(

                createIcon(

                    file.mime_type === 'application/pdf'

                        ? 'file-text'

                        : 'image'

                )

            );

            const information = createElement(

                'div',

                'rp-file-information'

            );

            information.append(

                createElement(

                    'strong',

                    '',

                    file.original_name

                ),

                createElement(

                    'span',

                    '',

                    formatFileSize(file.file_size)

                )

            );

            link.append(

                icon,

                information,

                createIcon('external-link')

            );

            container.appendChild(link);

        });

    }


    // ==========================================
    // 10. HIỂN THỊ CHI TIẾT YÊU CẦU
    // ==========================================

    function renderRequestDetail() {

        const item = getSelectedRequest();

        get('rpDetailEmpty').hidden = Boolean(item);

        get('rpDetailContent').hidden = !item;

        if (!item) return;

        get('rpRequestCode').textContent =

            formatRequestCode(item.id);

        get('rpRequesterName').textContent =

            item.requester_name;

        get('rpRequestType').textContent =

            item.request_type === 'claim'

                ? 'Yêu cầu nhận lại đồ'

                : 'Yêu cầu hoàn trả đồ';

        get('rpRequestDate').textContent =

            formatDate(item.created_at, true);

        const status = get('rpRequestStatus');

        status.textContent =

            statusLabels[item.status] || '—';

        status.className =

            'rp-status status-' + item.status;

        get('rpIdentification').textContent =

            item.identification_details;

        get('rpEvidenceTitle').textContent =

            item.request_type === 'claim'

                ? 'Bằng chứng sở hữu'

                : 'Hình ảnh chi tiết';

        get('rpRequestMessage').textContent =

            item.message || 'Không có lời nhắn.';

        get('rpResponseSection').hidden =

            !item.response_message;

        get('rpResponseMessage').textContent =

            item.response_message || '';

        renderEvidence(item.evidence);
        // Liên kết thực hiện trao trả.

        const handoverLink = get('rpHandover');

        handoverLink.href = HOME_URL
            + '?page=handover&id='
            + encodeURIComponent(item.id)
            + '&from=owner';

        handoverLink.hidden = !(

            item.status === 'confirmed'

            || item.status === 'completed'

        );

        handoverLink.textContent =

            item.status === 'completed'

                ? 'Xem kết quả trao trả'

                : 'Thực hiện trao trả';


        // Kiểm tra bài đăng có đang hoạt động không.

        const activePost = post.is_public

            && ['searching', 'finding_owner']

                .includes(post.status);


        // Kiểm tra yêu cầu khác đã được chấp thuận.

        const anotherConfirmed = requests.some(

            function (other) {

                return Number(other.id) !== selectedId

                    && other.status === 'confirmed';

            }

        );

        const hasDispute = requests.some(

            other => other.status === 'disputed'

        );

        const canProcess = activePost

            && item.status === 'processing';

        get('rpAccept').hidden = !canProcess;

        get('rpReject').hidden = !canProcess;

        get('rpSupplement').hidden = !canProcess;

        get('rpDispute').hidden = !(

            activePost

            && ['processing', 'confirmed']

                .includes(item.status)

        );

        get('rpAccept').disabled =

            busy || anotherConfirmed || hasDispute;

        get('rpReject').disabled = busy;

        get('rpSupplement').disabled = busy;

        get('rpDispute').disabled = busy;


        // Thông báo tình trạng xử lý.

        let stateMessage = '';

        if (item.status === 'confirmed') {

            stateMessage =

                'Yêu cầu đã được xác minh. Hai bên có thể tiếp tục thống nhất cách trao trả đồ vật.';

        } else if (item.status === 'disputed') {

            stateMessage =

                'Yêu cầu đang tranh chấp và cần quản trị viên hỗ trợ giải quyết.';

        } else if (item.status === 'rejected') {

            stateMessage = 'Yêu cầu này đã bị từ chối.';

        } else if (item.status === 'cancelled') {

            stateMessage = 'Yêu cầu này đã được hủy.';

        } else if (item.status === 'completed') {

            stateMessage = 'Việc trao trả đồ vật đã hoàn tất.';

        } else if (hasDispute) {

            stateMessage =

                'Bài đăng đang có tranh chấp. Tạm dừng chấp thuận yêu cầu.';

        } else if (anotherConfirmed) {

            stateMessage =

                'Một yêu cầu khác đã được chấp thuận. Không thể chấp thuận thêm yêu cầu mới.';

        } else if (!activePost) {

            stateMessage =

                'Bài đăng hiện không đủ điều kiện xử lý yêu cầu.';

        }

        get('rpStateNotice').textContent = stateMessage;

        get('rpStateNotice').hidden = !stateMessage;

    }


    // ==========================================
    // 11. TẢI DỮ LIỆU
    // ==========================================

    async function loadData() {

        get('rpLoading').hidden = false;

        try {

            if (!postId || !/^[1-9]\d*$/.test(postId)) {

                throw new Error('Mã bài đăng không hợp lệ.');

            }

            const data = await request();

            if (signal.aborted) return;

            csrfToken = data.csrf_token;

            post = data.post;

            requests = data.requests;

            if (!getSelectedRequest()) {

                selectedId = requests.length > 0

                    ? Number(requests[0].id)

                    : null;

            }

            renderPost();

            renderRequests();

            renderRequestDetail();

            get('rpContent').hidden = false;

            initializeIcons();

        } catch (error) {

            if (!signal.aborted) {

                notify(error.message, true);

            }

        } finally {

            get('rpLoading').hidden = true;

        }

    }


    // ==========================================
    // 12. CẤU HÌNH HỘP THOẠI XỬ LÝ
    // ==========================================

    const actionConfig = {

        confirm: {

            title: 'Chấp thuận yêu cầu',

            description:

                'Bạn đã đối chiếu bằng chứng và xác định đây là người phù hợp để trao trả đồ vật?',

            label: 'Lời nhắn xác nhận',

            button: 'Chấp thuận yêu cầu',

            required: false

        },

        reject: {

            title: 'Từ chối yêu cầu',

            description:

                'Vui lòng cung cấp lý do từ chối để người yêu cầu biết kết quả xác minh.',

            label: 'Lý do từ chối',

            button: 'Xác nhận từ chối',

            required: true

        },

        supplement: {

            title: 'Yêu cầu bổ sung thông tin',

            description:

                'Nhập những thông tin hoặc bằng chứng cần được bổ sung để tiếp tục xác minh.',

            label: 'Nội dung cần bổ sung',

            button: 'Gửi yêu cầu bổ sung',

            required: true

        },

        dispute: {

            title: 'Báo cáo tranh chấp',

            description:

                'Yêu cầu sẽ chuyển sang Đang tranh chấp và được gửi đến quản trị viên hỗ trợ.',

            label: 'Nội dung tranh chấp',

            button: 'Gửi báo cáo',

            required: true

        }

    };


    // ==========================================
    // 13. MỞ HỘP THOẠI
    // ==========================================

    function openActionDialog(action) {

        if (busy || !getSelectedRequest()) return;

        const config = actionConfig[action];

        if (!config) return;

        currentAction = action;

        get('rpDialogTitle').textContent = config.title;

        get('rpDialogDescription').textContent =

            config.description;

        get('rpReasonLabel').textContent =

            config.label + (config.required ? ' *' : '');

        get('rpReason').value = '';

        get('rpReason').required = config.required;

        get('rpReasonCount').textContent = '0 / 1000';

        get('rpDialogError').hidden = true;

        get('rpDialogSubmit').textContent = config.button;

        get('rpDialogSubmit').classList.toggle(

            'danger',

            action === 'reject' || action === 'dispute'

        );

        get('rpActionDialog').showModal();

    }


    // ==========================================
    // 14. TRẠNG THÁI ĐANG XỬ LÝ
    // ==========================================

    function setBusy(value) {

        busy = value;

        get('rpDialogSubmit').disabled = value;

        get('rpDialogCancel').disabled = value;

        get('rpReason').disabled = value;

        renderRequests();

        renderRequestDetail();

        initializeIcons();

    }


    // ==========================================
    // 15. GỬI KẾT QUẢ XỬ LÝ
    // ==========================================

    get('rpActionForm').addEventListener(

        'submit',

        async function (event) {

            event.preventDefault();

            if (busy) return;

            const item = getSelectedRequest();

            const config = actionConfig[currentAction];

            if (!item || !config) return;

            const reason = get('rpReason').value.trim();

            if (

                (config.required && !reason)

                || reason.length > 1000

            ) {

                get('rpDialogError').textContent =

                    'Vui lòng nhập nội dung hợp lệ.';

                get('rpDialogError').hidden = false;

                return;

            }

            const body = new FormData();

            body.append('csrf_token', csrfToken);

            body.append('request_id', item.id);

            body.append('action', currentAction);

            body.append('reason', reason);

            get('rpDialogError').hidden = true;

            setBusy(true);

            get('rpDialogSubmit').textContent =

                'Đang xử lý...';

            try {

                const data = await request({

                    method: 'POST',

                    body: body

                });

                if (signal.aborted) return;

                get('rpActionDialog').close();

                notify(data.message);

                await loadData();

            } catch (error) {

                if (!signal.aborted) {

                    get('rpDialogError').textContent =

                        error.message;

                    get('rpDialogError').hidden = false;

                }

            } finally {

                setBusy(false);

                get('rpDialogSubmit').textContent =

                    config.button;

            }

        }

    );


    // ==========================================
    // 16. CÁC SỰ KIỆN NÚT BẤM
    // ==========================================

    get('rpAccept').addEventListener('click', function () {

        openActionDialog('confirm');

    });

    get('rpReject').addEventListener('click', function () {

        openActionDialog('reject');

    });

    get('rpSupplement').addEventListener('click', function () {

        openActionDialog('supplement');

    });

    get('rpDispute').addEventListener('click', function () {

        openActionDialog('dispute');

    });

    get('rpDialogCancel').addEventListener('click', function () {

        if (!busy) {

            get('rpActionDialog').close();

        }

    });

    get('rpActionDialog').addEventListener(

        'cancel',

        function (event) {

            if (busy) event.preventDefault();

        }

    );

    get('rpReason').addEventListener('input', function () {

        get('rpReasonCount').textContent =

            this.value.length + ' / 1000';

    });


    // ==========================================
    // 17. KHỞI TẠO TRANG
    // ==========================================

    initializeIcons();

    await loadData();

};