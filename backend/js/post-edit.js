window.initPostEditPage = async function (root, signal) {

    const BASE_URL = '/timkiemdothatlac/';

    const HOME_URL = BASE_URL + 'backend/php/home.php';

    const postId = new URLSearchParams(
        window.location.search
    ).get('id');

    const API_URL = BASE_URL
        + 'backend/php/post-edit.php?id='
        + encodeURIComponent(postId || '');

    const get = id => root.querySelector('#' + id);

    const form = get('peForm');
    const loading = get('peLoading');
    const message = get('peMessage');
    const fileInput = get('peImages');
    const preview = get('pePreview');
    const submitButton = get('peSubmit');
    const cancelButton = get('peCancel');
    const uploadZone = get('peUploadZone');

    let csrfToken = '';
    let version = '';
    let oldImages = [];
    let newImages = [];
    let originalData = '';
    let saving = false;
    let saved = false;

    const MAX_IMAGES = 5;
    const MAX_SIZE = 5 * 1024 * 1024;

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    const statusLabels = {
        pending: 'Chờ duyệt',
        searching: 'Đang tìm kiếm',
        finding_owner: 'Đang tìm chủ',
        returned: 'Đã trả lại',
        rejected: 'Bị từ chối'
    };


    // =====================================
    // 1. HIỂN THỊ THÔNG BÁO
    // =====================================

    function notify(text, error = false) {

        message.textContent = text;

        message.hidden = !text;

        message.classList.toggle('error', error);

    }


    // =====================================
    // 2. KHỞI TẠO ICON
    // =====================================

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }


    // =====================================
    // 3. GỌI API
    // =====================================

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

                data.message || 'Không thể xử lý bài đăng.'

            );

        }

        return data;

    }


    // =====================================
    // 4. KIỂM TRA ĐƯỜNG DẪN ẢNH
    // =====================================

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


    // =====================================
    // 5. TẠO ICON
    // =====================================

    function createIcon(name) {

        const icon = document.createElement('i');

        icon.setAttribute('data-lucide', name);

        return icon;

    }


    // =====================================
    // 6. TẠO THẺ XEM TRƯỚC ẢNH
    // =====================================

    function createPreviewCard(src, label, onRemove) {

        const card = document.createElement('div');

        card.className = 'pe-preview-card';

        const image = document.createElement('img');

        image.src = src;

        image.alt = label;

        image.addEventListener('error', function () {

            image.hidden = true;

        });

        const badge = document.createElement('span');

        badge.className = 'pe-image-label';

        badge.textContent = label;

        const removeButton = document.createElement('button');

        removeButton.type = 'button';

        removeButton.className = 'pe-remove-image';

        removeButton.setAttribute('aria-label', 'Xóa ảnh');

        removeButton.appendChild(createIcon('x'));

        removeButton.addEventListener('click', function () {

            if (!saving && !saved) {

                onRemove();

            }

        });

        card.append(image, badge, removeButton);

        return card;

    }


    // =====================================
    // 7. HIỂN THỊ DANH SÁCH ẢNH
    // =====================================

    function renderImages() {

        preview.replaceChildren();

        oldImages.forEach(function (item, index) {

            const src = getImageUrl(item.image_path);

            if (!src) return;

            const card = createPreviewCard(

                src,

                'Ảnh cũ',

                function () {

                    oldImages.splice(index, 1);

                    renderImages();

                }

            );

            preview.appendChild(card);

        });

        newImages.forEach(function (item, index) {

            const card = createPreviewCard(

                item.url,

                'Ảnh mới',

                function () {

                    URL.revokeObjectURL(item.url);

                    newImages.splice(index, 1);

                    renderImages();

                }

            );

            preview.appendChild(card);

        });

        const total = oldImages.length + newImages.length;

        get('peImageCount').textContent =

            total + ' / ' + MAX_IMAGES + ' ảnh';

        uploadZone.classList.toggle(

            'disabled',

            total >= MAX_IMAGES

        );

        fileInput.disabled =

            saving || saved || total >= MAX_IMAGES;

        initializeIcons();

    }


    // =====================================
    // 8. THÊM ẢNH MỚI
    // =====================================

    function addImages(files) {

        if (saving || saved) return;

        const errors = [];

        Array.from(files).forEach(function (file) {

            const total = oldImages.length + newImages.length;

            if (total >= MAX_IMAGES) {

                errors.push('Chỉ được tải tối đa 5 ảnh.');

                return;

            }

            if (!allowedTypes.includes(file.type)) {

                errors.push(

                    file.name + ': Định dạng không hợp lệ.'

                );

                return;

            }
            if (file.size <= 0) {
  errors.push(file.name + ": Tệp hình ảnh không có dữ liệu.");

  return;
}

            if (file.size > MAX_SIZE) {

                errors.push(

                    file.name + ': Dung lượng vượt quá 5MB.'

                );

                return;

            }

            newImages.push({

                file: file,

                url: URL.createObjectURL(file)

            });

        });

        fileInput.value = '';

        renderImages();

        notify(

            [...new Set(errors)].join(' '),

            errors.length > 0

        );

    }


    // =====================================
    // 9. GIẢI PHÓNG URL ẢNH
    // =====================================

    function releaseImages() {

        newImages.forEach(function (item) {

            URL.revokeObjectURL(item.url);

        });

        newImages = [];

    }

    signal.addEventListener(

        'abort',

        releaseImages,

        { once: true }

    );


    // =====================================
    // 10. ĐẾM KÝ TỰ MÔ TẢ
    // =====================================

    function updateDescriptionCount() {

        get('peDescriptionCount').textContent =

            get('peDescription').value.length + ' / 3000';

    }


    // =====================================
    // 11. KIỂM TRA THAY ĐỔI
    // =====================================

    function snapshot() {

        return JSON.stringify({

            title: get('peTitle').value.trim(),

            category: get('peCategory').value,

            location: get('peLocation').value.trim(),

            date: get('peDate').value,

            time: get('peTime').value,

            description: get('peDescription').value.trim(),

            images: oldImages.map(item => Number(item.id))

        });

    }

    function hasChanges() {

        return originalData !== snapshot()

            || newImages.length > 0;

    }


    // =====================================
    // 12. HIỂN THỊ DỮ LIỆU BÀI ĐĂNG
    // =====================================

    function renderPost(data) {

        const post = data.post;

        csrfToken = data.csrf_token;

        version = data.version;

        get('pePostType').value =

            post.post_type === 'lost'

                ? 'Đồ bị mất'

                : 'Nhặt được';

        get('peTitle').value = post.title;

        get('peLocation').value = post.location;

        get('peDescription').value = post.description;

        get('peDate').value =

            post.event_time.substring(0, 10);

        get('peTime').value =

            post.event_time.substring(11, 16);


        // Danh mục đồ vật

        const category = get('peCategory');

        category.replaceChildren();

        const placeholder = document.createElement('option');

        placeholder.value = '';

        placeholder.textContent = 'Chọn loại đồ vật';

        category.appendChild(placeholder);

        data.categories.forEach(function (item) {

            const option = document.createElement('option');

            option.value = item.id;

            option.textContent = item.name;

            category.appendChild(option);

        });

        category.value = String(post.category_id);


        // Trạng thái hiện tại

        const status = get('peStatus');

        status.textContent =

            statusLabels[post.status] || '—';

        status.className =

            'pe-status status-' + post.status;


        // Lý do từ chối

        if (

            post.status === 'rejected'

            && post.rejection_reason

        ) {

            get('peRejection').hidden = false;

            get('peRejectionReason').textContent =

                post.rejection_reason;

        }


        // Hình ảnh cũ

        oldImages = data.images;

        renderImages();

        updateDescriptionCount();

        originalData = snapshot();

        form.hidden = false;

    }


    // =====================================
    // 13. TẢI DỮ LIỆU BAN ĐẦU
    // =====================================

    async function loadPost() {

        loading.hidden = false;

        form.hidden = true;

        try {

            if (!postId || !/^[1-9]\d*$/.test(postId)) {

                throw new Error('Mã bài đăng không hợp lệ.');

            }

            const data = await request();

            if (signal.aborted) return;

            renderPost(data);

        } catch (error) {

            if (!signal.aborted) {

                notify(error.message, true);

            }

        } finally {

            loading.hidden = true;

        }

    }


    // =====================================
    // 14. KIỂM TRA DỮ LIỆU
    // =====================================

    function validateForm() {

        const title = get('peTitle').value.trim();

        const location = get('peLocation').value.trim();

        const description = get('peDescription').value.trim();

        if (!title || title.length > 200) {

            notify('Vui lòng nhập tên đồ vật hợp lệ.', true);

            get('peTitle').focus();

            return false;

        }

        if (!get('peCategory').value) {

            notify('Vui lòng chọn loại đồ vật.', true);

            get('peCategory').focus();

            return false;

        }

        if (!location || location.length > 255) {

            notify('Vui lòng nhập địa điểm hợp lệ.', true);

            get('peLocation').focus();

            return false;

        }

        if (

            !get('peDate').value

            || !get('peTime').value

        ) {

            notify('Vui lòng nhập đầy đủ thời gian.', true);

            return false;

        }

        if (!description || description.length > 3000) {

            notify('Vui lòng nhập mô tả hợp lệ.', true);

            get('peDescription').focus();

            return false;

        }

        if (oldImages.length + newImages.length > MAX_IMAGES) {

            notify('Chỉ được sử dụng tối đa 5 ảnh.', true);

            return false;

        }

        return true;

    }


    // =====================================
    // 15. TRẠNG THÁI ĐANG LƯU
    // =====================================

    function setSaving(value) {

        saving = value;

        form.querySelectorAll('input, select, textarea, button')

            .forEach(function (element) {

                element.disabled = value || saved;

            });

        submitButton.textContent = value

            ? 'Đang lưu thay đổi...'

            : 'Lưu thay đổi';

        renderImages();

    }


    // =====================================
    // 16. LƯU THAY ĐỔI
    // =====================================

    form.addEventListener('submit', async function (event) {

        event.preventDefault();

        if (saving || saved) return;

        if (!validateForm()) return;

        notify('');

        const body = new FormData();

        body.append('csrf_token', csrfToken);

        body.append('version', version);

        body.append('title', get('peTitle').value.trim());

        body.append('category_id', get('peCategory').value);

        body.append('location', get('peLocation').value.trim());

        body.append('event_date', get('peDate').value);

        body.append('event_time', get('peTime').value);

        body.append(

            'description',

            get('peDescription').value.trim()

        );

        body.append(

            'keep_images',

            JSON.stringify(

                oldImages.map(item => Number(item.id))

            )

        );

        newImages.forEach(function (item) {

            body.append('images[]', item.file);

        });

        setSaving(true);

        try {

            const data = await request({

                method: 'POST',

                body: body

            });

            if (signal.aborted) return;

            saved = true;

            get('peSuccessMessage').textContent = data.message;

            get('peSuccessDialog').showModal();

        } catch (error) {

            if (!signal.aborted) {

                notify(error.message, true);

                message.scrollIntoView({

                    behavior: 'smooth',

                    block: 'center'

                });

            }

        } finally {

            setSaving(false);

        }

    });


    // =====================================
    // 17. SỰ KIỆN CHỌN ẢNH
    // =====================================

    fileInput.addEventListener('change', function () {

        addImages(fileInput.files);

    });


    // =====================================
    // 18. KÉO THẢ ẢNH
    // =====================================

    uploadZone.addEventListener('dragover', function (event) {

        event.preventDefault();

        if (!saving && !saved) {

            uploadZone.classList.add('dragover');

        }

    });

    uploadZone.addEventListener('dragleave', function () {

        uploadZone.classList.remove('dragover');

    });

    uploadZone.addEventListener('drop', function (event) {

        event.preventDefault();

        uploadZone.classList.remove('dragover');

        addImages(event.dataTransfer.files);

    });


    // =====================================
    // 19. HỦY CHỈNH SỬA
    // =====================================

    function goBack() {

        if (saving) return;

        if (!saved && originalData && hasChanges()) {

            const confirmed = window.confirm(

                'Bạn có thay đổi chưa được lưu. '

                + 'Bạn có muốn hủy chỉnh sửa không?'

            );

            if (!confirmed) return;

        }

        releaseImages();

        window.location.href = HOME_URL + '?page=my-posts';

    }

    cancelButton.addEventListener('click', goBack);

    get('peBack').addEventListener('click', function (event) {

        event.preventDefault();

        goBack();

    });

    get('peDescription').addEventListener(

        'input',

        updateDescriptionCount

    );

    get('peSuccessDialog').addEventListener(

        'cancel',

        function (event) {

            event.preventDefault();

            goBack();

        }

    );


    // =====================================
    // 20. KHỞI TẠO TRANG
    // =====================================

    initializeIcons();

    await loadPost();

};