window.initAdminReportsPage = async function (root, signal) {

    if (!root) return;

    // ==========================================
    // 1. KHAI BÁO BIẾN
    // ==========================================

    const BASE_URL = '/timkiemdothatlac/';

    const API_URL =
        BASE_URL + 'backend/php/admin-reports.php';

    const get = id => root.querySelector('#' + id);

    let currentData = null;

    let requestVersion = 0;

    const numberFormat = new Intl.NumberFormat('vi-VN');

    const statusConfig = [

        {
            key: 'finding_owner',
            label: 'Đang tìm chủ',
            color: '#3b82f6'
        },

        {
            key: 'returned',
            label: 'Đã trả lại',
            color: '#10b981'
        },

        {
            key: 'searching',
            label: 'Đang tìm kiếm',
            color: '#f59e0b'
        },

        {
            key: 'rejected',
            label: 'Bị từ chối',
            color: '#ef4444'
        }

    ];

    // ==========================================
    // 2. HÀM HỖ TRỢ
    // ==========================================

    function formatNumber(value) {

        return numberFormat.format(Number(value) || 0);

    }

    function formatPercent(value) {

        return Number(value || 0).toLocaleString(

            'vi-VN',

            {
                maximumFractionDigits: 1
            }

        ) + '%';

    }

    function createElement(tag, className, text) {

        const node = document.createElement(tag);

        if (className) {

            node.className = className;

        }

        if (text !== undefined) {

            node.textContent = text;

        }

        return node;

    }

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }

    function showMessage(message, error = true) {

        const box = get('arMessage');

        box.textContent = message;

        box.className = error

            ? 'ar-message ar-error'

            : 'ar-message ar-success';

        box.hidden = false;

    }

    function clearMessage() {

        get('arMessage').hidden = true;

    }

    // ==========================================
    // 3. ĐỌC BỘ LỌC
    // ==========================================

    function readFilters() {

        return {

            from: get('arFrom').value,

            to: get('arTo').value,

            category_id: get('arCategory').value

        };

    }

    function validateFilters(filters) {

        if (

            filters.from &&

            filters.to &&

            filters.from > filters.to

        ) {

            showMessage(

                'Ngày bắt đầu không được lớn hơn ngày kết thúc.'

            );

            return false;

        }

        return true;

    }
    function validateReportData(data) {

    const isObject = value =>
        value !== null &&
        typeof value === 'object' &&
        !Array.isArray(value);

    const isCount = value =>
        Number.isSafeInteger(value) &&
        value >= 0;

    const isRate = (rate, count, total) => {

        const expected = total > 0
            ? count / total * 100
            : 0;

        return Number.isFinite(rate)
            && rate >= 0
            && rate <= 100
            && Math.abs(rate - expected) <= 0.005001;

    };

    const summary = data.summary;

    const statuses = data.statuses;

    const statusKeys = [
        'pending',
        'searching',
        'finding_owner',
        'returned',
        'rejected'
    ];

    const summaryKeys = [
        'total',
        'returned',
        'processing',
        'rejected',
        'pending'
    ];

    // 1. Kiểm tra cấu trúc dữ liệu

    if (
        !isObject(summary) ||
        !isObject(statuses) ||
        !summaryKeys.every(
            key => isCount(summary[key])
        ) ||
        !statusKeys.every(
            key => isCount(statuses[key])
        )
    ) {

        throw new Error(
            'Dữ liệu thống kê không hợp lệ.'
        );

    }

    // 2. Kiểm tra tổng số tin

    const total = statusKeys.reduce(
        (sum, key) => sum + statuses[key],
        0
    );

    const processing =
        statuses.pending +
        statuses.searching +
        statuses.finding_owner;

    if (
        summary.total !== total ||
        summary.processing !== processing ||
        summary.returned !== statuses.returned ||
        summary.rejected !== statuses.rejected ||
        summary.pending !== statuses.pending
    ) {

        throw new Error(
            'Số liệu báo cáo không nhất quán.'
        );

    }

    // 3. Kiểm tra tỷ lệ tìm lại đồ

    if (!isRate(
        summary.return_rate,
        summary.returned,
        summary.total
    )) {

        throw new Error(
            'Tỷ lệ tìm lại đồ không hợp lệ.'
        );

    }

    // 4. Kiểm tra biểu đồ theo danh mục

    if (
        !Array.isArray(data.category_chart) ||
        data.category_chart.length !== 5 ||
        !data.category_chart.every(item =>

            isObject(item) &&
            typeof item.label === 'string' &&
            isCount(item.count) &&
            isCount(item.returned) &&
            isCount(item.processing) &&
            isCount(item.rejected) &&

            item.count === (
                item.returned +
                item.processing +
                item.rejected
            ) &&

            isRate(
                item.return_rate,
                item.returned,
                item.count
            )

        )
    ) {

        throw new Error(
            'Dữ liệu biểu đồ danh mục không hợp lệ.'
        );

    }

    // 5. Đối chiếu biểu đồ với thống kê tổng quan

    const groupFields = [
        ['count', 'total'],
        ['returned', 'returned'],
        ['processing', 'processing'],
        ['rejected', 'rejected']
    ];

    if (!groupFields.every(([groupKey, summaryKey]) =>

        data.category_chart.reduce(
            (sum, item) => sum + item[groupKey],
            0
        ) === summary[summaryKey]

    )) {

        throw new Error(
            'Số liệu danh mục không khớp tổng quan.'
        );

    }

    // 6. Kiểm tra danh sách bộ lọc

    if (
        !Array.isArray(data.categories) ||
        !data.categories.every(category =>

            isObject(category) &&
            Number.isSafeInteger(Number(category.id)) &&
            Number(category.id) > 0 &&
            typeof category.name === 'string' &&
            ['active', 'inactive'].includes(
                category.status
            )

        )
    ) {

        throw new Error(
            'Danh sách danh mục không hợp lệ.'
        );

    }

    // 7. Kiểm tra phạm vi báo cáo

    if (
        !isObject(data.filters) ||
        typeof data.filters.from !== 'string' ||
        typeof data.filters.to !== 'string' ||
        typeof data.filters.category_name !== 'string' ||
        typeof data.updated_at !== 'string'
    ) {

        throw new Error(
            'Thông tin báo cáo không hợp lệ.'
        );

    }

}

    // ==========================================
    // 4. HIỂN THỊ DANH MỤC TRONG BỘ LỌC
    // ==========================================

    function renderCategoryOptions(categories) {

        const select = get('arCategory');

        const selected = select.value;

        select.replaceChildren();

        const all = document.createElement('option');

        all.value = '';

        all.textContent = 'Tất cả loại đồ vật';

        select.appendChild(all);

        categories.forEach(category => {

            const option = document.createElement('option');

            option.value = String(category.id);

            option.textContent = category.name;

            if (category.status === 'inactive') {

                option.textContent += ' (Ngừng sử dụng)';

            }

            select.appendChild(option);

        });

        select.value = selected;

    }

    // ==========================================
    // 5. HIỂN THỊ CÁC CHỈ SỐ THỐNG KÊ
    // ==========================================

    function renderStatistics(summary) {

        get('arTotal').textContent =

            formatNumber(summary.total);

        get('arReturned').textContent =

            formatNumber(summary.returned);

        get('arProcessing').textContent =

            formatNumber(summary.processing);

        get('arRejected').textContent =

            formatNumber(summary.rejected);

        get('arReturnRate').textContent =

            formatPercent(summary.return_rate);

        get('arPendingCount').textContent =

            formatNumber(summary.pending);

        get('arRateProgress').style.width =

            Math.max(

                0,

                Math.min(100, summary.return_rate)

            ) + '%';

        get('arRateDescription').textContent =

            formatNumber(summary.returned)

            + ' / '

            + formatNumber(summary.total)

            + ' tin đăng đã được trao trả thành công.';

    }

    // ==========================================
    // 6. BIỂU ĐỒ CỘT THEO LOẠI ĐỒ VẬT
    // ==========================================

    function renderCategoryChart(items) {

        const container = get('arCategoryChart');

        const axis = get('arChartAxis');

        container.replaceChildren();

        axis.replaceChildren();

        const maxValue = Math.max(

            0,

            ...items.map(item => Number(item.count))

        );

        // Chia trục tung thành 4 khoảng.
        // Luôn bảo đảm biểu đồ có giá trị trục hợp lệ.

        const step = Math.max(

            1,

            Math.ceil(maxValue / 4)

        );

        const maxAxis = step * 4;

        for (let index = 4; index >= 0; index--) {

            axis.appendChild(

                createElement(

                    'span',

                    'ar-axis-label',

                    formatNumber(index * step)

                )

            );

        }

        items.forEach(item => {

            const column = createElement(

                'div',

                'ar-chart-column'

            );

            const track = createElement(

                'div',

                'ar-bar-track'

            );

            const count = Number(item.count) || 0;

            const bar = createElement(

                'div',

                'ar-bar'

            );

            bar.style.height =

                (count / maxAxis * 100) + '%';

            const value = createElement(

                'span',

                'ar-bar-value',

                formatNumber(count)

            );

            bar.title = item.label + ': ' + count + ' tin';

            bar.appendChild(value);

            track.appendChild(bar);

            const label = createElement(

                'span',

                'ar-bar-label',

                item.label

            );

            column.append(track, label);

            container.appendChild(column);

        });

        get('arCategoryEmpty').hidden =

            maxValue !== 0;

    }

    // ==========================================
    // 7. BIỂU ĐỒ TRÒN THEO TRẠNG THÁI
    // ==========================================

    function renderStatusChart(statuses) {

        const donut = get('arDonut');

        const legend = get('arLegend');

        legend.replaceChildren();

        const total = statusConfig.reduce(

            (sum, item) =>

                sum + Number(statuses[item.key] || 0),

            0

        );

        get('arDonutTotal').textContent =

            formatNumber(total);

        let currentPosition = 0;

        const segments = [];

        statusConfig.forEach(item => {

            const count = Number(

                statuses[item.key] || 0

            );

            const percent = total > 0

                ? count / total * 100

                : 0;

            const start = currentPosition;

            currentPosition += percent;

            if (count > 0) {

                segments.push(

                    `${item.color} ${start}% ${currentPosition}%`

                );

            }

            // Tạo từng dòng chú thích biểu đồ

            const row = createElement(

                'div',

                'ar-legend-row'

            );

            const dot = createElement(

                'span',

                'ar-legend-dot'

            );

            dot.style.backgroundColor = item.color;

            const label = createElement(

                'span',

                'ar-legend-label',

                item.label

            );

            const value = createElement(

                'strong',

                'ar-legend-value',

                formatNumber(count)

            );

            const percentage = createElement(

                'span',

                'ar-legend-percent',

                formatPercent(percent)

            );

            row.append(

                dot,

                label,

                value,

                percentage

            );

            legend.appendChild(row);

        });

        // Trường hợp database chưa có dữ liệu

        donut.style.background = total > 0

            ? 'conic-gradient(' + segments.join(',') + ')'

            : '#e2e8f0';

    }

    // ==========================================
    // 8. HIỂN THỊ BẢNG THỐNG KÊ CHI TIẾT
    // ==========================================

    function renderTable(items) {

        const tbody = get('arTableBody');

        tbody.replaceChildren();

        items.forEach((item, index) => {

            const tr = document.createElement('tr');

            const values = [

                index + 1,

                item.label,

                formatNumber(item.count),

                formatNumber(item.returned),

                formatNumber(item.processing),

                formatNumber(item.rejected),

                formatPercent(item.return_rate)

            ];

            values.forEach((value, cellIndex) => {

                const td = createElement(

                    'td',

                    cellIndex === 1

                        ? 'ar-category-name'

                        : '',

                    value

                );

                tr.appendChild(td);

            });

            tbody.appendChild(tr);

        });

    }

    // ==========================================
    // 9. HIỂN THỊ PHẠM VI BÁO CÁO
    // ==========================================

    function renderScope(data) {

        const filters = data.filters;

        const formatDate = value => {

            if (!value) return '';

            return value.split('-').reverse().join('/');

        };

        let period = 'Toàn bộ thời gian';

        if (filters.from && filters.to) {

            period =

                formatDate(filters.from)

                + ' – '

                + formatDate(filters.to);

        } else if (filters.from) {

            period = 'Từ ' + formatDate(filters.from);

        } else if (filters.to) {

            period = 'Đến ' + formatDate(filters.to);

        }

        get('arReportPeriod').textContent = period;

        get('arUpdatedAt').textContent =

            'Cập nhật: ' + data.updated_at;

    }

    // ==========================================
    // 10. TẢI BÁO CÁO TỪ BACKEND
    // ==========================================

    async function loadReport() {

        const filters = readFilters();

        if (!validateFilters(filters)) return;

        const version = ++requestVersion;

        clearMessage();

        currentData = null;

        get('arLoading').hidden = false;

        get('arContent').hidden = true;

        get('arExport').disabled = true;

        get('arApply').disabled = true;

        try {

            const params = new URLSearchParams(filters);

            const response = await fetch(

                API_URL + '?' + params.toString(),

                {

                    method: 'GET',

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

            let data;

try {

    data = await response.json();

} catch (error) {

    if (
        signal.aborted ||
        version !== requestVersion ||
        error.name === 'AbortError'
    ) {

        return;

    }

    throw new Error(
        'Máy chủ trả về dữ liệu không hợp lệ. '
        + 'Vui lòng thử lại.'
    );

}

// Không hiển thị dữ liệu của yêu cầu cũ.

if (
    signal.aborted ||
    version !== requestVersion
) {

    return;

}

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

        typeof data.message === 'string' &&
        data.message

            ? data.message

            : 'Không thể tải báo cáo.'

    );

}

// Kiểm tra toàn bộ dữ liệu trước khi hiển thị.

validateReportData(data);

currentData = data;

            renderCategoryOptions(data.categories);

            renderStatistics(data.summary);

            renderCategoryChart(data.category_chart);

            renderStatusChart(data.statuses);

            renderTable(data.category_chart);

            renderScope(data);

            get('arContent').hidden = false;

            get('arExport').disabled = false;

            initializeIcons();

        } catch (error) {

            if (

                !signal.aborted &&

                version === requestVersion

            ) {

               showMessage(

    error instanceof TypeError

        ? 'Không thể tải báo cáo. '
            + 'Vui lòng kiểm tra kết nối và thử lại.'

        : error.message || 'Không thể tải báo cáo.'

);

            }

        } finally {

            if (version === requestVersion) {

                get('arLoading').hidden = true;

                get('arApply').disabled = false;

            }

        }

    }

    // ==========================================
    // 11. XUẤT BÁO CÁO CSV
    // ==========================================

    function escapeCsv(value) {

        let text = String(value ?? '');

        // Ngăn dữ liệu bị hiểu là công thức Excel.

        if (/^[\s]*[=+\-@]/.test(text)) {

            text = "'" + text;

        }

        return '"' + text.replace(/"/g, '""') + '"';

    }

    function exportCsv() {

        if (!currentData) return;

        const data = currentData;

        const summary = data.summary;

        const rows = [

            ['BÁO CÁO & THỐNG KÊ'],

            ['Campus Lost & Found - QNU'],

            ['Ngày xuất báo cáo', data.updated_at],

            ['Từ ngày', data.filters.from || 'Không giới hạn'],

            ['Đến ngày', data.filters.to || 'Không giới hạn'],

            ['Loại đồ vật', data.filters.category_name],

            [],

            ['THỐNG KÊ TỔNG QUAN'],

            ['Chỉ số', 'Giá trị'],

            ['Tổng số tin đăng', summary.total],

            ['Số tin đã tìm lại', summary.returned],

            ['Số tin đang xử lý', summary.processing],

            ['Số tin bị từ chối', summary.rejected],

            ['Tỷ lệ tìm lại (%)', summary.return_rate],

            [],

            ['THỐNG KÊ THEO LOẠI ĐỒ VẬT'],

            [

                'Loại đồ vật',

                'Tổng số tin',

                'Đã trả lại',

                'Đang xử lý',

                'Bị từ chối',

                'Tỷ lệ tìm lại (%)'

            ]

        ];

        data.category_chart.forEach(item => {

            rows.push([

                item.label,

                item.count,

                item.returned,

                item.processing,

                item.rejected,

                item.return_rate

            ]);

        });

        rows.push(

            [],

            ['THỐNG KÊ THEO TRẠNG THÁI'],

            ['Trạng thái', 'Số lượng', 'Tỷ lệ (%)']

        );

        const statusTotal = statusConfig.reduce(

            (sum, item) =>

                sum + Number(data.statuses[item.key] || 0),

            0

        );

        statusConfig.forEach(item => {

            const count = Number(

                data.statuses[item.key] || 0

            );

            const percent = statusTotal > 0

                ? (count / statusTotal * 100).toFixed(2)

                : '0';

            rows.push([

                item.label,

                count,

                percent

            ]);

        });

        rows.push(

            [],

            [

                'Ghi chú',

                'Biểu đồ trạng thái không bao gồm tin Chờ duyệt.'

            ],

            [

                'Số tin Chờ duyệt',

                summary.pending

            ]

        );

        // BOM UTF-8 giúp Excel đọc tiếng Việt.

        const csv = '\uFEFF' + rows.map(row =>

            row.map(escapeCsv).join(',')

        ).join('\r\n');

        const blob = new Blob(

            [csv],

            {

                type: 'text/csv;charset=utf-8;'

            }

        );

        const url = URL.createObjectURL(blob);

        const link = document.createElement('a');

        link.href = url;

        link.download =

            'bao-cao-campus-lost-found-'

            + new Date().toISOString().slice(0, 10)

            + '.csv';

        document.body.appendChild(link);

        link.click();

        link.remove();

        setTimeout(() => {

            URL.revokeObjectURL(url);

        }, 1000);

        showMessage(

            'Đã tạo báo cáo CSV theo dữ liệu đang hiển thị.',

            false

        );

    }

    // ==========================================
    // 12. SỰ KIỆN BỘ LỌC
    // ==========================================

    get('arFilterForm').addEventListener(

        'submit',

        event => {

            event.preventDefault();

            loadReport();

        }

    );

    get('arReset').addEventListener('click', () => {

        get('arFrom').value = '';

        get('arTo').value = '';

        get('arCategory').value = '';

        loadReport();

    });

    // Khi bộ lọc thay đổi, yêu cầu áp dụng lại
    // trước khi xuất CSV để tránh xuất nhầm dữ liệu.

    get('arFilterForm').addEventListener('change', () => {

        requestVersion++;

        currentData = null;

        get('arExport').disabled = true;

        get('arApply').disabled = false;

        get('arLoading').hidden = true;

        get('arContent').hidden = true;

        showMessage(

            'Nhấn Áp dụng để cập nhật báo cáo theo bộ lọc mới.',

            false

        );

    });

    get('arExport').addEventListener(

        'click',

        exportCsv

    );

    // ==========================================
    // 13. KHỞI TẠO TRANG
    // ==========================================

    await loadReport();

};