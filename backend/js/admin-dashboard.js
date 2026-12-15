window.initAdminDashboardPage = async function (root, signal) {

    // ==========================================
    // 1. KHỞI TẠO
    // ==========================================

    if (!root) return;

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/admin-dashboard.php';

    const ADMIN_URL =
        BASE_URL + 'admin/dashboard.php';

    const get = function (id) {

        return root.querySelector('#' + id);

    };

    const numberFormat = new Intl.NumberFormat('vi-VN');


    // ==========================================
    // 2. ĐỊNH DẠNG DỮ LIỆU
    // ==========================================

    function formatNumber(value) {

        return numberFormat.format(Number(value) || 0);

    }


    function percentage(value, total) {

        if (!total) return '0%';

        return (

            (Number(value) / Number(total)) * 100

        ).toLocaleString('vi-VN', {

            maximumFractionDigits: 1

        }) + '%';

    }
    function validateDashboardData(data) {

    const stats = data.statistics;

    const requiredKeys = [

        'total',
        'pending',
        'searching',
        'finding_owner',
        'returned',
        'rejected',
        'processing'

    ];

    if (
        !stats ||
        typeof stats !== 'object' ||
        Array.isArray(stats) ||
        !requiredKeys.every(function (key) {

            return Number.isSafeInteger(stats[key])
                && stats[key] >= 0;

        })
    ) {

        throw new Error(
            'Dữ liệu thống kê không hợp lệ.'
        );

    }

    const processing =

        stats.pending
        + stats.searching
        + stats.finding_owner;

    if (
        stats.processing !== processing ||
        stats.total !== (
            stats.returned
            + stats.processing
            + stats.rejected
        )
    ) {

        throw new Error(
            'Số liệu thống kê không nhất quán.'
        );

    }

    if (
        !Array.isArray(data.categories) ||
        !data.categories.every(function (item) {

            return item
                && typeof item.name === 'string'
                && Number.isSafeInteger(item.total)
                && item.total >= 0;

        })
    ) {

        throw new Error(
            'Dữ liệu danh mục không hợp lệ.'
        );

    }

    if (
        !Array.isArray(data.priority) ||
        !data.priority.every(function (item) {

            return item
                && Number.isSafeInteger(item.id)
                && item.id > 0
                && ['post', 'request'].includes(item.kind)
                && typeof item.title === 'string'
                && typeof item.subtitle === 'string';

        })
    ) {

        throw new Error(
            'Dữ liệu công việc ưu tiên không hợp lệ.'
        );

    }

}


    // ==========================================
    // 3. HIỂN THỊ THỐNG KÊ TỔNG QUAN
    // SR-7.1
    // ==========================================

    function renderStatistics(stats) {

        get('adTotal').textContent =
            formatNumber(stats.total);

        get('adReturned').textContent =
            formatNumber(stats.returned);

        get('adProcessing').textContent =
            formatNumber(stats.processing);

        get('adRejected').textContent =
            formatNumber(stats.rejected);

        get('adReturnedNote').textContent =

            percentage(stats.returned, stats.total)

            + ' tổng số tin đăng';

        get('adProcessingNote').textContent =

            formatNumber(stats.pending) + ' chờ duyệt · '

            + formatNumber(stats.searching + stats.finding_owner)

            + ' đang tìm kiếm hoặc tìm chủ';

        get('adRejectedNote').textContent =

            percentage(stats.rejected, stats.total)

            + ' tổng số tin đăng';

        get('adPendingCount').textContent =

            formatNumber(stats.pending)

            + ' tin chờ duyệt';

    }


    // ==========================================
    // 4. BIỂU ĐỒ CỘT THEO LOẠI ĐỒ VẬT
    // SR-7.2
    // ==========================================

    function renderCategoryChart(categories) {

        const container = get('adCategoryChart');

        container.replaceChildren();

        const max = Math.max(

            1,

            ...categories.map(function (item) {

                return Number(item.total);

            })

        );

        categories.forEach(function (item) {

            const column = document.createElement('div');

            column.className = 'ad-chart-column';

            const track = document.createElement('div');

            track.className = 'ad-column-track';

            const bar = document.createElement('div');

            bar.className = 'ad-column-bar';

            const total = Number(item.total) || 0;

            bar.style.height = (total / max * 100) + '%';

            const value = document.createElement('span');

            value.className = 'ad-column-value';

            value.textContent = formatNumber(total);

            const label = document.createElement('span');

            label.className = 'ad-column-label';

            label.textContent = item.name;

            bar.appendChild(value);

            track.appendChild(bar);

            column.append(track, label);

            container.appendChild(column);

        });

    }


    // ==========================================
    // 5. BIỂU ĐỒ TRÒN THEO TRẠNG THÁI
    // SR-7.3
    // ==========================================

    function renderStatusChart(stats) {

        const items = [

            {
                name: 'Đang tìm chủ',
                total: stats.finding_owner,
                color: '#3478f6'
            },

            {
                name: 'Đã trả lại',
                total: stats.returned,
                color: '#10b981'
            },

            {
                name: 'Đang tìm kiếm',
                total: stats.searching,
                color: '#ef4444'
            },

            {
                name: 'Bị từ chối',
                total: stats.rejected,
                color: '#6b7280'
            }

        ];

        const total = items.reduce(function (sum, item) {

            return sum + Number(item.total);

        }, 0);

        const donut = get('adDonut');

        const legend = get('adLegend');

        legend.replaceChildren();

        let start = 0;

        const segments = [];

        items.forEach(function (item) {

            const count = Number(item.total);

            const end = start + (total ? count / total * 100 : 0);

            if (count > 0) {

                segments.push(

                    item.color + ' ' + start + '% ' + end + '%'

                );

            }

            start = end;

            const row = document.createElement('div');

            row.className = 'ad-legend-row';

            const dot = document.createElement('span');

            dot.className = 'ad-legend-dot';

            dot.style.backgroundColor = item.color;

            const label = document.createElement('span');

            label.textContent = item.name;

            const value = document.createElement('span');

            value.className = 'ad-legend-value';

            value.textContent =

                formatNumber(count)

                + ' · '

                + percentage(count, total);

            row.append(dot, label, value);

            legend.appendChild(row);

        });

        donut.style.background = total

            ? 'conic-gradient(' + segments.join(',') + ')'

            : '#e2e8f0';

        get('adDonutTotal').textContent = formatNumber(total);

        get('adChartNote').textContent =

            formatNumber(stats.pending)

            + ' tin chờ duyệt chưa tính vào vòng tròn. '

            + 'Tổng toàn bộ: '

            + formatNumber(stats.total)

            + ' tin.';

    }


    // ==========================================
    // 6. HIỂN THỊ CÔNG VIỆC CẦN ƯU TIÊN
    // ==========================================

    function renderPriority(items) {

        const container = get('adPriorityList');

        container.replaceChildren();

        if (!items.length) {

            const empty = document.createElement('div');

            empty.className = 'ad-empty';

            empty.textContent =
                'Hiện không có công việc cần ưu tiên xử lý.';

            container.appendChild(empty);

            return;

        }

        items.forEach(function (item) {

            const card = document.createElement('article');

            card.className = 'ad-priority-item';

            const badge = document.createElement('span');

            badge.className = item.kind === 'request'

                ? 'admin-status status-danger'

                : 'admin-status status-warning';

            badge.textContent = item.kind === 'request'

                ? 'Đang tranh chấp'

                : 'Chờ duyệt';

            const title = document.createElement('h3');

            title.textContent = item.title;

            const info = document.createElement('p');

            info.textContent = item.subtitle;

            const link = document.createElement('a');

            const page = item.kind === 'request'

                ? 'requests'

                : 'posts';

            link.href =

                ADMIN_URL

                + '?page=' + page

                + '&id=' + encodeURIComponent(item.id);

            link.dataset.adminPage = page;

            link.textContent = 'Mở hồ sơ →';

            card.append(badge, title, info, link);

            container.appendChild(card);

        });

    }


    // ==========================================
    // 7. LẤY DỮ LIỆU TỪ MYSQL
    // ==========================================

    let loading = false;


    async function loadDashboard() {

        if (loading || signal.aborted) return;

        loading = true;

        const refresh = get('adRefresh');

        refresh.disabled = true;

        get('adError').hidden = true;

        try {

            const response = await fetch(

                API_URL + '?action=statistics',

                {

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

            if (response.status === 403) {

                window.location.replace(

                    BASE_URL + 'backend/php/home.php'

                );

                return;

            }

            let data;

try {

    data = await response.json();

} catch (error) {

    if (
        signal.aborted ||
        error.name === 'AbortError'
    ) {

        return;

    }

    throw new Error(
        'Máy chủ trả về dữ liệu không hợp lệ. '
        + 'Vui lòng thử lại.'
    );

}

if (signal.aborted) return;

if (
    !data ||
    typeof data !== 'object' ||
    Array.isArray(data)
) {

    throw new Error(
        'Dữ liệu phản hồi không hợp lệ.'
    );

}

if (!response.ok || data.success !== true) {

    throw new Error(
        typeof data.message === 'string' && data.message
            ? data.message
            : 'Không thể tải thống kê.'
    );

}

validateDashboardData(data);

renderStatistics(data.statistics);

            renderCategoryChart(data.categories);

            renderStatusChart(data.statistics);

            renderPriority(data.priority);

            get('adUpdated').textContent =

                'Cập nhật lúc '

                + new Date().toLocaleString('vi-VN');

            get('adContent').hidden = false;

        } catch (error) {

    if (signal.aborted) return;

    const message = error instanceof TypeError

        ? 'Không thể kết nối máy chủ. '
            + 'Vui lòng kiểm tra kết nối và thử lại.'

        : error.message || 'Không thể tải thống kê.';

    const hasPreviousData =
        !get('adContent').hidden;

    get('adError').textContent =

        message

        + (
            hasPreviousData
                ? ' Đang hiển thị dữ liệu lần cập nhật trước.'
                : ''
        );

    get('adError').hidden = false;

} finally {

            loading = false;

            refresh.disabled = false;

        }

    }


    // ==========================================
    // 8. CẬP NHẬT DỮ LIỆU
    // ==========================================

    get('adRefresh').addEventListener('click', loadDashboard);

    await loadDashboard();

    // Tự cập nhật thống kê mỗi 30 giây khi đang mở trang.

    if (!signal.aborted) {

        const timer = window.setInterval(function () {

            if (!document.hidden) {

                loadDashboard();

            }

        }, 30000);

        signal.addEventListener('abort', function () {

            window.clearInterval(timer);

        }, { once: true });

    }

};