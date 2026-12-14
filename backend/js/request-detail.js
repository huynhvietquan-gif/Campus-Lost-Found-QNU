window.initRequestDetailPage = async function (root, signal) {

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/request-detail.php';

    const HOME_URL =
        BASE_URL + 'backend/php/home.php';

    const params = new URLSearchParams(window.location.search);

    const requestId = params.get('id');

    const get = id => root.querySelector('#' + id);

    const loading = get('rdLoading');
    const content = get('rdContent');
    const message = get('rdMessage');

    const contactButton = get('rdContactButton');
    const handoverButton = get('rdHandoverButton');
    const handoverLink = get('rdHandoverLink');

    let currentRequest = null;


    // ======================================
    // 1. TRẠNG THÁI YÊU CẦU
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
    // 3. HIỂN THỊ THÔNG BÁO
    // ======================================

    function notify(text, error = true) {

        message.textContent = text;

        message.hidden = !text;

        message.classList.toggle('error', error);

    }


    // ======================================
    // 4. ĐỊNH DẠNG NGÀY
    // ======================================

    function formatDate(value) {

        if (!value) return '—';

        return value.substring(0, 10)
            .split('-')
            .reverse()
            .join('/');

    }


    // ======================================
    // 5. GỌI API LẤY CHI TIẾT YÊU CẦU
    // ======================================

    async function request() {

        const response = await fetch(

            API_URL
            + '?id='
            + encodeURIComponent(requestId),

            {

                method: 'GET',

                credentials: 'same-origin',

                cache: 'no-store',

                signal: signal

            }

        );


        // Kiểm tra phiên đăng nhập

        if (response.status === 401) {

            window.location.replace(
                BASE_URL + 'frontend/html/login.html'
            );

            throw new Error(
                'Phiên đăng nhập đã hết hạn.'
            );

        }


        const data = await response.json();


        // Kiểm tra kết quả trả về từ PHP

        if (!response.ok || !data.success) {

            throw new Error(

                data.message
                || 'Không thể tải chi tiết yêu cầu.'

            );

        }

        return data;

    }


    // ======================================
    // 6. HIỂN THỊ HÌNH ẢNH ĐỒ VẬT
    // ======================================

    function renderImage(path) {

        const image = get('rdItemImage');

        const placeholder = get('rdImagePlaceholder');

        image.hidden = true;

        placeholder.hidden = false;

        image.removeAttribute('src');


        // Kiểm tra đường dẫn hình ảnh

        if (

            typeof path !== 'string'

            || !path.startsWith('uploads/posts/')

        ) {

            return;

        }


        const url = new URL(

            path,

            window.location.origin + BASE_URL

        );


        // Chỉ cho phép hình ảnh thuộc thư mục uploads/posts

        if (

            url.origin !== window.location.origin

            || !url.pathname.startsWith(
                BASE_URL + 'uploads/posts/'
            )

        ) {

            return;

        }


        // Hiển thị khi tải ảnh thành công

        image.onload = function () {

            image.hidden = false;

            placeholder.hidden = true;

        };


        // Hiển thị ảnh thay thế khi có lỗi

        image.onerror = function () {

            image.hidden = true;

            placeholder.hidden = false;

        };


        image.src = url.href;

    }


    // ======================================
    // 7. HIỂN THỊ BẰNG CHỨNG XÁC MINH
    // ======================================

    function renderEvidence(evidence) {

    const container = get('rdEvidenceList');

    container.replaceChildren();

    evidence = Array.isArray(evidence)
        ? evidence
        : [];

    get('rdNoEvidence').hidden =
        evidence.length !== 0;

    evidence.forEach(function (item) {

        const link = document.createElement('a');

        link.className = 'rd-evidence-item';

        link.href =

            API_URL

            + '?id='

            + encodeURIComponent(requestId)

            + '&action=evidence&evidence_id='

            + encodeURIComponent(item.id);

        link.target = '_blank';

        link.rel = 'noopener noreferrer';

        let filePreview;

        // Hiển thị icon đối với tệp PDF
        if (item.mime_type === 'application/pdf') {

            filePreview = document.createElement('div');

            filePreview.className = 'rd-pdf-preview';

            const icon = document.createElement('i');

            icon.setAttribute('data-lucide', 'file-text');

            filePreview.appendChild(icon);

        } else {

            // Hiển thị hình ảnh bằng chứng
            filePreview = document.createElement('img');

            filePreview.src = link.href;

            filePreview.alt = 'Bằng chứng xác minh';

            filePreview.loading = 'lazy';

        }

        const name = document.createElement('span');

        name.textContent = item.original_name;

        link.append(filePreview, name);

        container.appendChild(link);

    });

    initializeIcons();

}


    // ======================================
    // 8. HIỂN THỊ KẾT QUẢ XÁC MINH
    // ======================================

    function renderVerification(item) {

        const box = get('rdVerification');

        const title = get('rdVerificationTitle');

        const description = get('rdVerificationText');


        box.className =
            'rd-verification status-' + item.status;


        const results = {

            processing: {

                title: 'Yêu cầu đang được xử lý',

                text: 'Vui lòng chờ người đăng kiểm tra thông tin xác minh.'

            },

            confirmed: {

                title: 'Yêu cầu đã được xác minh',

                text: 'Hai bên có thể thống nhất thời gian và địa điểm trao trả đồ vật.'

            },

            cancelled: {

                title: 'Yêu cầu đã được hủy',

                text: 'Yêu cầu này không còn được tiếp tục xử lý.'

            },

            disputed: {

                title: 'Yêu cầu đang tranh chấp',

                text: 'Việc trao trả tạm thời được dừng để xác minh thêm thông tin.'

            },

            rejected: {

                title: 'Yêu cầu bị từ chối',

                text: 'Vui lòng kiểm tra kết quả xử lý của người đăng.'

            },

            completed: {

                title: 'Trao trả đồ vật thành công',

                text: 'Hai bên đã xác nhận hoàn tất việc bàn giao đồ vật.'

            }

        };


        const result = results[item.status] || {

            title: 'Trạng thái yêu cầu',

            text: 'Chưa có thông tin kết quả xử lý.'

        };


        title.textContent = result.title;

        description.textContent = result.text;


        // Hiển thị phản hồi của người đăng

        get('rdResponse').hidden =
            !item.response_message;


        get('rdResponseText').textContent =
            item.response_message || '';

    }


    // ======================================
    // 9. HIỂN THỊ THÔNG TIN LIÊN HỆ
    // ======================================

    function renderContact(item) {

        const contactText = get('rdContactText');

        const contactData = get('rdContactData');


        // Không hiển thị thông tin liên hệ trực tiếp
        // tại trang chi tiết yêu cầu.
        // Việc chia sẻ liên hệ được xử lý tại handover.php.

        if (contactData) {

            contactData.hidden = true;

        }


        const contactEmail = get('rdContactEmail');

        const contactPhone = get('rdContactPhone');


        if (contactEmail) {

            contactEmail.textContent = '';

        }


        if (contactPhone) {

            contactPhone.textContent = '';

        }


        if (contactText) {

            contactText.textContent =

                'Thông tin liên hệ chỉ được chia sẻ sau khi yêu cầu được chấp thuận và cả hai bên đồng ý.';

        }


        contactButton.textContent =
            'Liên hệ người dùng';


        // Chỉ cho phép truy cập chức năng liên hệ
        // khi yêu cầu đã được xác nhận.

        contactButton.disabled =
            item.status !== 'confirmed';


        // Ẩn nút đồng ý chia sẻ liên hệ cũ

        const consentButton = get('rdConsentButton');

        if (consentButton) {

            consentButton.hidden = true;

        }

    }


    // ======================================
    // 10. HIỂN THỊ TRẠNG THÁI TRAO TRẢ
    // ======================================

    function renderHandover(item) {

        const isClaim =
            item.request_type === 'claim';


        // Trạng thái xác nhận của người yêu cầu

        get('rdRequesterHandover').textContent =

            Number(item.requester_handover_confirmed) === 1

                ? 'Đã xác nhận'

                : 'Chưa xác nhận';


        // Trạng thái xác nhận của người đăng

        get('rdOwnerHandover').textContent =

            Number(item.owner_handover_confirmed) === 1

                ? 'Đã xác nhận'

                : 'Chưa xác nhận';


        // Nội dung nút tùy theo loại yêu cầu

        handoverButton.textContent =

            Number(item.requester_handover_confirmed) === 1

                ? 'Bạn đã xác nhận'

                : isClaim

                    ? 'Đã nhận được đồ'

                    : 'Đã hoàn trả';


        // Không xác nhận trực tiếp tại trang này.
        // Người dùng sẽ được chuyển sang trang trao trả.

        handoverButton.disabled =

            item.status !== 'confirmed'

            || Number(
                item.requester_handover_confirmed
            ) === 1;


        // Hiển thị ghi chú về quá trình trao trả

        get('rdHandoverNote').textContent =

            item.status === 'completed'

                ? 'Việc trao trả đã hoàn tất.'

                : 'Bài đăng chỉ chuyển sang Đã trả lại khi cả hai bên xác nhận đã bàn giao.';


        // ======================================
        // LIÊN KẾT TRANG TRAO TRẢ ĐỒ VẬT
        // ======================================

        handoverLink.href =

            HOME_URL

            + '?page=handover&id='

            + encodeURIComponent(item.id)

            + '&from=requester';


        // Chỉ hiển thị liên kết khi yêu cầu
        // đã xác nhận hoặc đã hoàn tất.

        handoverLink.hidden =

            !['confirmed', 'completed'].includes(
                item.status
            );


        // Tạo lại icon cho nút thông tin trao trả

        const icon = document.createElement('i');

        icon.setAttribute('data-lucide', 'handshake');


        // Nội dung nút phụ thuộc trạng thái yêu cầu

        const linkText = document.createTextNode(

            item.status === 'completed'

                ? 'Xem kết quả trao trả'

                : 'Thông tin trao trả'

        );


        handoverLink.replaceChildren(

            icon,

            linkText

        );

    }


    // ======================================
    // 11. HIỂN THỊ TOÀN BỘ DỮ LIỆU
    // ======================================

    function renderDetail(data) {

        currentRequest = data.request;

        const item = currentRequest;

        const isClaim =
            item.request_type === 'claim';


        // Tiêu đề loại yêu cầu

        get('rdItemHeading').textContent =

            isClaim

                ? 'Đồ vật bạn muốn nhận lại'

                : 'Đồ vật bạn đã nhặt được';


        // Tên đồ vật

        get('rdItemTitle').textContent =
            item.title;


        // Địa điểm

        get('rdLocation').textContent =
            item.location;


        // Thời gian xảy ra sự việc

        get('rdDate').textContent =
            formatDate(item.event_time);


        // Ngày gửi yêu cầu

        get('rdRequestDate').textContent =
            formatDate(item.created_at);


        // Mã yêu cầu

        get('rdRequestCode').textContent =

            'YC' + String(item.id).padStart(3, '0');


        // Hiển thị trạng thái yêu cầu

        const status = get('rdStatus');

        status.textContent =
            statuses[item.status] || '—';

        status.className =
            'rd-status status-' + item.status;


        // Đặc điểm nhận dạng

        get('rdIdentification').textContent =
            item.identification_details;


        // Lời nhắn của người yêu cầu

        get('rdNote').textContent =
            item.message || 'Không có lời nhắn.';


        // Vai trò của người đăng

        get('rdOwnerRole').textContent =

            isClaim

                ? 'Người nhặt được'

                : 'Người bị mất';


        // Họ tên người đăng

        get('rdOwnerName').textContent =
            item.owner_name;


        // Đường dẫn xem chi tiết đồ vật

        get('rdPostDetail').href =

            HOME_URL

            + '?page=detail&id='

            + encodeURIComponent(item.post_id);


        get('rdPostDetail').hidden =
            !item.post_public;


        // Chỉ hiển thị thẻ thông tin trao trả
        // khi yêu cầu đã được xác nhận hoặc hoàn tất.

        get('rdHandoverCard').hidden =

            !['confirmed', 'completed'].includes(
                item.status
            );


        // Hiển thị hình ảnh đồ vật

        renderImage(item.image_path);


        // Hiển thị bằng chứng xác minh

        renderEvidence(data.evidence);
        initializeSupplement(item.id);


        // Hiển thị kết quả xác minh

        renderVerification(item);


        // Hiển thị thông tin liên hệ

        renderContact(item);


        // Hiển thị thông tin trao trả

        renderHandover(item);


        // Hiển thị nội dung trang

        content.hidden = false;


        // Khởi tạo lại các icon

        initializeIcons();

    }
    // ==========================================
// BỔ SUNG BẰNG CHỨNG XÁC MINH
// ==========================================

async function initializeSupplement(requestId) {

    const section = root.querySelector('#rdSupplement');

    const form = root.querySelector('#rdSupplementForm');

    const note = root.querySelector('#rdSupplementNote');

    const files = root.querySelector('#rdSupplementFiles');

    const submit = root.querySelector('#rdSupplementSubmit');

    const message = root.querySelector('#rdSupplementMessage');

    const result = root.querySelector('#rdSupplementResult');

    if (

        !section

        || !form

        || !note

        || !files

        || !submit

        || !message

        || !result

    ) {

        return;

    }

    const supplementUrl =

        BASE_URL

        + 'backend/php/request-supplement.php?id='

        + encodeURIComponent(requestId);

    let permission = null;

    let csrfToken = '';

    let submittingSupplement = false;

    section.hidden = true;


    // ======================================
    // 1. HÀM GỌI API
    // ======================================

    async function supplementRequest(options = {}) {

        const response = await fetch(supplementUrl, {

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

            if (signal.aborted) {

                throw error;

            }

            throw new Error(

                'Phản hồi từ máy chủ không hợp lệ.'

            );

        }

        if (!response.ok || !data || !data.success) {

            throw new Error(

                data?.message

                || 'Không thể xử lý yêu cầu.'

            );

        }

        return data;

    }


    // ======================================
    // 2. KIỂM TRA QUYỀN BỔ SUNG
    // ======================================

    try {

        const data = await supplementRequest();

        if (signal.aborted) return;

        permission = data.permission;

        csrfToken = data.csrf_token;

        if (!permission || !permission.allowed) {

            return;

        }

        message.textContent = permission.message;

        result.textContent = '';

        section.hidden = false;

        initializeIcons();

    } catch (error) {

        if (!signal.aborted) {

            notify(

                'Không thể kiểm tra quyền bổ sung bằng chứng.'

            );

        }

        return;

    }


    // ======================================
    // 3. XỬ LÝ GỬI BIỂU MẪU
    // ======================================

    form.onsubmit = async function (event) {

        event.preventDefault();

        if (submittingSupplement) return;

        result.textContent = '';

        result.classList.remove('is-success');

        const selectedFiles = Array.from(files.files);

        if (selectedFiles.length === 0) {

            result.textContent =

                'Vui lòng chọn ít nhất một tệp bằng chứng.';

            return;

        }

        if (selectedFiles.length > 5) {

            result.textContent =

                'Chỉ được bổ sung tối đa 5 tệp mỗi lần.';

            return;

        }

        const allowedTypes = [

            'image/jpeg',

            'image/png',

            'application/pdf'

        ];

        for (const file of selectedFiles) {

            const validExtension =

                /\.(jpg|jpeg|png|pdf)$/i.test(file.name);

            if (

                !validExtension

                || (

                    file.type

                    && !allowedTypes.includes(file.type)

                )

            ) {

                result.textContent =

                    'Chỉ chấp nhận tệp JPG, PNG hoặc PDF.';

                return;

            }

            if (

                file.size <= 0

                || file.size > 10 * 1024 * 1024

            ) {

                result.textContent =

                    'Tệp "' + file.name

                    + '" không hợp lệ hoặc vượt quá 10MB.';

                return;

            }

        }

        if (note.value.trim().length > 1000) {

            result.textContent =

                'Nội dung không được vượt quá 1000 ký tự.';

            return;

        }


        // ==================================
        // 4. CHUẨN BỊ DỮ LIỆU
        // ==================================

        const formData = new FormData();

        formData.append('csrf_token', csrfToken);

        formData.append(

            'notification_id',

            permission.notification_id

        );

        formData.append('note', note.value.trim());

        selectedFiles.forEach(function (file) {

            formData.append('evidence[]', file);

        });

        submittingSupplement = true;

        submit.disabled = true;

        files.disabled = true;

        note.disabled = true;

        submit.textContent = 'Đang gửi bằng chứng...';

        let success = false;


        // ==================================
        // 5. GỬI DỮ LIỆU
        // ==================================

        try {

            const data = await supplementRequest({

                method: 'POST',

                body: formData

            });

            success = true;

            if (signal.aborted) return;

            result.textContent = data.message;

            result.classList.add('is-success');

            form.reset();

            notify(data.message, false);

            // Tải lại chi tiết và danh sách bằng chứng.
            await loadDetail();

        } catch (error) {

            if (!signal.aborted) {

                result.textContent = error.message

                    || 'Không thể bổ sung bằng chứng.';

            }

        } finally {

            submittingSupplement = false;

            submit.disabled = success;

            files.disabled = success;

            note.disabled = success;

            submit.textContent = success

                ? 'Đã bổ sung bằng chứng'

                : 'Gửi bổ sung bằng chứng';

        }

    };

}


    // ======================================
    // 12. TẢI DỮ LIỆU CHI TIẾT YÊU CẦU
    // ======================================

    async function loadDetail() {

        loading.hidden = false;

        notify('');

        try {

            const data = await request();


            // Dừng xử lý nếu người dùng
            // đã chuyển sang trang khác.

            if (signal?.aborted) return;


            renderDetail(data);

        } catch (error) {

            if (!signal?.aborted) {

                content.hidden = true;

                notify(error.message);

            }

        } finally {

            loading.hidden = true;

        }

    }


    // ======================================
    // 13. CHUYỂN SANG TRANG TRAO TRẢ
    // ======================================

    function openHandoverPage() {

        if (!currentRequest) return;


        // Kiểm tra trạng thái yêu cầu

        if (

            !['confirmed', 'completed'].includes(
                currentRequest.status
            )

        ) {

            notify(

                'Yêu cầu chưa đủ điều kiện thực hiện trao trả.'

            );

            return;

        }


        // Chuyển sang module trao trả mới

        window.location.href =

            HOME_URL

            + '?page=handover&id='

            + encodeURIComponent(currentRequest.id)

            + '&from=requester';

    }


    // ======================================
    // 14. SỰ KIỆN LIÊN HỆ NGƯỜI DÙNG
    // ======================================

    contactButton.addEventListener(

        'click',

        function () {

            openHandoverPage();

        }

    );


    // ======================================
    // 15. SỰ KIỆN XÁC NHẬN TRAO TRẢ
    // ======================================

    handoverButton.addEventListener(

        'click',

        function () {

            openHandoverPage();

        }

    );


    // ======================================
    // 16. KHỞI TẠO TRANG
    // ======================================

    initializeIcons();


    // Kiểm tra mã yêu cầu trên URL

    if (

        !requestId

        || !/^[1-9][0-9]*$/.test(requestId)

    ) {

        loading.hidden = true;

        notify('Mã yêu cầu không hợp lệ.');

        return;

    }


    // Kiểm tra phần tử liên kết trao trả

    if (!handoverLink) {

        loading.hidden = true;

        notify(

            'Không tìm thấy thành phần thông tin trao trả.'

        );

        return;

    }


    // Tải dữ liệu từ cơ sở dữ liệu

    await loadDetail();

};