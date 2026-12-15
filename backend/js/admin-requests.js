window.initAdminRequestsPage = async function (root, signal) {

    if (!root) return;

    // ==========================================
    // 1. KHAI BÁO BIẾN
    // ==========================================

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/admin-requests.php';

    const get = id => root.querySelector('#' + id);

    let csrfToken = '';
    let currentPage = 1;
    let currentRequest = null;
    let busy = false;
    let listVersion = 0;
    let detailVersion = 0;

    // Giữ nguyên tên trạng thái theo đặc tả

    const statusLabels = {

        processing: 'Đang xử lý',
        confirmed: 'Đã xác nhận',
        cancelled: 'Đã hủy',
        disputed: 'Đang tranh chấp',
        rejected: 'Bị từ chối',
        completed: 'Đã xác nhận'

    };

    const typeLabels = {

        claim: 'Yêu cầu nhận lại',
        return: 'Yêu cầu hoàn trả'

    };

    const postLabels = {

        pending: 'Chờ duyệt',
        searching: 'Đang tìm kiếm',
        finding_owner: 'Đang tìm chủ',
        returned: 'Đã trả lại',
        rejected: 'Bị từ chối'

    };

    const historyLabels = {

        create: 'Gửi yêu cầu',
        confirm: 'Xác nhận yêu cầu',
        reject: 'Từ chối yêu cầu',
        cancel: 'Hủy yêu cầu',
        dispute: 'Phát sinh tranh chấp',
        contact_consent: 'Đồng ý chia sẻ liên hệ',
        requester_handover: 'Người yêu cầu xác nhận trao trả',
        owner_handover: 'Người đăng xác nhận trao trả',
        handover_completed: 'Hoàn tất trao trả',
        auto_close: 'Đóng yêu cầu còn lại',
        close_after_handover: 'Đóng yêu cầu sau trao trả',
        admin_note: 'Admin ghi nhận kết quả',
        admin_dispute: 'Admin đánh dấu tranh chấp',
        admin_evidence: 'Admin yêu cầu bổ sung bằng chứng',
        admin_resume: 'Admin tiếp tục xử lý',
        admin_reject: 'Admin từ chối yêu cầu',
        admin_confirm: 'Admin xác nhận kết quả xác minh'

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

    function formatDate(value) {

        if (!value) return 'Chưa có';

        const date = value.substring(0, 10)
            .split('-')
            .reverse()
            .join('/');

        return date + ' · ' + value.substring(11, 16);

    }

    function requestCode(id) {

        return 'YC' + String(id).padStart(3, '0');

    }

    function notify(message, error = false) {

        const box = get('arMessage');

        box.textContent = message;

        box.className = error
            ? 'ar-message ar-error'
            : 'ar-message ar-success';

        box.hidden = false;

    }

    function createStatus(status) {

        const classes = {

            processing: 'ar-status-warning',
            confirmed: 'ar-status-success',
            completed: 'ar-status-success',
            cancelled: 'ar-status-neutral',
            disputed: 'ar-status-danger',
            rejected: 'ar-status-danger'

        };

        return createElement(

            'span',

            'ar-status ' +
                (classes[status] || 'ar-status-neutral'),

            statusLabels[status] || status

        );

    }

    // ==========================================
    // 3. GỬI YÊU CẦU ĐẾN BACKEND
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

        const data = await response.json();

        if (!response.ok || !data.success) {

            throw new Error(

                data.message ||
                'Không thể xử lý yêu cầu.'

            );

        }

        return data;

    }

    // ==========================================
    // 4. LẤY ĐIỀU KIỆN TÌM KIẾM
    // ==========================================

    function getFilters() {

        return new URLSearchParams({

            keyword: get('arKeyword').value.trim(),

            status: get('arStatus').value,

            type: get('arType').value,

            page: String(currentPage)

        });

    }

    // ==========================================
    // 5. HIỂN THỊ THỐNG KÊ
    // ==========================================

    function renderStatistics(statistics) {

        get('arTotal').textContent =
            statistics.total;

        get('arProcessing').textContent =
            statistics.processing;

        get('arConfirmed').textContent =
            statistics.confirmed;

        get('arCancelled').textContent =
            statistics.cancelled;

    }

    // ==========================================
    // 6. HIỂN THỊ DANH SÁCH YÊU CẦU
    // ==========================================

    function renderRequests(items) {

        const tbody = get('arTableBody');

        tbody.replaceChildren();

        get('arEmpty').hidden = items.length > 0;

        items.forEach(function (item) {

            const tr = document.createElement('tr');

            // Mã yêu cầu

            const codeCell = createElement(

                'td',

                'ar-request-code',

                requestCode(item.id)

            );

            // Tên đồ vật và loại yêu cầu

            const itemCell = document.createElement('td');

            itemCell.append(

                createElement(
                    'strong',
                    'ar-item-name',
                    item.title
                ),

                createElement(
                    'small',
                    'ar-muted',
                    typeLabels[item.request_type]
                )

            );

            // Người yêu cầu

            const requesterCell = createElement(

                'td',
                '',
                item.requester_name

            );

            // Người đăng

            const ownerCell = createElement(

                'td',
                '',
                item.owner_name

            );

            // Ngày gửi

            const dateCell = createElement(

                'td',
                '',
                formatDate(item.created_at)

            );

            // Trạng thái

            const statusCell = document.createElement('td');

            statusCell.appendChild(
                createStatus(item.status)
            );

            if (item.status === 'completed') {

                statusCell.appendChild(

                    createElement(

                        'small',
                        'ar-muted',
                        'Đã hoàn tất trao trả'

                    )

                );

            }

            // Nút xem chi tiết

            const actionCell = document.createElement('td');

            const button = createElement(

                'button',
                'ar-detail-button',
                'Chi tiết'

            );

            button.type = 'button';

            button.addEventListener('click', function () {

                openDetail(item.id);

            });

            actionCell.appendChild(button);

            tr.append(

                codeCell,
                itemCell,
                requesterCell,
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
    // 7. PHÂN TRANG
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

        get('arResultCount').textContent =

            `Hiển thị ${start}–${end} / ${total} yêu cầu`;

        get('arListCount').textContent = total;

        const pagination = get('arPagination');

        pagination.replaceChildren();

        function addButton(label, page, disabled = false) {

            const button = createElement(

                'button',
                'ar-page-button',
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

                loadRequests();

            });

            pagination.appendChild(button);

        }

        addButton(
            '‹',
            currentPage - 1,
            currentPage === 1
        );

        for (
            let page = Math.max(1, currentPage - 2);
            page <= Math.min(totalPages, currentPage + 2);
            page++
        ) {

            addButton(String(page), page);

        }

        addButton(
            '›',
            currentPage + 1,
            currentPage === totalPages
        );

    }

    // ==========================================
    // 8. TẢI DANH SÁCH
    // ==========================================

    async function loadRequests() {

        const version = ++listVersion;

        get('arLoading').hidden = false;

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

            csrfToken = data.csrf_token;

            currentPage = data.page;

            renderStatistics(data.statistics);

            renderRequests(data.requests);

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

                get('arLoading').hidden = true;

            }

        }

    }

    // ==========================================
    // 9. HIỂN THỊ BẰNG CHỨNG SỞ HỮU
    // ==========================================

    function renderEvidence(items, requestId) {

    const container = get('arEvidenceList');

    container.replaceChildren();

    get('arNoEvidence').hidden =
        items.length > 0;

    items.forEach(function (item) {

        const link = document.createElement('a');

        link.className = 'ar-evidence-card';

        // Truy cập bằng chứng thông qua API có phân quyền
        link.href = API_URL
            + '?action=evidence'
            + '&id=' + encodeURIComponent(requestId)
            + '&evidence_id='
            + encodeURIComponent(item.id);

        link.target = '_blank';

        link.rel = 'noopener noreferrer';

        // Hiển thị hình ảnh bằng chứng
        if (item.mime_type.startsWith('image/')) {

            const image = document.createElement('img');

            image.alt = 'Bằng chứng xác minh';

            image.loading = 'lazy';

            // Xử lý ảnh không tồn tại hoặc bị lỗi
            image.addEventListener('error', function () {

                image.hidden = true;

                const fallback = createElement(
                    'span',
                    'ar-evidence-error',
                    'Không thể tải ảnh'
                );

                link.prepend(fallback);

            }, { once: true });

            image.src = link.href;

            link.appendChild(image);

        } else {

            // Hiển thị biểu tượng tệp tài liệu
            const icon = document.createElement('i');

            icon.setAttribute(
                'data-lucide',
                'file-text'
            );

            link.appendChild(icon);

        }

        // Hiển thị tên tệp
        link.appendChild(

            createElement(
                'span',
                '',
                item.original_name || 'Bằng chứng'
            )

        );

        // Hiển thị nội dung mô tả bằng chứng
        link.appendChild(

            createElement(
                'span',
                'ar-evidence-description',
                'Mô tả: ' +
                (item.description || 'Không có mô tả')
            )

        );

        // Hiển thị dung lượng tệp
        const fileSize = Number(item.file_size);

        if (
            Number.isFinite(fileSize) &&
            fileSize > 0
        ) {

            const sizeText = fileSize >= 1048576

                ? (fileSize / 1048576).toFixed(2) + ' MB'

                : (fileSize / 1024).toFixed(2) + ' KB';

            link.appendChild(

                createElement(
                    'span',
                    'ar-evidence-meta',
                    'Dung lượng: ' + sizeText
                )

            );

        }

        // Hiển thị thời gian gửi bằng chứng
        link.appendChild(

            createElement(
                'span',
                'ar-evidence-meta',
                'Ngày gửi: ' + formatDate(item.created_at)
            )

        );

        container.appendChild(link);

    });

    initializeIcons();

}

    // ==========================================
    // 10. HIỂN THỊ LỊCH SỬ XỬ LÝ
    // ==========================================

    function renderHistory(items) {

        const container = get('arHistory');

        container.replaceChildren();

        if (!items.length) {

            container.appendChild(

                createElement(

                    'p',
                    'ar-muted',
                    'Chưa có lịch sử xử lý.'

                )

            );

            return;

        }

        items.forEach(function (item) {

            const entry = createElement(
                'div',
                'ar-history-item'
            );

            const dot = createElement(
                'div',
                'ar-history-dot'
            );

            const content = createElement(
                'div',
                'ar-history-content'
            );

            content.appendChild(

                createElement(

                    'strong',
                    '',
                    historyLabels[item.action] ||
                    item.action

                )

            );

            content.appendChild(

                createElement(

                    'small',
                    'ar-muted',

                    (item.actor_name || 'Hệ thống')
                    + ' · '
                    + formatDate(item.created_at)

                )

            );

            if (item.old_status && item.new_status) {

                content.appendChild(

                    createElement(

                        'p',
                        'ar-history-status',

                        (statusLabels[item.old_status]
                            || item.old_status)

                        + ' → ' +

                        (statusLabels[item.new_status]
                            || item.new_status)

                    )

                );

            }

            if (item.note) {

                content.appendChild(

                    createElement(
                        'p',
                        'ar-history-note',
                        item.note
                    )

                );

            }

            entry.append(dot, content);

            container.appendChild(entry);

        });

    }

    // ==========================================
    // 11. HIỂN THỊ TIẾN TRÌNH TRAO TRẢ
    // ==========================================

    function renderHandover(item) {

        const requesterConfirmed =

            Number(item.requester_handover_confirmed) === 1;

        const ownerConfirmed =

            Number(item.owner_handover_confirmed) === 1;

        get('arRequesterHandover').textContent =

            requesterConfirmed
                ? 'Đã xác nhận'
                : 'Chưa xác nhận';

        get('arOwnerHandover').textContent =

            ownerConfirmed
                ? 'Đã xác nhận'
                : 'Chưa xác nhận';

        get('arRequesterHandover').className =

            requesterConfirmed
                ? 'ar-status ar-status-success'
                : 'ar-status ar-status-neutral';

        get('arOwnerHandover').className =

            ownerConfirmed
                ? 'ar-status ar-status-success'
                : 'ar-status ar-status-neutral';

        get('arCompletedNotice').hidden =

            item.status !== 'completed';

        get('arDisputeNotice').hidden =

            !Number(item.has_dispute);

    }

    // ==========================================
    // 12. CÁC QUYỀN XỬ LÝ CỦA ADMIN
    // ==========================================

    function renderActions(item) {

    // Kiểm tra đồ vật đã được trao trả chưa
    const canManage =
        item.post_status !== 'returned';

    const active = canManage && [

        'processing',
        'confirmed',
        'disputed'

    ].includes(item.status);

    // Yêu cầu bổ sung bằng chứng
    get('arEvidenceAction').hidden = !active;

    // Chuyển sang tranh chấp
    get('arDisputeAction').hidden =

        !canManage ||
        !['processing', 'confirmed']
            .includes(item.status);

    // Tiếp tục xử lý
    get('arResumeAction').hidden =

        !canManage ||
        item.status !== 'disputed';

    // Xác nhận kết quả xác minh
    get('arConfirmAction').hidden =

        !canManage ||
        item.status !== 'disputed';

    // Từ chối yêu cầu
    get('arRejectAction').hidden =

        !canManage ||
        item.status !== 'disputed';

    // Hiển thị đối tượng cần bổ sung bằng chứng
    get('arEvidenceTargetField').hidden = !active;

    // Đặt lại nội dung xử lý
    get('arActionNote').value = '';

    get('arActionError').hidden = true;

}

    // ==========================================
    // 13. XEM CHI TIẾT YÊU CẦU
    // ==========================================

    async function openDetail(id) {

        if (busy) return;

        const version = ++detailVersion;

        try {

            const data = await request(

                API_URL + '?action=detail&id='
                + encodeURIComponent(id)

            );

            if (
                signal.aborted ||
                version !== detailVersion
            ) return;

            currentRequest = data.request;

            csrfToken = data.csrf_token;

            const item = currentRequest;

            get('arDetailCode').textContent =
                requestCode(item.id);

            get('arDetailTitle').textContent =
                item.title;

            get('arDetailStatus').replaceChildren(
                createStatus(item.status)
            );

            get('arDetailType').textContent =
                typeLabels[item.request_type];

            get('arDetailRequester').textContent =
                item.requester_name;

            get('arDetailOwner').textContent =
                item.owner_name;

            get('arDetailDate').textContent =
                formatDate(item.created_at);

            get('arDetailLocation').textContent =
                item.location;

            get('arDetailPostStatus').textContent =
                postLabels[item.post_status] ||
                item.post_status;

            get('arIdentification').textContent =
                item.identification_details ||
                'Không có thông tin.';

            get('arNote').textContent =
                item.message ||
                'Không có lời nhắn.';

            get('arResponse').textContent =
                item.response_message ||
                'Chưa có kết quả xử lý.';

            renderEvidence(
                data.evidence,
                item.id
            );

            renderHistory(data.history);

            renderHandover(item);

            renderActions(item);

            if (!get('arDetailDialog').open) {

                get('arDetailDialog').showModal();

            }

            initializeIcons();

        } catch (error) {

    if (
        !signal.aborted &&
        version === detailVersion
    ) {

        notify(error.message, true);

    }

}

    }

    // ==========================================
    // 14. THỰC HIỆN THAO TÁC ADMIN
    // ==========================================

    async function performAction(action) {

        if (!currentRequest || busy) return;

        const note = get('arActionNote').value.trim();

        const errorBox = get('arActionError');

        errorBox.hidden = true;

        // Kiểm tra nội dung xử lý không được để trống
if (!note) {

    errorBox.textContent =

        'Vui lòng nhập nội dung hoặc lý do xử lý.';

    errorBox.hidden = false;

    get('arActionNote').focus();

    return;

}

// Kiểm tra độ dài nội dung xử lý
if (Array.from(note).length > 2000) {

    errorBox.textContent =

        'Nội dung xử lý không được vượt quá 2000 ký tự.';

    errorBox.hidden = false;

    get('arActionNote').focus();

    return;

}

// Kiểm tra đối tượng nhận yêu cầu bổ sung
if (
    action === 'evidence' &&
    !['requester', 'owner', 'both'].includes(
        get('arEvidenceTarget').value
    )
) {

    errorBox.textContent =

        'Vui lòng chọn đối tượng cần bổ sung bằng chứng.';

    errorBox.hidden = false;

    return;

}
        const confirmations = {

            note: 'Lưu nội dung xác minh này?',

            evidence: 'Gửi yêu cầu bổ sung bằng chứng?',

            dispute: 'Chuyển yêu cầu sang Đang tranh chấp?',

            resume: 'Chuyển yêu cầu về Đang xử lý?',

            confirm: 'Xác nhận kết quả xác minh quyền sở hữu?',

            reject: 'Từ chối yêu cầu đang tranh chấp?'

        };

        if (!window.confirm(confirmations[action])) {

            return;

        }

        busy = true;

        const buttons = get('arDetailDialog')
            .querySelectorAll('button');

        buttons.forEach(button => {

            button.disabled = true;

        });

        const body = new FormData();

        body.append('action', action);

        body.append('id', currentRequest.id);

        body.append('note', note);

        body.append('csrf_token', csrfToken);

        body.append(
            'expected_status',
            currentRequest.status
        );

        body.append(
            'target',
            get('arEvidenceTarget').value
        );

        const requestId = currentRequest.id;

        try {

            const data = await request(API_URL, {

                method: 'POST',

                body: body

            });

            if (signal.aborted) return;

            notify(data.message);

            busy = false;

            await openDetail(requestId);

            await loadRequests();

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
    // 15. SỰ KIỆN TÌM KIẾM VÀ BỘ LỌC
    // ==========================================

    get('arFilterForm').addEventListener(

        'submit',

        function (event) {

            event.preventDefault();

            currentPage = 1;

            loadRequests();

        }

    );

    ['arStatus', 'arType'].forEach(function (id) {

        get(id).addEventListener('change', function () {

            currentPage = 1;

            loadRequests();

        });

    });

    get('arReset').addEventListener('click', function () {

        get('arFilterForm').reset();

        currentPage = 1;

        loadRequests();

    });

    root.querySelectorAll('[data-request-filter]')
        .forEach(function (button) {

            button.addEventListener('click', function () {

                get('arStatus').value =
                    button.dataset.requestFilter;

                currentPage = 1;

                loadRequests();

            });

        });

    // ==========================================
    // 16. SỰ KIỆN XỬ LÝ YÊU CẦU
    // ==========================================

    const actionButtons = {

        arSaveNote: 'note',

        arEvidenceAction: 'evidence',

        arDisputeAction: 'dispute',

        arResumeAction: 'resume',

        arConfirmAction: 'confirm',

        arRejectAction: 'reject'

    };

    Object.entries(actionButtons)
        .forEach(function ([id, action]) {

            get(id).addEventListener('click', function () {

                performAction(action);

            });

        });

    get('arCloseDetail').addEventListener(

        'click',

        function () {

            if (!busy) {

                get('arDetailDialog').close();

            }

        }

    );

    get('arDetailDialog').addEventListener(

        'cancel',

        function (event) {

            if (busy) {

                event.preventDefault();

            }

        }

    );

    // ==========================================
    // 17. XUẤT DANH SÁCH CSV
    // ==========================================

    get('arExport').addEventListener('click', function () {

        const filters = getFilters();

        filters.set('action', 'export');

        window.location.href =

            API_URL + '?' + filters.toString();

    });

    // ==========================================
    // 18. KHỞI TẠO TRANG
    // ==========================================

    const params = new URLSearchParams(
        window.location.search
    );

    get('arKeyword').value =
        params.get('keyword') || '';

    signal.addEventListener('abort', function () {

        if (get('arDetailDialog').open) {

            get('arDetailDialog').close();

        }

    }, { once: true });

    await loadRequests();

};