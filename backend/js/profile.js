
window.initProfilePage = async function (root, signal, renderUser) {

    const form = root.querySelector('form');
    const file = root.querySelector('#profileFile');
    const preview = root.querySelector('#profilePreview');
    const message = root.querySelector('#profileMessage');
    const save = root.querySelector('#profileSave');
    const cancel = root.querySelector('#profileCancel');

    let original;
    let token;
    let objectUrl;

    const fields = [
        'full_name',
        'student_code',
        'email',
        'phone',
        'role'
    ];

    const API_URL =
        '/timkiemdothatlac/backend/php/profile.php';

    const BASE_URL =
        '/timkiemdothatlac/';

    // 1. Hiển thị thông báo
    function notify(text, error = false) {
        message.textContent = text;
        message.classList.toggle('error', error);
    }

    // 2. Giải phóng ảnh xem trước
    function release() {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
    }

    signal.addEventListener('abort', release, {
        once: true
    });

    // 3. Khôi phục thông tin hồ sơ
    function reset() {
        release();
        form.reset();

        fields.forEach(function (key) {
            root.querySelector('#pf_' + key).value =
                key === 'role'
                    ? 'Sinh viên'
                    : original[key] ?? '';
        });

        preview.hidden = !original.avatar;

        if (original.avatar) {
            preview.src = new URL(
                original.avatar,
                new URL(BASE_URL, location.origin)
            ).href;
        } else {
            preview.removeAttribute('src');
        }
    }

    // 4. Gọi API
    async function request(options) {

        const response = await fetch(API_URL, {
            credentials: 'same-origin',
            cache: 'no-store',
            ...options
        });

        if (response.status === 401) {
            location.replace(
                BASE_URL + 'frontend/html/login.html'
            );

            throw new Error('Phiên đăng nhập hết hạn.');
        }

        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(
                data.message || 'Không thể xử lý hồ sơ.'
            );
        }

        return data;
    }

    // 5. Tải thông tin người dùng
    save.disabled = true;
    cancel.disabled = true;
    file.disabled = true;

    const data = await request({ signal });

    if (signal.aborted) {
        return;
    }

    original = data.user;
    token = data.csrf_token;

    reset();

    save.disabled = false;
    cancel.disabled = false;
    file.disabled = false;

    // 6. Chọn ảnh đại diện
    file.addEventListener('change', function () {

        const selected = file.files[0];

        if (!selected) {
            return;
        }

        const allowedTypes = [
            'image/jpeg',
            'image/png'
        ];

        if (
            !allowedTypes.includes(selected.type)
            || selected.size > 2097152
        ) {
            file.value = '';

            release();

            preview.hidden = !original.avatar;

            if (original.avatar) {
                preview.src = BASE_URL + original.avatar;
            }

            notify(
                'Ảnh phải là JPG hoặc PNG, tối đa 2MB.',
                true
            );

            return;
        }

        release();

        objectUrl = URL.createObjectURL(selected);

        preview.src = objectUrl;
        preview.hidden = false;

        notify('');
    });

    // 7. Hủy thay đổi
    cancel.addEventListener('click', function () {

        reset();

        notify('Đã hủy thay đổi.');
    });

    // 8. Lưu thông tin hồ sơ
    form.addEventListener('submit', async function (event) {

        event.preventDefault();

        const body = new FormData(form);

        body.append('csrf_token', token);

        save.disabled = true;
        cancel.disabled = true;
        file.disabled = true;

        try {

            const result = await request({
                method: 'POST',
                body: body,
                signal: signal
            });

            if (signal.aborted) {
                return;
            }

            original = result.user;

            reset();

            // Đồng bộ thông tin trên Trang chủ
            renderUser(original);

            notify(result.message);

        } catch (error) {

            if (!signal.aborted) {
                notify(error.message, true);
            }

        } finally {

            save.disabled = false;
            cancel.disabled = false;
            file.disabled = false;
        }
    });
};
