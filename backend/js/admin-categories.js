window.initAdminCategoriesPage = async function (root, signal) {

    if (!root) return;

    // ==========================================
    // 1. KHAI BÁO BIẾN
    // ==========================================

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/admin-categories.php';

    const get = id => root.querySelector('#' + id);

    let csrfToken = '';
    let categories = [];
    let originalSettings = {};
    let currentPage = 1;
    let currentFilter = 'all';
    let editingId = null;
    let busy = false;

    const perPage = 6;

    // ==========================================
    // 2. HÀM HỖ TRỢ
    // ==========================================

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }

    function element(tag, className, text) {

        const node = document.createElement(tag);

        if (className) {

            node.className = className;

        }

        if (text !== undefined) {

            node.textContent = text;

        }

        return node;

    }

    function notify(message, error = false) {

        const box = get('acMessage');

        box.textContent = message;

        box.className = error
            ? 'ac-message ac-error'
            : 'ac-message ac-success';

        box.hidden = false;

    }

    // ==========================================
    // 3. GIAO TIẾP VỚI BACKEND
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

            throw new Error(
                'Phiên đăng nhập đã hết hạn.'
            );

        }

        const data = await response.json();

        if (!response.ok || !data.success) {

            throw new Error(
                data.message || 'Không thể xử lý dữ liệu.'
            );

        }

        return data;

    }

    async function submit(action, values) {

        const body = new FormData();

        body.append('action', action);

        body.append('csrf_token', csrfToken);

        Object.entries(values).forEach(([key, value]) => {

            body.append(key, value);

        });

        return request({

            method: 'POST',

            body: body

        });

    }

    // ==========================================
    // 4. CHUYỂN ĐỔI TAB
    // ==========================================

    function switchTab(tab) {

        get('acCategoriesPanel').hidden =
            tab !== 'categories';

        get('acSettingsPanel').hidden =
            tab !== 'settings';

        root.querySelectorAll('[data-ac-tab]')
            .forEach(button => {

                const active =
                    button.dataset.acTab === tab;

                button.classList.toggle(
                    'active',
                    active
                );

                button.setAttribute(
                    'aria-selected',
                    String(active)
                );

            });

    }

    root.querySelectorAll('[data-ac-tab]')
        .forEach(button => {

            button.addEventListener('click', () => {

                switchTab(button.dataset.acTab);

            });

        });

    // ==========================================
    // 5. THỐNG KÊ DANH MỤC
    // ==========================================

    function renderStatistics() {

        get('acTotal').textContent =
            categories.length;

        get('acActive').textContent =
            categories.filter(
                item => item.status === 'active'
            ).length;

        get('acInactive').textContent =
            categories.filter(
                item => item.status === 'inactive'
            ).length;

    }

    // ==========================================
    // 6. TÌM KIẾM VÀ LỌC DANH MỤC
    // ==========================================

    function filteredCategories() {

        const keyword = get('acKeyword')
            .value.trim().toLocaleLowerCase('vi');

        return categories.filter(item => {

            const matchKeyword =
                item.name.toLocaleLowerCase('vi')
                    .includes(keyword);

            const matchStatus =
                currentFilter === 'all' ||
                item.status === currentFilter;

            return matchKeyword && matchStatus;

        });

    }

    // ==========================================
    // 7. HIỂN THỊ DANH SÁCH
    // ==========================================

    function renderCategories() {

        const items = filteredCategories();

        const totalPages = Math.max(
            1,
            Math.ceil(items.length / perPage)
        );

        currentPage = Math.min(
            currentPage,
            totalPages
        );

        const start = (currentPage - 1) * perPage;

        const visibleItems = items.slice(
            start,
            start + perPage
        );

        const tbody = get('acTableBody');

        tbody.replaceChildren();

        get('acEmpty').hidden =
            visibleItems.length > 0;

        visibleItems.forEach(item => {

            const tr = document.createElement('tr');

            // Mã danh mục

            const code = element(

                'td',

                'ac-code',

                'DM-' + String(item.id).padStart(2, '0')

            );

            // Tên danh mục

            const name = element(
                'td',
                'ac-category-name',
                item.name
            );

            // Số tin đăng thuộc danh mục

            const count = element(
                'td',
                '',
                item.post_count
            );

            // Trạng thái danh mục

            const statusCell =
                document.createElement('td');

            const active = item.status === 'active';

            statusCell.appendChild(

                element(

                    'span',

                    active
                        ? 'ac-status ac-status-active'
                        : 'ac-status ac-status-inactive',

                    active
                        ? 'Đang sử dụng'
                        : 'Ngừng sử dụng'

                )

            );

            // Các thao tác quản trị

            const actionCell =
                document.createElement('td');

            const actions = element(
                'div',
                'ac-row-actions'
            );

            const rename = element(
                'button',
                'ac-link',
                'Đổi tên'
            );

            rename.type = 'button';

            rename.addEventListener('click', () => {

                openCategoryDialog(item);

            });

            const toggle = element(

                'button',

                active
                    ? 'ac-link ac-danger'
                    : 'ac-link ac-green',

                active
                    ? 'Ngừng sử dụng'
                    : 'Khôi phục'

            );

            toggle.type = 'button';

            toggle.addEventListener('click', () => {

                changeCategoryStatus(item);

            });

            actions.append(rename, toggle);

            actionCell.appendChild(actions);

            tr.append(
                code,
                name,
                count,
                statusCell,
                actionCell
            );

            tbody.appendChild(tr);

        });

        get('acResultCount').textContent =

            `Hiển thị ${items.length ? start + 1 : 0}`
            + `–${Math.min(start + perPage, items.length)}`
            + ` / ${items.length} danh mục`;

        renderPagination(totalPages);

    }

    // ==========================================
    // 8. PHÂN TRANG
    // ==========================================

    function renderPagination(totalPages) {

        const container = get('acPagination');

        container.replaceChildren();

        function addButton(label, page, disabled) {

            const button = element(
                'button',
                'ac-page-button',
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

            button.addEventListener('click', () => {

                currentPage = page;

                renderCategories();

            });

            container.appendChild(button);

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

            addButton(String(page), page, false);

        }

        addButton(
            '›',
            currentPage + 1,
            currentPage === totalPages
        );

    }

    // ==========================================
    // 9. HỘP THOẠI THÊM / ĐỔI TÊN
    // ==========================================

    function openCategoryDialog(item = null) {

        if (busy) return;

        editingId = item ? item.id : null;

        get('acDialogTitle').textContent =

            item
                ? 'Đổi tên danh mục'
                : 'Thêm danh mục';

        get('acCategoryName').value =
            item ? item.name : '';

        get('acCategoryDescription').value =
            item ? item.description || '' : '';

        get('acDialogError').hidden = true;

        get('acCategoryDialog').showModal();

        get('acCategoryName').focus();

    }

    get('acAdd').addEventListener('click', () => {

        openCategoryDialog();

    });

    get('acCloseDialog').addEventListener('click', () => {

        if (!busy) {

            get('acCategoryDialog').close();

        }

    });

    get('acCancelCategory').addEventListener('click', () => {

        if (!busy) {

            get('acCategoryDialog').close();

        }

    });

    get('acCategoryDialog').addEventListener(
        'cancel',
        event => {

            if (busy) event.preventDefault();

        }
    );

    // ==========================================
    // 10. LƯU DANH MỤC
    // ==========================================

    get('acCategoryForm').addEventListener(
        'submit',
        async event => {

            event.preventDefault();

            if (busy) return;

            const name = get('acCategoryName')
                .value.trim();

            const description =
                get('acCategoryDescription').value.trim();

            const errorBox = get('acDialogError');

            errorBox.hidden = true;

            if (!name) {

                errorBox.textContent =
                    'Vui lòng nhập tên danh mục.';

                errorBox.hidden = false;

                return;

            }

            busy = true;

            get('acSaveCategory').disabled = true;

            try {

                const data = await submit(

                    editingId
                        ? 'update_category'
                        : 'create_category',

                    {

                        id: editingId || '',

                        name: name,

                        description: description

                    }

                );

                get('acCategoryDialog').close();

                await reloadCategories();

                notify(data.message);

            } catch (error) {

                if (!signal.aborted) {

                    errorBox.textContent = error.message;

                    errorBox.hidden = false;

                }

            } finally {

                busy = false;

                get('acSaveCategory').disabled = false;

            }

        }
    );

    // ==========================================
    // 11. NGỪNG SỬ DỤNG / KHÔI PHỤC
    // ==========================================

    async function changeCategoryStatus(item) {

        if (busy) return;

        const nextStatus =

            item.status === 'active'
                ? 'inactive'
                : 'active';

        const message = nextStatus === 'inactive'

            ? `Ngừng sử dụng danh mục "${item.name}"? `
              + 'Các tin đăng cũ vẫn được giữ nguyên.'

            : `Khôi phục danh mục "${item.name}"?`;

        if (!window.confirm(message)) return;

        busy = true;

        try {

            const data = await submit(

                'change_status',

                {

                    id: item.id,

                    status: nextStatus

                }

            );

            await reloadCategories();

            notify(data.message);

        } catch (error) {

            if (!signal.aborted) {

                notify(error.message, true);

            }

        } finally {

            busy = false;

        }

    }

    // ==========================================
    // 12. CẤU HÌNH HỆ THỐNG
    // ==========================================

    const settingFields = {

        site_name: 'acSiteName',

        university_name: 'acUniversityName',

        support_email: 'acSupportEmail',

        content_rules: 'acContentRules',

        max_post_images: 'acMaxImages',

        max_image_size_mb: 'acMaxSize',

        notification_enabled: 'acNotificationEnabled',

        notify_pending_post: 'acNotifyPending',

        notify_dispute: 'acNotifyDispute',

        notify_moderation: 'acNotifyModeration'

    };

    function readSettings() {

        const settings = {};

        Object.entries(settingFields)
            .forEach(([key, id]) => {

                const field = get(id);

                settings[key] = field.type === 'checkbox'

                    ? (field.checked ? '1' : '0')

                    : field.value.trim();

            });

        return settings;

    }

    function renderSettings(settings) {

        Object.entries(settingFields)
            .forEach(([key, id]) => {

                const field = get(id);

                const value = String(settings[key] ?? '');

                if (field.type === 'checkbox') {

                    field.checked = value === '1';

                } else {

                    field.value = value;

                }

            });

        originalSettings = readSettings();

        get('acUpdatedAt').textContent =

            settings.updated_at
                ? 'Cập nhật lần cuối: ' + settings.updated_at
                : 'Chưa có thay đổi';

        checkSettingsChanges();

    }

    function checkSettingsChanges() {

        const changed =

            JSON.stringify(readSettings()) !==
            JSON.stringify(originalSettings);

        get('acUnsaved').hidden = !changed;

        get('acSaveSettings').disabled =
            !changed || busy;

        get('acCancelSettings').disabled =
            !changed || busy;

    }

    get('acSettingsForm').addEventListener(
        'input',
        checkSettingsChanges
    );

    get('acSettingsForm').addEventListener(
        'change',
        checkSettingsChanges
    );

    // Hủy các thay đổi chưa lưu

    get('acCancelSettings').addEventListener(
        'click',
        () => {

            renderSettings({

                ...originalSettings,

                updated_at: get('acUpdatedAt')
                    .textContent
                    .replace('Cập nhật lần cuối: ', '')

            });

        }
    );

    // ==========================================
    // 13. LƯU CÀI ĐẶT
    // ==========================================

    get('acSettingsForm').addEventListener(
        'submit',
        async event => {

            event.preventDefault();

            if (busy) return;

            if (!window.confirm(
                'Lưu thay đổi cấu hình hệ thống?'
            )) return;

            busy = true;

            checkSettingsChanges();

            const settings = readSettings();

            const fields = get('acSettingsForm')
                .querySelectorAll('input, textarea');

            fields.forEach(field => {

                field.disabled = true;

            });

            try {

                const data = await submit(

                    'save_settings',

                    settings

                );

                renderSettings(data.settings);

                notify(data.message);

            } catch (error) {

                if (!signal.aborted) {

                    notify(error.message, true);

                }

            } finally {

                busy = false;

                fields.forEach(field => {

                    field.disabled = false;

                });

                get('acRequireApproval').disabled = true;

                checkSettingsChanges();

            }

        }
    );

    // ==========================================
    // 14. TẢI DỮ LIỆU
    // ==========================================

    async function reloadCategories() {

        const data = await request();

        if (signal.aborted) return;

        csrfToken = data.csrf_token;

        categories = data.categories;

        renderStatistics();

        renderCategories();

        // Không ghi đè các thay đổi cài đặt chưa lưu.

    }

    async function initialize() {

        try {

            const data = await request();

            if (signal.aborted) return;

            csrfToken = data.csrf_token;

            categories = data.categories;

            renderStatistics();

            renderCategories();

            renderSettings(data.settings);

            initializeIcons();

        } catch (error) {

            if (!signal.aborted) {

                notify(error.message, true);

            }

        } finally {

            get('acLoading').hidden = true;

        }

    }

    // ==========================================
    // 15. SỰ KIỆN TÌM KIẾM VÀ BỘ LỌC
    // ==========================================

    get('acKeyword').addEventListener('input', () => {

        currentPage = 1;

        renderCategories();

    });

    root.querySelectorAll('[data-ac-filter]')
        .forEach(button => {

            button.addEventListener('click', () => {

                currentFilter = button.dataset.acFilter;

                currentPage = 1;

                root.querySelectorAll('[data-ac-filter]')
                    .forEach(item => {

                        item.classList.toggle(

                            'active',

                            item.dataset.acFilter ===
                                currentFilter

                        );

                    });

                renderCategories();

            });

        });

    signal.addEventListener('abort', () => {

        if (get('acCategoryDialog').open) {

            get('acCategoryDialog').close();

        }

    }, { once: true });

    await initialize();

};