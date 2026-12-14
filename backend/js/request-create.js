window.initRequestCreatePage = async function (root, signal) {

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/request-create.php';

    const params = new URLSearchParams(
        window.location.search
    );

    const postId = params.get('id');

    const form = root.querySelector('#rcForm');
    const loading = root.querySelector('#rcLoading');
    const content = root.querySelector('#rcContent');
    const message = root.querySelector('#rcMessage');

    const title = root.querySelector('#rcTitle');
    const description = root.querySelector('#rcDescription');

    const identification = root.querySelector('#rcIdentification');
    const evidence = root.querySelector('#rcEvidence');
    const evidenceLabel = root.querySelector('#rcEvidenceLabel');

    const preview = root.querySelector('#rcPreview');
    const uploadZone = root.querySelector('#rcUploadZone');

    const submit = root.querySelector('#rcSubmit');
    const cancel = root.querySelector('#rcCancel');
    const back = root.querySelector('#rcBack');

    const dialog = root.querySelector('#rcSuccessDialog');
    const successMessage = root.querySelector('#rcSuccessMessage');

    let csrfToken = '';
    let requestType = '';
    let selectedFiles = [];
    let previewUrls = [];
    let submitting = false;
    let completed = false;
    let duplicateBlocked = false;

    // ======================================
    // 1. KHỞI TẠO ICON
    // ======================================

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }

    // ======================================
    // 2. HIỂN THỊ THÔNG BÁO
    // ======================================

    function notify(text, error = true) {

        message.textContent = text;

        message.hidden = !text;

        message.classList.toggle('error', error);

    }

    // ======================================
    // 3. ĐỊNH DẠNG NGÀY
    // ======================================

    function formatDate(value) {

        if (!value) return '';

        return value.substring(0, 10)
            .split('-')
            .reverse()
            .join('/');

    }

    // ======================================
    // 4. ĐƯỜNG DẪN QUAY LẠI
    // ======================================

    const detailUrl =
        BASE_URL
        + 'backend/php/home.php?page=detail&id='
        + encodeURIComponent(postId || '');

    back.href = detailUrl;
    cancel.href = detailUrl;

    cancel.addEventListener('click', function (event) {

        if (submitting) {

            event.preventDefault();

            return;

        }

        if (
            !completed
            && (
                identification.value.trim()
                || selectedFiles.length
                || root.querySelector('#rcNote').value.trim()
            )
        ) {

            if (!window.confirm(
                'Bạn có muốn hủy yêu cầu đang soạn không?'
            )) {

                event.preventDefault();

            }

        }

    });

    // ======================================
    // 5. GIẢI PHÓNG ẢNH XEM TRƯỚC
    // ======================================

    function releasePreviews() {

        previewUrls.forEach(function (url) {

            URL.revokeObjectURL(url);

        });

        previewUrls = [];

    }

    signal.addEventListener('abort', releasePreviews, {

        once: true

    });

    // ======================================
    // 6. HIỂN THỊ ẢNH BẰNG CHỨNG
    // ======================================

    function renderPreviews() {

    // Giải phóng các URL xem trước cũ
    releasePreviews();

    preview.replaceChildren();

    selectedFiles.forEach(function (file, index) {

        const item = document.createElement('div');

        item.className = 'rc-preview-item';

        let filePreview;

        // Hiển thị riêng đối với tệp PDF
        if (
            file.type === 'application/pdf'
            || /\.pdf$/i.test(file.name)
        ) {

            filePreview = document.createElement('div');

            filePreview.className = 'rc-pdf-preview';

            const icon = document.createElement('i');

            icon.setAttribute('data-lucide', 'file-text');

            const name = document.createElement('span');

            name.textContent = file.name;

            filePreview.append(icon, name);

        } else {

            // Hiển thị ảnh JPG hoặc PNG
            filePreview = document.createElement('img');

            const url = URL.createObjectURL(file);

            previewUrls.push(url);

            filePreview.src = url;

            filePreview.alt = 'Bằng chứng ' + (index + 1);

        }

        // Nút xóa bằng chứng
        const remove = document.createElement('button');

        remove.type = 'button';

        remove.className = 'rc-remove-image';

        remove.setAttribute('aria-label', 'Xóa tệp');

        remove.textContent = '×';

        remove.addEventListener('click', function () {

            if (submitting || completed) return;

            selectedFiles.splice(index, 1);

            renderPreviews();

        });

        item.append(filePreview, remove);

        preview.appendChild(item);

    });

    // Cập nhật số lượng tệp
    root.querySelector('#rcImageCount').textContent =
        selectedFiles.length + '/5 tệp';

    // Khởi tạo icon PDF
    if (window.lucide) {

        window.lucide.createIcons();

    }

}

    // ======================================
    // 7. KIỂM TRA FILE TẢI LÊN
    // ======================================

    
    function addFiles(files) {

        if (submitting || completed || duplicateBlocked) return;

        const MAX_FILES = 5;
        const MAX_FILE_SIZE = 10 * 1024 * 1024;

        const allowedTypes = [
            'image/jpeg',
            'image/png',
            'application/pdf'
        ];

        const allowedExtensions = [
            'jpg',
            'jpeg',
            'png',
            'pdf'
        ];

        const incoming = Array.from(files || []);

        if (incoming.length === 0) return;

        const newFiles = [];

        let duplicateCount = 0;

        // Kiểm tra từng tệp được chọn
        for (const file of incoming) {

            const extension = file.name
                .split('.')
                .pop()
                .toLowerCase();

            const mimeType = (file.type || '')
                .toLowerCase();

            // Kiểm tra định dạng tệp
            const validExtension =
                allowedExtensions.includes(extension);

            const validMime =
                mimeType === ''
                || allowedTypes.includes(mimeType);

            if (!validExtension || !validMime) {

                notify(
                    'Tệp "' + file.name +
                    '" không hợp lệ. Chỉ chấp nhận JPG, PNG hoặc PDF.'
                );

                return;

            }

            // Không chấp nhận tệp rỗng
            if (file.size === 0) {

                notify(
                    'Tệp "' + file.name +
                    '" không có dữ liệu.'
                );

                return;

            }

            // Kiểm tra dung lượng từng tệp
            if (file.size > MAX_FILE_SIZE) {

                notify(
                    'Tệp "' + file.name +
                    '" vượt quá dung lượng cho phép 10MB.'
                );

                return;

            }

            // Kiểm tra tệp đã chọn hoặc trùng trong lần chọn mới
            const duplicate = [
                ...selectedFiles,
                ...newFiles
            ].some(function (old) {

                return old.name === file.name
                    && old.size === file.size
                    && old.lastModified === file.lastModified;

            });

            if (duplicate) {

                duplicateCount++;

                continue;

            }

            newFiles.push(file);

        }

        // Kiểm tra giới hạn sau khi loại tệp trùng
        if (
            selectedFiles.length + newFiles.length
            > MAX_FILES
        ) {

            notify(
                'Chỉ được tải lên tối đa '
                + MAX_FILES
                + ' tệp bằng chứng.'
            );

            return;

        }

        // Thêm các tệp hợp lệ
        selectedFiles.push(...newFiles);

        // Cập nhật giao diện xem trước
        renderPreviews();

        // Thông báo kết quả
        if (duplicateCount > 0) {

            notify(
                'Đã bỏ qua '
                + duplicateCount
                + ' tệp được chọn trùng.'
            );

        } else {

            notify('');

        }

    }

    // ======================================
    // 8. CHỌN VÀ KÉO THẢ ẢNH
    // ======================================

    evidence.addEventListener('change', function () {

        addFiles(evidence.files);

        evidence.value = '';

    });

    uploadZone.addEventListener('dragover', function (event) {

        event.preventDefault();

        uploadZone.classList.add('dragging');

    });

    uploadZone.addEventListener('dragleave', function () {

        uploadZone.classList.remove('dragging');

    });

    uploadZone.addEventListener('drop', function (event) {

        event.preventDefault();

        uploadZone.classList.remove('dragging');

        addFiles(event.dataTransfer.files);

    });

    // ======================================
    // 9. GỌI API
    // ======================================

    
    async function request(options = {}) {

        let response;

        // ==================================
        // KIỂM TRA KẾT NỐI MÁY CHỦ
        // ==================================

        try {

            response = await fetch(

                API_URL + '?id='
                + encodeURIComponent(postId),

                {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: signal,
                    ...options
                }

            );

        } catch (error) {

            if (
                error.name === 'AbortError'
                || signal?.aborted
            ) {

                throw error;

            }

            throw new Error(
                'Không thể kết nối đến máy chủ. '
                + 'Vui lòng kiểm tra kết nối và thử lại.'
            );

        }

        // ==================================
        // KIỂM TRA PHIÊN ĐĂNG NHẬP
        // ==================================

        if (response.status === 401) {

            window.location.replace(
                BASE_URL + 'frontend/html/login.html'
            );

            throw new Error(
                'Phiên đăng nhập đã hết hạn.'
            );

        }

        // ==================================
        // ĐỌC DỮ LIỆU JSON AN TOÀN
        // ==================================

        let data;

        try {

            data = await response.json();

        } catch (error) {

            if (
                error.name === 'AbortError'
                || signal?.aborted
            ) {

                throw error;

            }

            if (response.status === 413) {

                throw new Error(
                    'Tổng dung lượng bằng chứng vượt quá '
                    + 'giới hạn của máy chủ. '
                    + 'Vui lòng giảm dung lượng và thử lại.'
                );

            }

            if (response.status >= 500) {

                throw new Error(
                    'Máy chủ đang gặp sự cố. '
                    + 'Vui lòng thử lại sau.'
                );

            }

            throw new Error(
                'Máy chủ trả về dữ liệu không hợp lệ. '
                + 'Vui lòng thử lại.'
            );

        }

        // ==================================
        // KIỂM TRA CẤU TRÚC PHẢN HỒI
        // ==================================

        if (
            !data
            || typeof data !== 'object'
            || Array.isArray(data)
        ) {

            throw new Error(
                'Dữ liệu phản hồi không hợp lệ.'
            );

        }

        // ==================================
        // KIỂM TRA KẾT QUẢ XỬ LÝ
        // ==================================
        // Nhận diện lỗi gửi trùng yêu cầu
        if (
            response.status === 409
            && data.code === 'DUPLICATE_REQUEST'
        ) {

            const duplicateError = new Error(

                data.message
                || 'Bạn đã có yêu cầu đối với đồ vật này.'

            );

            duplicateError.code = 'DUPLICATE_REQUEST';

            duplicateError.requestId = data.request_id;

            duplicateError.requestStatus = data.request_status;

            throw duplicateError;

        }

        if (!response.ok || !data.success) {

            if (
                typeof data.message === 'string'
                && data.message.trim()
            ) {

                throw new Error(data.message);

            }

            if (response.status === 413) {

                throw new Error(
                    'Dung lượng dữ liệu gửi lên quá lớn.'
                );

            }

            throw new Error(
                'Không thể xử lý yêu cầu. '
                + 'Vui lòng thử lại.'
            );

        }

        return data;

    }


    // ======================================
    // 10. HIỂN THỊ THÔNG TIN BIỂU MẪU
    // ======================================

    function renderForm(data) {

        const post = data.post;

        const user = data.user;

        requestType = data.request_type;

        csrfToken = data.csrf_token;

        root.querySelector('#rcFullName').value =
            user.full_name;

        root.querySelector('#rcStudentCode').value =
            user.student_code || '';

        root.querySelector('#rcEmail').value =
            user.email;

        root.querySelector('#rcItemTitle').textContent =
            post.title;

        root.querySelector('#rcItemLocation').textContent =
            post.location;

        root.querySelector('#rcItemDate').textContent =
            formatDate(post.event_time);

        root.querySelector('#rcItemOwner').textContent =
            post.owner_name;

        const status = root.querySelector('#rcItemStatus');

        const itemHeading = root.querySelector('#rcItemHeading');

        if (requestType === 'claim') {

            title.textContent =
                'Yêu cầu nhận lại – ' + post.title;

            description.textContent =
                'Cung cấp thông tin xác minh để chứng minh bạn là chủ sở hữu đồ vật.';

            itemHeading.textContent =
                'Đồ vật bạn muốn nhận lại';

            evidenceLabel.textContent =
                'Bằng chứng sở hữu *';

            identification.placeholder =
                'Mô tả màu sắc, dấu hiệu riêng, đặc điểm chỉ chủ sở hữu biết...';

            status.textContent = 'Đang tìm chủ';

            status.classList.add('finding-owner');

        } else {

            title.textContent =
                'Thông báo đã nhặt được – ' + post.title;

            description.textContent =
                'Cung cấp thông tin và hình ảnh đồ vật bạn đã nhặt được.';

            itemHeading.textContent =
                'Đồ vật bạn đã nhặt được';

            evidenceLabel.textContent =
                'Hình ảnh chi tiết đồ vật *';

            identification.placeholder =
                'Mô tả đặc điểm đồ vật, tình trạng và thông tin nhận dạng...';

            status.textContent = 'Đang tìm kiếm';

            status.classList.add('searching');

        }

        const image = root.querySelector('#rcItemImage');

        const placeholder =
            root.querySelector('#rcItemPlaceholder');

        if (
            typeof post.image_path === 'string'
            && post.image_path.startsWith('uploads/posts/')
        ) {

            const url = new URL(
                post.image_path,
                window.location.origin + BASE_URL
            );

            if (
                url.origin === window.location.origin
                && url.pathname.startsWith(
                    BASE_URL + 'uploads/posts/'
                )
            ) {

                image.addEventListener('load', function () {

                    image.hidden = false;

                    placeholder.hidden = true;

                });

                image.addEventListener('error', function () {

                    image.hidden = true;

                    placeholder.hidden = false;

                });

                image.src = url.href;

            }

        }

        loading.hidden = true;

        content.hidden = false;

        submit.disabled = false;

        initializeIcons();

    }

    // ======================================
    // 11. TẢI DỮ LIỆU BAN ĐẦU
    // ======================================

    async function initialize() {

        if (!postId || !/^[1-9][0-9]*$/.test(postId)) {

            loading.hidden = true;

            notify('Mã bài đăng không hợp lệ.');

            return;

        }

        try {

            const data = await request();

            if (signal.aborted) return;

            renderForm(data);

        } catch (error) {

            if (!signal.aborted) {

                loading.hidden = true;

                notify(error.message);

            }

        }

    }

    // ======================================
    // 12. GỬI YÊU CẦU
    // ======================================

    form.addEventListener('submit', async function (event) {

        event.preventDefault();

        // Không gửi khi đang xử lý, đã hoàn tất
        // hoặc đã phát hiện yêu cầu trùng.
        if (submitting || completed || duplicateBlocked) {

            return;

        }

        const details = identification.value.trim();

        const note =
            root.querySelector('#rcNote').value.trim();

        // Kiểm tra đặc điểm nhận dạng
        if (details.length < 10 || details.length > 1000) {

            notify(
                'Đặc điểm nhận dạng phải từ 10 đến 1000 ký tự.'
            );

            identification.focus();

            return;

        }


        // Kiểm tra lời nhắn
        if (note.length > 500) {

            notify(
                'Lời nhắn không được vượt quá 500 ký tự.'
            );

            return;

        }


        // Bắt buộc cung cấp bằng chứng
        // đối với cả yêu cầu nhận lại và hoàn trả
        if (selectedFiles.length === 0) {

            notify(

                requestType === 'claim'

                    ? 'Vui lòng cung cấp bằng chứng sở hữu.'

                    : 'Vui lòng cung cấp bằng chứng về đồ vật đã nhặt được.'

            );

            return;

        }
        const body = new FormData();

        body.append('csrf_token', csrfToken);

        body.append('identification_details', details);

        body.append('message', note);

        selectedFiles.forEach(function (file) {

            body.append('evidence[]', file);

        });

        submitting = true;

        submit.disabled = true;

        evidence.disabled = true;

        identification.disabled = true;

        root.querySelector('#rcNote').disabled = true;

        submit.textContent = 'Đang gửi yêu cầu...';

        notify('');

        try {

            const result = await request({

                method: 'POST',

                body: body

            });

            if (signal.aborted) return;

            completed = true;

            releasePreviews();

            selectedFiles = [];

            preview.replaceChildren();

            root.querySelector('#rcImageCount').textContent =
                '0/5 ảnh';

            successMessage.textContent = result.message;

            notify(result.message, false);

            dialog.showModal();

        } catch (error) {

            if (!signal.aborted) {

                // Khóa biểu mẫu nếu đã tồn tại yêu cầu
                if (error.code === 'DUPLICATE_REQUEST') {

                    duplicateBlocked = true;

                }

                notify(error.message);

            }

        } finally {

            submitting = false;

            // Xác định trạng thái khóa biểu mẫu
            const formLocked =
                completed || duplicateBlocked;

            submit.disabled = formLocked;

            evidence.disabled = formLocked;

            identification.disabled = formLocked;

            root.querySelector('#rcNote').disabled = formLocked;

            // Cập nhật nội dung nút gửi
            if (completed) {

                submit.textContent = 'Đã gửi yêu cầu';

            } else if (duplicateBlocked) {

                submit.textContent = 'Đã có yêu cầu';

            } else {

                submit.textContent = 'Gửi yêu cầu';

            }

        }

    });

    // ======================================
    // 13. KHỞI CHẠY
    // ======================================

    submit.disabled = true;

    initializeIcons();

    await initialize();

};