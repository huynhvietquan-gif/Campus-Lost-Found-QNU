window.initHandoverPage = async function (root, signal) {

    const BASE_URL = '/timkiemdothatlac/';

    const HOME_URL = BASE_URL + 'backend/php/home.php';

    const params = new URLSearchParams(window.location.search);

    const requestId = params.get('id');

    const API_URL = BASE_URL
        + 'backend/php/handover.php?id='
        + encodeURIComponent(requestId || '');

    const get = id => root.querySelector('#' + id);

    let csrfToken = '';

    let currentData = null;

    let currentAction = '';

    let busy = false;


    // ==========================================
    // 1. HÀM HỖ TRỢ
    // ==========================================

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }

    function formatDate(value) {

        if (!value) return '—';

        const parts = String(value).split(' ');

        const date = parts[0].split('-');

        if (date.length !== 3) return value;

        return date[2] + '/' + date[1] + '/' + date[0];

    }

    function notify(message, error = false) {

        const element = get('hoMessage');

        element.textContent = message;

        element.hidden = !message;

        element.classList.toggle('error', error);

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

                data.message || 'Không thể thực hiện thao tác.'

            );

        }

        return data;

    }


    // ==========================================
    // 3. HIỂN THỊ ẢNH ĐỒ VẬT
    // ==========================================

    function renderImage(path) {

        const image = get('hoPostImage');

        const placeholder = get('hoImagePlaceholder');

        image.hidden = true;

        placeholder.hidden = false;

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

        if (

            url.origin !== window.location.origin

            || !url.pathname.startsWith(

                BASE_URL + 'uploads/posts/'

            )

        ) {

            return;

        }

        image.onload = function () {

            image.hidden = false;

            placeholder.hidden = true;

        };

        image.onerror = function () {

            image.hidden = true;

            placeholder.hidden = false;

        };

        image.src = url.href;

    }


    // ==========================================
    // 4. HIỂN THỊ TRẠNG THÁI XÁC NHẬN
    // ==========================================

    function renderStep(id, completed, completedText, waitingText) {

        const element = get(id);

        element.textContent = completed

            ? completedText

            : waitingText;

        element.classList.toggle('done', completed);

    }


    // ==========================================
    // 5. HIỂN THỊ DỮ LIỆU
    // ==========================================

    function render(data) {

        currentData = data;

        const item = data.request;

        const post = data.post;

        const state = data.state;

        const partner = data.partner;

        const isOwner = state.is_owner;

        const isCompleted = item.status === 'completed';

        const isConfirmed = item.status === 'confirmed';

        const isGiver = (

            isOwner && item.request_type === 'claim'

        ) || (

            !isOwner && item.request_type === 'return'

        );

        const statusLabels = {

            processing: 'Đang xử lý',

            confirmed: 'Đã xác nhận',

            cancelled: 'Đã hủy',

            disputed: 'Đang tranh chấp',

            rejected: 'Bị từ chối',

            completed: 'Đã xác nhận'

        };

        const postStatusLabels = {

            pending: 'Chờ duyệt',

            searching: 'Đang tìm kiếm',

            finding_owner: 'Đang tìm chủ',

            returned: 'Đã trả lại',

            rejected: 'Bị từ chối'

        };


        // Thông tin bài đăng.

        get('hoPostTitle').textContent = post.title;

        get('hoPostLocation').textContent = post.location;

        get('hoPostDate').textContent =

            formatDate(post.event_time);

        get('hoRequestCode').textContent =

            'YC' + String(item.id).padStart(3, '0');

        get('hoRequestStatus').textContent =

            statusLabels[item.status] || '—';

        get('hoRequestStatus').className =

            'ho-status status-' + item.status;

        get('hoPostStatus').textContent =

            postStatusLabels[post.status] || '—';

        get('hoPostStatus').className =

            'ho-status status-' + post.status;

        renderImage(post.image_path);


        // Đường dẫn quay lại đúng vai trò.

        const backLink = get('hoBack');

        if (isOwner) {

            backLink.href = HOME_URL
                + '?page=request-process&id='
                + encodeURIComponent(post.id)
                + '&request_id='
                + encodeURIComponent(item.id);

            get('hoBackText').textContent = 'Xử lý yêu cầu';

        } else {

            backLink.href = HOME_URL
                + '?page=request-detail&id='
                + encodeURIComponent(item.id);

            get('hoBackText').textContent =

                'Chi tiết yêu cầu của tôi';

        }

        get('hoPostDetail').href = HOME_URL
            + '?page=detail&id='
            + encodeURIComponent(post.id);

        get('hoPostDetail').hidden = !post.is_public;


        // Tiêu đề theo vai trò thực tế.

        get('hoItemHeading').textContent = isGiver

            ? 'Đồ vật bạn sẽ hoàn trả'

            : 'Đồ vật bạn sẽ nhận lại';

        get('hoPartnerRole').textContent = isGiver

            ? 'Người nhận lại đồ'

            : 'Người hoàn trả đồ';

        get('hoPartnerName').textContent = partner.full_name;


        // Thông tin liên hệ.

        get('hoContactInformation').hidden =

            !state.contact_visible;

        get('hoPartnerEmail').textContent =

            partner.email || 'Chưa được chia sẻ';

        get('hoPartnerPhone').textContent =

            partner.phone || 'Chưa cập nhật';

        renderStep(

            'hoMyConsent',

            state.my_consent,

            'Đã đồng ý chia sẻ',

            'Chưa đồng ý chia sẻ'

        );

        renderStep(

            'hoPartnerConsent',

            state.partner_consent,

            'Đã đồng ý chia sẻ',

            'Chưa đồng ý chia sẻ'

        );


        // Tiến độ bàn giao.

        renderStep(

            'hoMyConfirmation',

            state.my_confirmed,

            'Đã xác nhận',

            'Chưa xác nhận'

        );

        renderStep(

            'hoPartnerConfirmation',

            state.partner_confirmed,

            'Đã xác nhận',

            'Chưa xác nhận'

        );


        // Nút liên hệ.

        get('hoContactButton').hidden =

            !state.can_manage || state.my_consent;

        get('hoWithdrawButton').hidden =

            !state.can_manage || !state.my_consent;


        // Nút xác nhận trao trả.

        get('hoConfirmButton').textContent = isGiver

            ? 'Đã hoàn trả'

            : 'Đã nhận được đồ';

        get('hoConfirmButton').hidden =

            !isConfirmed || state.my_confirmed;

        get('hoConfirmButton').disabled =

            busy || !state.can_manage;


        // Thông báo theo từng trạng thái.

        let title = '';

        let description = '';

        if (isCompleted) {

            title = 'Trao trả đồ vật thành công';

            description =

                'Cả hai bên đã xác nhận hoàn tất việc bàn giao đồ vật.';

        } else if (state.has_dispute || item.status === 'disputed') {

            title = 'Yêu cầu đang tranh chấp';

            description =

                'Tạm dừng việc xác nhận trao trả cho đến khi quản trị viên giải quyết.';

        } else if (isConfirmed && !state.can_manage) {

            title = 'Tạm dừng trao trả';

            description =

                'Bài đăng hoặc tài khoản liên quan hiện không đủ điều kiện thực hiện trao trả.';

        } else if (isConfirmed && state.my_confirmed) {

            title = 'Bạn đã xác nhận';

            description =

                'Đang chờ bên còn lại xác nhận việc bàn giao đồ vật.';

        } else if (isConfirmed) {

            title = 'Yêu cầu đã được xác minh';

            description =

                'Hai bên có thể thống nhất cách trao trả và xác nhận sau khi bàn giao thực tế.';

        } else {

            title = statusLabels[item.status] || 'Chưa xác nhận';

            description =

                'Yêu cầu chưa đủ điều kiện thực hiện trao trả đồ vật.';

        }

        get('hoNoticeTitle').textContent = title;

        get('hoNoticeDescription').textContent = description;

        get('hoNotice').classList.toggle(

            'completed',

            isCompleted

        );

        get('hoCompletedDate').hidden = !isCompleted;

        get('hoCompletedDate').textContent =

            'Ngày hoàn tất: ' + formatDate(item.completed_at);

        get('hoContactSection').hidden = !isConfirmed;

        get('hoProgressSection').hidden =

            !isConfirmed && !isCompleted;

        get('hoActions').hidden =

            !isConfirmed || !state.can_manage;

        get('hoContent').hidden = false;

        initializeIcons();

    }


    // ==========================================
    // 6. TẢI DỮ LIỆU
    // ==========================================

    async function loadData() {

        get('hoLoading').hidden = false;

        try {

            if (!requestId || !/^[1-9]\d*$/.test(requestId)) {

                throw new Error('Mã yêu cầu không hợp lệ.');

            }

            const data = await request();

            if (signal.aborted) return;

            csrfToken = data.csrf_token;

            render(data);

        } catch (error) {

            if (!signal.aborted) {

                notify(error.message, true);

            }

        } finally {

            get('hoLoading').hidden = true;

        }

    }


    // ==========================================
    // 7. HỘP THOẠI XÁC NHẬN
    // ==========================================

    const actions = {

        consent: {

            title: 'Chia sẻ thông tin liên hệ',

            description:

                'Bạn đồng ý chia sẻ email và số điện thoại trong hồ sơ với người còn lại khi cả hai bên cùng đồng ý?',

            button: 'Đồng ý chia sẻ'

        },

        withdraw: {

            title: 'Ngừng chia sẻ thông tin liên hệ',

            description:

                'Hệ thống sẽ ngừng hiển thị thông tin liên hệ giữa hai bên. Thông tin đã được xem trước đó không thể thu hồi.',

            button: 'Ngừng chia sẻ'

        },

        confirm: {

            title: 'Xác nhận trao trả đồ vật',

            description:

                'Chỉ xác nhận khi bạn đã thực sự giao hoặc nhận được đồ vật. Sau khi cả hai bên xác nhận, yêu cầu sẽ được hoàn tất.',

            button: 'Xác nhận'

        }

    };

    function openDialog(action) {

        if (busy || !actions[action]) return;

        currentAction = action;

        const config = actions[action];

        get('hoDialogTitle').textContent = config.title;

        get('hoDialogDescription').textContent =

            config.description;

        get('hoDialogSubmit').textContent = config.button;

        get('hoDialogError').hidden = true;

        get('hoDialog').showModal();

    }


    // ==========================================
    // 8. TRẠNG THÁI ĐANG XỬ LÝ
    // ==========================================

    function setBusy(value) {

        busy = value;

        [

            'hoContactButton',

            'hoWithdrawButton',

            'hoConfirmButton',

            'hoRefreshButton',

            'hoDialogSubmit',

            'hoDialogCancel'

        ].forEach(function (id) {

            get(id).disabled = value;

        });

        if (!value && currentData) {

            get('hoConfirmButton').disabled =

                !currentData.state.can_manage;

        }

    }


    // ==========================================
    // 9. GỬI THAO TÁC
    // ==========================================

    get('hoDialogForm').addEventListener(

        'submit',

        async function (event) {

            event.preventDefault();

            if (busy || !currentAction) return;

            const body = new FormData();

            body.append('csrf_token', csrfToken);

            body.append('action', currentAction);

            setBusy(true);

            get('hoDialogError').hidden = true;

            try {

                const data = await request({

                    method: 'POST',

                    body: body

                });

                if (signal.aborted) return;

                get('hoDialog').close();

                notify(data.message);

                await loadData();

            } catch (error) {

                if (!signal.aborted) {

                    get('hoDialogError').textContent =

                        error.message;

                    get('hoDialogError').hidden = false;

                }

            } finally {

                setBusy(false);

            }

        }

    );


    // ==========================================
    // 10. SỰ KIỆN NÚT BẤM
    // ==========================================

    get('hoContactButton').addEventListener(

        'click',

        () => openDialog('consent')

    );

    get('hoWithdrawButton').addEventListener(

        'click',

        () => openDialog('withdraw')

    );

    get('hoConfirmButton').addEventListener(

        'click',

        () => openDialog('confirm')

    );

    get('hoRefreshButton').addEventListener(

        'click',

        async function () {

            if (busy) return;

            setBusy(true);

            await loadData();

            setBusy(false);

        }

    );

    get('hoDialogCancel').addEventListener(

        'click',

        function () {

            if (!busy) get('hoDialog').close();

        }

    );

    get('hoDialog').addEventListener(

        'cancel',

        function (event) {

            if (busy) event.preventDefault();

        }

    );


    // ==========================================
    // 11. KHỞI TẠO
    // ==========================================

    initializeIcons();

    await loadData();

};