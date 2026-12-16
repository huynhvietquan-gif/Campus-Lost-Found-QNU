
// ==========================================
// 1. KHỞI TẠO TRANG CHỦ
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    const sidebar =
        document.getElementById("sidebar");

    const menuButton =
        document.getElementById("menuButton");

    const sidebarOverlay =
        document.getElementById("sidebarOverlay");

    const recentPosts =
        document.getElementById("recentPosts");

    const loadingState =
        document.getElementById("loadingState");

    const emptyState =
        document.getElementById("emptyState");

    const systemMessage =
        document.getElementById("systemMessage");

    const logoutDialog =
        document.getElementById("logoutDialog");

    const confirmLogout =
        document.getElementById("confirmLogout");

    let csrfToken = "";
    // ==========================================
    // KHAI BÁO VÙNG NỘI DUNG ĐỘNG
    // ==========================================

    const homeContent =
        document.getElementById("homeContent");

    const dynamicContent =
        document.getElementById("dynamicContent");

    const pageTitle =
        document.getElementById("pageTitle");

    const mainContent =
        document.getElementById("mainContent");

    let currentPage = null;

    let navigationVersion = 0;

    let navigationController = null;
    // Quản lý quá trình tải dữ liệu dashboard.

    let dashboardController = null;

    let dashboardVersion = 0;


    // ======================================
    // 2. KHỞI TẠO BIỂU TƯỢNG LUCIDE
    // ======================================

    function initializeIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }

    initializeIcons();


    // ======================================
    // 3. ĐÓNG / MỞ SIDEBAR
    // ======================================

    function openSidebar() {

        sidebar.classList.add("open");

        sidebarOverlay.classList.add("show");

        menuButton.setAttribute(
            "aria-expanded",
            "true"
        );

    }

    function closeSidebar() {

        sidebar.classList.remove("open");

        sidebarOverlay.classList.remove("show");

        menuButton.setAttribute(
            "aria-expanded",
            "false"
        );

    }

    menuButton.addEventListener("click", function () {

        if (sidebar.classList.contains("open")) {

            closeSidebar();

        } else {

            openSidebar();

        }

    });

    sidebarOverlay.addEventListener(
        "click",
        closeSidebar
    );

    window.addEventListener("resize", function () {

        if (window.innerWidth > 768) {

            closeSidebar();

        }

    });


    // ======================================
    // 4. HIỂN THỊ THÔNG BÁO LỖI
    // ======================================

    function showError(message) {

        systemMessage.textContent = message;

        systemMessage.hidden = false;

    }


    // ======================================
    // 5. CẬP NHẬT THÔNG TIN NGƯỜI DÙNG
    // ======================================

    function renderUser(user) {

        document.getElementById(
            "welcomeName"
        ).textContent = user.full_name;

        document.getElementById(
            "sidebarUserName"
        ).textContent = user.full_name;

        const avatar =
            document.getElementById("userAvatar");

        const names =
            user.full_name.trim().split(/\s+/);

        const initials = names
            .slice(-2)
            .map(name => Array.from(name)[0])
            .join("")
            .toUpperCase();

        avatar.textContent = initials || "SV";

if (
    typeof user.avatar === "string"
    && /^uploads\/avatars\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png)$/.test(user.avatar)
) {

    const image = document.createElement("img");

    image.alt = "Ảnh đại diện";

    image.src = "/timkiemdothatlac/" + user.avatar;

    image.addEventListener("error", function () {

        avatar.textContent = initials || "SV";

    }, {
        once: true
    });

    avatar.replaceChildren(image);
}


    }


    // ======================================
    // 6. HIỂN THỊ THỐNG KÊ CÁ NHÂN
    // ======================================

    function renderStatistics(statistics) {

        document.getElementById(
            "totalPosts"
        ).textContent = statistics.total_posts;

        document.getElementById(
            "totalRequests"
        ).textContent = statistics.total_requests;

        document.getElementById(
            "pendingPosts"
        ).textContent = statistics.pending_posts;

        document.getElementById(
            "returnedPosts"
        ).textContent = statistics.returned_posts;

    }


    // ======================================
    // 7. CẬP NHẬT SỐ THÔNG BÁO CHƯA ĐỌC
    // ======================================

    function renderNotifications(count) {

        const topBadge =
            document.getElementById(
                "notificationCount"
            );

        const sidebarBadge =
            document.getElementById(
                "sidebarNotificationCount"
            );

        const value = Number(count) || 0;

        const displayValue =
            value > 99 ? "99+" : String(value);

        topBadge.textContent = displayValue;

        sidebarBadge.textContent = displayValue;

        topBadge.hidden = value === 0;

        sidebarBadge.hidden = value === 0;

    }


    // ======================================
    // 8. ĐỊNH DẠNG NGÀY THÁNG
    // ======================================

    function formatDate(dateString) {

        if (!dateString) {

            return "Chưa cập nhật";

        }

        const datePart =
            dateString.substring(0, 10);

        const parts = datePart.split("-");

        if (parts.length !== 3) {

            return dateString;

        }

        return parts[2]
            + "/"
            + parts[1]
            + "/"
            + parts[0];

    }


    // ======================================
    // 9. CHUYỂN ĐỔI TRẠNG THÁI
    // ======================================

    function getStatus(status) {

        const statuses = {

            searching: {

                label: "Đang tìm",

                className: "status-searching"

            },

            finding_owner: {

                label: "Đang tìm chủ",

                className: "status-finding-owner"

            },

            returned: {

                label: "Đã tìm lại",

                className: "status-returned"

            }

        };

        return statuses[status] || {

            label: "Chưa xác định",

            className: ""

        };

    }


    // ======================================
    // 10. HÀM TẠO PHẦN TỬ HTML
    // ======================================

    function createElement(tag, className, text) {

        const element =
            document.createElement(tag);

        if (className) {

            element.className = className;

        }

        if (text !== undefined) {

            element.textContent = text;

        }

        return element;

    }


    // ======================================
    // 11. HÀM TẠO BIỂU TƯỢNG
    // ======================================

    function createIcon(name) {

        const icon =
            document.createElement("i");

        icon.setAttribute(
            "data-lucide",
            name
        );

        return icon;

    }


    // ======================================
    // 12. TẠO KHUNG ẢNH MẶC ĐỊNH
    // ======================================

    function createPlaceholder() {

        const placeholder = createElement(
            "div",
            "image-placeholder"
        );

        placeholder.appendChild(
            createIcon("image")
        );

        placeholder.appendChild(
            createElement(
                "span",
                "",
                "Ảnh đồ vật"
            )
        );

        return placeholder;

    }


    // ======================================
    // 13. KIỂM TRA ĐƯỜNG DẪN HÌNH ẢNH
    // ======================================

    function getSafeImageUrl(path) {

        if (
            typeof path !== "string"
            || path.trim() === ""
        ) {

            return null;

        }

        try {

            const projectRoot = new URL(
                "/timkiemdothatlac/",
                window.location.origin 
            );

            const url = new URL(
                path,
                projectRoot
            );

            const uploadRoot = new URL(
                "uploads/",
                projectRoot
            );

            if (
                url.origin !== window.location.origin
                || !url.pathname.startsWith(
                    uploadRoot.pathname
                )
            ) {

                return null;

            }

            return url.href;

        } catch (error) {

            return null;

        }

    }


    // ======================================
    // 14. TẠO THẺ BÀI ĐĂNG
    // ======================================

    function createPostCard(post) {

        // 14.1. Tạo khung liên kết

        const card = createElement(
            "a",
            "item-card"
        );

        card.href =
            "/timkiemdothatlac/backend/php/home.php?page=detail&id="
            + encodeURIComponent(post.id);


        // 14.2. Tạo khung hình ảnh

        const imageBox = createElement(
            "div",
            "item-image"
        );

        const imageUrl =
            getSafeImageUrl(post.image_path);

        if (imageUrl) {

            const image =
                document.createElement("img");

            image.src = imageUrl;

            image.alt = post.title;

            image.loading = "lazy";

            image.addEventListener(
                "error",
                function () {

                    imageBox.replaceChildren(
                        createPlaceholder()
                    );

                    initializeIcons();

                }
            );

            imageBox.appendChild(image);

        } else {

            imageBox.appendChild(
                createPlaceholder()
            );

        }


        // 14.3. Tạo tên và trạng thái

        const heading = createElement(
            "div",
            "item-heading"
        );

        const title = createElement(
            "h3",
            "item-title",
            post.title
        );

        const status = getStatus(post.status);

        const badge = createElement(
            "span",
            "status-badge " + status.className,
            status.label
        );

        heading.append(title, badge);


        // 14.4. Tạo thông tin địa điểm

        const location = createElement(
            "div",
            "item-location"
        );

        location.append(

            createIcon("map-pin"),

            createElement(
                "span",
                "",
                post.location
            )

        );


        // 14.5. Tạo thông tin thời gian

        const date = createElement(
            "div",
            "item-date"
        );

        date.append(

            createIcon("clock"),

            createElement(
                "span",
                "",
                formatDate(post.event_time)
            )

        );


        // 14.6. Ghép các thành phần

        card.append(
            imageBox,
            heading,
            location,
            date
        );

        return card;

    }


    // ======================================
    // 15. HIỂN THỊ DANH SÁCH BÀI ĐĂNG
    // ======================================

    function renderPosts(posts) {

        recentPosts.replaceChildren();

        if (!Array.isArray(posts) || posts.length === 0) {

            emptyState.hidden = false;

            return;

        }

        emptyState.hidden = true;

        posts.forEach(function (post) {

            const card =
                createPostCard(post);

            recentPosts.appendChild(card);

        });

        initializeIcons();

    }


    // ======================================
// 16. LẤY DỮ LIỆU TRANG CHỦ TỪ PHP
// ======================================

async function loadDashboard() {

    // Hủy yêu cầu tải dashboard trước đó.

    if (dashboardController) {

        dashboardController.abort();

    }

    const controller = new AbortController();

    dashboardController = controller;

    const version = ++dashboardVersion;

    loadingState.hidden = false;

    systemMessage.hidden = true;

    try {

        const response = await fetch(

            "/timkiemdothatlac/backend/php/home.php?action=dashboard",

            {

                method: "GET",

                credentials: "same-origin",

                cache: "no-store",

                signal: controller.signal

            }

        );

        // Bỏ qua phản hồi của yêu cầu cũ.

        if (
            controller.signal.aborted
            || version !== dashboardVersion
        ) {

            return;

        }

        // Kiểm tra phiên đăng nhập.

        if (response.status === 401) {

            window.location.replace(

                "/timkiemdothatlac/frontend/html/login.html"

            );

            return;

        }

        // Kiểm tra dữ liệu JSON.

        let result;

        try {

            result = await response.json();

        } catch (error) {

            if (controller.signal.aborted) {

                return;

            }

            throw new Error(

                "Phản hồi máy chủ không hợp lệ."

            );

        }

        if (
            controller.signal.aborted
            || version !== dashboardVersion
        ) {

            return;

        }

        // Chuyển hướng tài khoản Admin.

        if (
            response.status === 403
            && result.redirect
        ) {

            window.location.replace(

                result.redirect

            );

            return;

        }

        // Kiểm tra kết quả từ API.

        if (!response.ok || !result.success) {

            throw new Error(

                result.message

                || "Không thể tải dữ liệu."

            );

        }

        // Kiểm tra cấu trúc dữ liệu.

        if (

            !result.user

            || !result.statistics

            || !Array.isArray(result.recent_posts)

            || typeof result.csrf_token !== "string"

        ) {

            throw new Error(

                "Dữ liệu trang chủ không hợp lệ."

            );

        }

        // Cập nhật token CSRF.

        csrfToken = result.csrf_token;

        // Cập nhật thông tin người dùng.

        renderUser(result.user);

        // Cập nhật thống kê cá nhân.

        renderStatistics(result.statistics);

        // Cập nhật thông báo chưa đọc.

        renderNotifications(

            result.unread_notifications

        );

        // Cập nhật bài đăng gần đây.

        renderPosts(result.recent_posts);

    } catch (error) {

        // Không hiển thị lỗi khi chủ động hủy request.

        if (

            controller.signal.aborted

            || version !== dashboardVersion

            || error.name === "AbortError"

        ) {

            return;

        }

        console.error(error);

        showError(

            "Không thể tải dữ liệu trang chủ. "

            + "Vui lòng tải lại trang."

        );

    } finally {

        // Chỉ yêu cầu mới nhất được thay đổi
        // trạng thái tải dữ liệu.

        if (version === dashboardVersion) {

            loadingState.hidden = true;

            dashboardController = null;

        }

    }

}


    // ======================================
    // 17. XỬ LÝ TÌM KIẾM NHANH
    // ======================================

    const searchForm =
        document.querySelector(".quick-search");

    const searchInput =
        document.getElementById(
            "quickSearchInput"
        );
        searchInput.maxLength = 200;

searchInput.addEventListener(

    "input",

    function () {

        searchInput.setCustomValidity("");

    }

);

    searchForm.addEventListener(

    "submit",

    function (event) {

        event.preventDefault();

        const keyword = searchInput.value

    .trim()

    .replace(/\s+/gu, " ");

searchInput.setCustomValidity("");

// Kiểm tra từ khóa rỗng.

if (keyword === "") {

    searchInput.setCustomValidity(

        "Vui lòng nhập từ khóa tìm kiếm."

    );

    searchInput.reportValidity();

    searchInput.focus();

    return;

}

// Kiểm tra độ dài từ khóa.

if (Array.from(keyword).length > 200) {

    searchInput.setCustomValidity(

        "Từ khóa tìm kiếm không được vượt quá 200 ký tự."

    );

    searchInput.reportValidity();

    return;

}

searchInput.value = keyword;

        const url = new URL(

            pages.search.url,

            window.location.origin

        );

        url.searchParams.set(

            "keyword",

            keyword

        );

        window.history.pushState(

            { page: "search" },

            "",

            url.href

        );

        navigateTo(

            "search",

            false,

            true

        );

    }

);


    // ======================================
    // 18. MỞ HỘP THOẠI ĐĂNG XUẤT
    // ======================================

    document.getElementById(
        "logoutButton"
    ).addEventListener("click", function () {

        logoutDialog.showModal();

    });

    document.getElementById(
        "cancelLogout"
    ).addEventListener("click", function () {

        logoutDialog.close();

    });


    // ======================================
// 19. THỰC HIỆN ĐĂNG XUẤT
// ======================================

confirmLogout.addEventListener("click", async function () {

    confirmLogout.disabled = true;
    confirmLogout.textContent = "Đang xử lý...";

    try {

        const formData = new FormData();

        formData.append("csrf_token", csrfToken);

        const response = await fetch("/timkiemdothatlac/backend/php/logout.php", {
            method: "POST",
            body: formData,
            credentials: "same-origin",
            cache: "no-store"
        });

        const result = await response.json();

        if (!response.ok || !result.success) {

            throw new Error(
                result.message || "Đăng xuất thất bại"
            );

        }

        // Chuyển về trang đăng nhập
        window.location.replace(
            "/timkiemdothatlac/frontend/html/login.html"
        );

    } catch (error) {

        console.error("Lỗi đăng xuất:", error);

        logoutDialog.close();

        alert(error.message);

    } finally {

        confirmLogout.disabled = false;
        confirmLogout.textContent = "Đăng xuất";

    }

});



// ======================================
// 20. DANH SÁCH TRANG NỘI DUNG ĐỘNG
// ======================================


const pages = {

    home: {
        title: "Trang chủ",
        url: "/timkiemdothatlac/backend/php/home.php"
    },

    post: {
        title: "Đăng tin",
        url: "/timkiemdothatlac/backend/php/home.php?page=post",
        file: "/timkiemdothatlac/frontend/html/post.html"
    },

    search: {
        title: "Tìm kiếm",
        url: "/timkiemdothatlac/backend/php/home.php?page=search",
        file: "/timkiemdothatlac/frontend/html/search.html"
    },

    detail: {
        title: "Chi tiết bài đăng",
        url: "/timkiemdothatlac/backend/php/home.php?page=detail",
        file: "/timkiemdothatlac/frontend/html/detail.html"
    },
    "request-create": {
    title: "Tạo yêu cầu",
    url: "/timkiemdothatlac/backend/php/home.php?page=request-create",
    file: "/timkiemdothatlac/frontend/html/request-create.html"
},
requests: {
    title: "Yêu cầu của tôi",
    url: "/timkiemdothatlac/backend/php/home.php?page=requests",
    file: "/timkiemdothatlac/frontend/html/requests.html"
},
"request-detail": {
    title: "Chi tiết yêu cầu của tôi",
    url: "/timkiemdothatlac/backend/php/home.php?page=request-detail",
    file: "/timkiemdothatlac/frontend/html/request-detail.html"
},
"my-posts": {

    title: "Tin của tôi",

    url: "/timkiemdothatlac/backend/php/home.php?page=my-posts",

    file: "/timkiemdothatlac/frontend/html/my-posts.html"

},
"post-edit": {

    title: "Chỉnh sửa bài đăng",

    url: "/timkiemdothatlac/backend/php/home.php?page=post-edit",

    file: "/timkiemdothatlac/frontend/html/post-edit.html"

},
"request-process": {

    title: "Xử lý yêu cầu",

    url: "/timkiemdothatlac/backend/php/home.php?page=request-process",

    file: "/timkiemdothatlac/frontend/html/request-process.html"

},
handover: {

    title: "Xác nhận trao trả đồ vật",

    url: "/timkiemdothatlac/backend/php/home.php?page=handover",

    file: "/timkiemdothatlac/frontend/html/handover.html"

},
    profile: {
        title: "Hồ sơ",
        url: "/timkiemdothatlac/backend/php/home.php?page=profile",
        file: "/timkiemdothatlac/frontend/html/profile.html"
    },

    notifications: {
        title: "Thông báo",
        url: "/timkiemdothatlac/backend/php/home.php?page=notifications",
        file: "/timkiemdothatlac/frontend/html/notifications.html"
    }

};


// ======================================
// 21. CẬP NHẬT TRẠNG THÁI SIDEBAR
// ======================================

function updateActiveMenu(page) {
    if (page === "handover") {

    const from = new URLSearchParams(

        window.location.search

    ).get("from");

    page = from === "owner"

        ? "my-posts"

        : "requests";

}
    if (

    page === "post-edit"

    || page === "request-process"

) {

    page = "my-posts";

}
    if (

    page === "detail"

    || page === "request-create"

) {

    page = "search";

}
if (page === "request-detail") {

    page = "requests";

}

    const navItems =
        document.querySelectorAll(
            ".navigation .nav-item"
        );

    navItems.forEach(function (item) {

        const active =
            item.dataset.page === page;

        item.classList.toggle(
            "active",
            active
        );

        if (active) {

            item.setAttribute(
                "aria-current",
                "page"
            );

        } else {

            item.removeAttribute(
                "aria-current"
            );

        }

    });

}


// ======================================
// 22. CẬP NHẬT TIÊU ĐỀ TRANG
// ======================================

function updatePageTitle(page) {

    const title =
        pages[page].title;

    pageTitle.textContent = title;

    document.title =
        title + " - Campus Lost & Found";

}


// ======================================
// 23. HIỂN THỊ TRẠNG THÁI ĐANG TẢI
// ======================================

function showPageLoading() {

    dynamicContent.replaceChildren();

    const loading =
        document.createElement("div");

    loading.className =
        "loading-state";

    const spinner =
        document.createElement("div");

    spinner.className = "spinner";

    const message =
        document.createElement("p");

    message.textContent =
        "Đang tải nội dung...";

    loading.append(
        spinner,
        message
    );

    dynamicContent.appendChild(
        loading
    );

}


// ======================================
// 24. HIỂN THỊ LỖI TẢI TRANG
// ======================================

function showPageError(message, page) {

    dynamicContent.replaceChildren();

    const errorBox =
        document.createElement("div");

    errorBox.className =
        "system-message";

    errorBox.setAttribute(
        "role",
        "alert"
    );

    const errorText =
        document.createElement("p");

    errorText.textContent = message;

    const retryButton =
        document.createElement("button");

    retryButton.type = "button";

    retryButton.textContent =
        "Thử lại";

    retryButton.addEventListener(
        "click",
        function () {

            navigateTo(page, false, true);

        }
    );

    errorBox.append(
        errorText,
        retryButton
    );

    dynamicContent.appendChild(
        errorBox
    );

}


// ======================================
// 25. HIỂN THỊ TRANG CHỦ
// ======================================

function showHomePage() {

    // Xóa nội dung chức năng trước đó

    dynamicContent.replaceChildren();

    dynamicContent.hidden = true;

    // Hiển thị lại trang chủ

    homeContent.hidden = false;

    // Cập nhật thống kê mới nhất

    loadDashboard();

    initializeIcons();

}


// ======================================
// 26. TẢI NỘI DUNG CHỨC NĂNG
// ======================================

async function loadDynamicPage(
    page,
    version,
    signal
) {

    // Ẩn nội dung trang chủ

    homeContent.hidden = true;

    // Hiển thị vùng nội dung động

    dynamicContent.hidden = false;

    showPageLoading();

    try {

        // Lấy nội dung HTML của chức năng

        const response = await fetch(

            pages[page].file,

            {

                method: "GET",

                credentials: "same-origin",

                cache: "no-store",

                signal: signal

            }

        );

        if (response.status === 401) {

            window.location.replace(
                "/timkiemdothatlac/frontend/html/login.html"
            );

            return false;

        }

        if (!response.ok) {

            throw new Error(

                "Không thể tải nội dung trang."

            );

        }

        const html =
            await response.text();


        // Kiểm tra người dùng có chuyển
        // sang chức năng khác hay không

        if (
            version !== navigationVersion
        ) {

            return false;

        }


        // Chèn HTML vào vùng nội dung động

        dynamicContent.innerHTML = html;
        // Khởi tạo chức năng chi tiết đồ vật

if (page === "detail") {

    await window.initDetailPage(

        dynamicContent.querySelector("#detailPage"),

        signal

    );

}
// Khởi tạo chức năng gửi yêu cầu

if (page === "request-create") {

    await window.initRequestCreatePage(

        dynamicContent.querySelector("#requestCreatePage"),

        signal

    );

}
// Khởi tạo chức năng Yêu cầu của tôi

if (page === "requests") {

    await window.initRequestsPage(

        dynamicContent.querySelector("#requestsPage"),

        signal

    );

}
// Khởi tạo trang Chi tiết yêu cầu của tôi

if (page === "request-detail") {

    await window.initRequestDetailPage(

        dynamicContent.querySelector("#requestDetailPage"),

        signal

    );

}
// Khởi tạo trang Tin của tôi

if (page === "my-posts") {

    await window.initMyPostsPage(

        dynamicContent.querySelector("#myPostsPage"),

        signal

    );

}
// Khởi tạo trang chỉnh sửa bài đăng

if (page === "post-edit") {

    await window.initPostEditPage(

        dynamicContent.querySelector("#postEditPage"),

        signal

    );

}
// Khởi tạo trang xử lý yêu cầu

if (page === "request-process") {

    await window.initRequestProcessPage(

        dynamicContent.querySelector("#requestProcessPage"),

        signal

    );

}
if (page === "handover") {

    await window.initHandoverPage(

        dynamicContent.querySelector("#handoverPage"),

        signal

    );

}


// Khởi tạo chức năng tìm kiếm

if (page === "search") {

    await window.initSearchPage(

        dynamicContent.querySelector("#searchPage"),

        signal

    );

// Khởi tạo chức năng hồ sơ

} else if (page === "profile") {

    await window.initProfilePage(

        dynamicContent.querySelector("#profilePage"),

        signal,

        renderUser

    );

// Khởi tạo chức năng thông báo

} else if (page === "notifications") {

    await window.initNotificationsPage(

        dynamicContent.querySelector("#notificationsPage"),

        signal,

        renderNotifications

    );

}



        // Khởi tạo chức năng đăng tin

        if (page === "post") {

            const postPage =
                dynamicContent.querySelector(
                    "#postPage"
                );

            if (!postPage) {
                throw new Error(
                    "Không tìm thấy vùng postPage."
                );
            }
            if (typeof window.initPostPage !== "function") {
                throw new Error(
                    "Không tìm thấy hàm initPostPage."
                );
            }
            const postApiUrl = new URL("post.php",window.location.href).href;
            window.initPostPage(postPage, postApiUrl);
        }

        initializeIcons();
        return true;
    } 
    catch (error) {
        if (
            error.name === "AbortError" ||
            version !== navigationVersion
        ) {
            return false;
        }
        console.error("Lỗi tải nội dung:",error);
        showPageError("Không thể tải nội dung. "+ "Vui lòng thử lại.",page);
        return false;

    }

}


// ======================================
// 27. ĐIỀU HƯỚNG GIỮA CÁC TRANG
// ======================================

async function navigateTo(

    page,

    pushHistory = true,

    force = false

) {

    // Kiểm tra trang có hợp lệ hay không

    if (
        !Object.prototype.hasOwnProperty.call(
            pages,
            page
        )
    ) {

        page = "home";

    }


    // Không tải lại nếu đang ở đúng trang

    if (
        currentPage === page &&
        !force
    ) {

        closeSidebar();

        return;

    }


    // Hủy yêu cầu tải trang trước đó

    if (navigationController) {

        navigationController.abort();

    }

    navigationController =
        new AbortController();

    const version =
        ++navigationVersion;


    // Cập nhật trang hiện tại

    currentPage = page;


    // Cập nhật sidebar và tiêu đề

    updateActiveMenu(page);

    updatePageTitle(page);


    // Đóng sidebar trên điện thoại

    closeSidebar();


    // Cập nhật địa chỉ trình duyệt

    if (pushHistory) {

        window.history.pushState(

            { page: page },

            "",

            pages[page].url

        );

    }


    // Hiển thị nội dung tương ứng

    if (page === "home") {

        showHomePage();

    } else {

        await loadDynamicPage(

            page,

            version,

            navigationController.signal

        );

    }


    // Bỏ qua điều hướng cũ

    if (
        version !== navigationVersion
    ) {

        return;

    }


    // Cuộn về đầu vùng nội dung

    if (mainContent) {

        mainContent.scrollTop = 0;

    }

    window.scrollTo(0, 0);

}


// ======================================
// 28. XỬ LÝ NHẤN CÁC NÚT ĐIỀU HƯỚNG
// ======================================

document.addEventListener(

    "click",

    function (event) {

        // Giữ nguyên thao tác mở tab mới

        if (

            event.defaultPrevented ||

            event.button !== 0 ||

            event.ctrlKey ||

            event.metaKey ||

            event.shiftKey ||

            event.altKey

        ) {

            return;

        }

        const link =
            event.target.closest("a[href]");

        if (!link) {

            return;

        }

        if (

            link.hasAttribute("download") ||

            (
                link.target &&
                link.target !== "_self"
            )

        ) {

            return;

        }


        // Xác định chức năng cần mở

        let page =
            link.dataset.page;

        if (!page) {

            const url = new URL(

                link.href,

                window.location.href

            );

            const homeUrl = new URL(

                "/timkiemdothatlac/backend/php/home.php",

                window.location.href

            );

            const postUrl = new URL(

                "/timkiemdothatlac/backend/php/post.php",

                window.location.href

            );

            if (

                url.origin !==
                    window.location.origin

            ) {

                return;

            }


            // Hỗ trợ liên kết về trang chủ

            if (

                url.pathname ===
                    homeUrl.pathname &&

                (
                    !url.search ||

                    url.search === "?page=home" ||

                    url.search === "?page=post"
                    || url.search === "?page=profile"
|| url.search === "?page=notifications" ||
url.search === "?page=search"
                )

            ) {

                page =

                    url.searchParams.get("page")

                    || "home";

            }


            // Hỗ trợ liên kết đăng tin cũ

            if (

                url.pathname ===
                    postUrl.pathname &&

                !url.search

            ) {

                page = "post";

            }

        }


        // Chỉ xử lý trang đã được tích hợp

        if (

            !page ||

            !Object.prototype.hasOwnProperty.call(
                pages,
                page
            )

        ) {

            return;

        }


        // Ngăn trình duyệt tải lại toàn trang

        event.preventDefault();


        // Hiển thị chức năng tương ứng

        navigateTo(page);

    }

);


// ======================================
// 29. XỬ LÝ NÚT QUAY LẠI / TIẾN TỚI
// ======================================

window.addEventListener(

    "popstate",

    function () {

        const params =
            new URLSearchParams(

                window.location.search

            );

        const page =

            params.get("page")

            || "home";

        navigateTo(

            page,

            false,
            true

        );

    }

);
// ======================================
// 29.1. ĐỒNG BỘ KHI QUAY LẠI TRANG CHỦ
// ======================================

document.addEventListener(

    "visibilitychange",

    function () {

        if (

            document.visibilityState === "visible"

            && currentPage === "home"

        ) {

            loadDashboard();

        }

    }

);

// Cập nhật khi trình duyệt khôi phục trang từ bộ nhớ.

window.addEventListener(

    "pageshow",

    function (event) {

        if (

            event.persisted

            && currentPage === "home"

        ) {

            loadDashboard();

        }

    }

);

// ======================================
// 30. KHỞI CHẠY GIAO DIỆN CHÍNH
// ======================================

const initialParams =
    new URLSearchParams(

        window.location.search

    );

const requestedPage =

    initialParams.get("page")

    || "home";

const initialPage =

    Object.prototype.hasOwnProperty.call(
        pages,
        requestedPage
    )

        ? requestedPage

        : "home";


// Lưu trạng thái trang ban đầu

const initialUrl = new URL(

    pages[initialPage].url,

    window.location.origin

);
// Giữ mã bài đăng khi mở trang chi tiết

if (
    initialPage === "detail"
    || initialPage === "request-create"
    || initialPage === "request-detail"
) {

    const detailId = initialParams.get("id");

    if (detailId) {

        initialUrl.searchParams.set(
            "id",
            detailId
        );
    }
}

if (initialPage === "search") {

    const initialKeyword =
        initialParams.get("keyword");

    if (initialKeyword) {

        initialUrl.searchParams.set(

            "keyword",

            initialKeyword

        );

    }

}
if (initialPage === "post-edit") {

    const editId = initialParams.get("id");

    if (editId) {

        initialUrl.searchParams.set("id", editId);

    }

}
if (initialPage === "request-process") {

    const processId = initialParams.get("id");

    const requestId = initialParams.get("request_id");

    if (processId) {

        initialUrl.searchParams.set("id", processId);

    }

    if (requestId) {

        initialUrl.searchParams.set(

            "request_id",

            requestId

        );

    }

}
if (initialPage === "handover") {

    const handoverId = initialParams.get("id");

    const from = initialParams.get("from");

    if (handoverId) {

        initialUrl.searchParams.set("id", handoverId);

    }

    if (from === "owner" || from === "requester") {

        initialUrl.searchParams.set("from", from);

    }

}

window.history.replaceState(

    { page: initialPage },

    "",

    initialUrl.href

);


// Tải thông tin tài khoản, thông báo
// và token CSRF khi mở thẳng trang đăng tin

if (initialPage !== "home") {

    loadDashboard();

}


// Hiển thị nội dung trang ban đầu

navigateTo(

    initialPage,

    false

);

});


/* ==========================================
   KẾT THÚC FILE HOME.JS
   ========================================== */

