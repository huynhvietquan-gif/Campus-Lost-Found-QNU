
/* ==========================================
   CAMPUS LOST & FOUND - QNU
   FILE: post.js
   CHỨC NĂNG: XỬ LÝ TRANG ĐĂNG TIN
   ========================================== */

// ==========================================
// 1. KHỞI TẠO TRANG ĐĂNG TIN
// ==========================================

window.initPostPage = function (
    root = document.getElementById("postPage"),
    apiUrl = new URL(
        "/timkiemdothatlac/backend/php/post.php",
        window.location.href
    ).href
) {
    // Ngăn khởi tạo trùng lặp.

    if (!root || root.dataset.initialized === "true") {
        return;
    }

    function byId(id) {
        return root.querySelector("#" + CSS.escape(id));
    }

    // ======================================
    // 2. LẤY CÁC THÀNH PHẦN HTML
    // ======================================

    const form = byId("postForm");

    if (!form) {
        return;
    }

    const lostButton = byId("lostButton");
    const foundButton = byId("foundButton");
    const postType = byId("postType");
    const csrfInput = byId("csrfToken");

    const title = form.querySelector('[name="title"]');
    const category = form.querySelector('[name="category_id"]');
    const locationInput = form.querySelector('[name="location"]');
    const eventDate = form.querySelector('[name="event_date"]');
    const eventTime = form.querySelector('[name="event_time"]');
    const description = form.querySelector('[name="description"]');

    const imageInput = form.querySelector('input[type="file"]');

    const uploadZone = byId("uploadZone");
    const imagePreview = byId("imagePreview");
    const imageCount = byId("imageCount");
    const submitButton = byId("submitButton");
    const successDialog = byId("successDialog");
    const loadingState = byId("postLoadingState");

    let alertMessage =
        byId("postSystemMessage") ||
        byId("alertMessage");

    // Tạo vùng thông báo nếu chưa tồn tại.

    if (!alertMessage) {
        alertMessage = document.createElement("div");
        alertMessage.id = "alertMessage";
        alertMessage.hidden = true;

        form.prepend(alertMessage);
    }

    alertMessage.setAttribute("role", "alert");

    root.dataset.initialized = "true";

    form.noValidate = true;

    // ======================================
    // 3. KHAI BÁO BIẾN VÀ HẰNG SỐ
    // ======================================

    let selectedImages = [];

    let csrfToken = "";

    let currentType = "lost";

    let initialized = false;

    let submitting = false;

    let previewUrls = [];

    // Giới hạn mặc định.
    // Có thể thay đổi theo cài đặt của Admin.

    let MAX_IMAGES = 5;

    let MAX_SIZE = 5 * 1024 * 1024;

    const ALLOWED_TYPES = [
        "image/jpeg",
        "image/png",
        "image/webp"
    ];

    // ======================================
    // 4. HIỂN THỊ THÔNG BÁO
    // ======================================

    function showAlert(message, type = "error") {
        alertMessage.textContent = message;

        alertMessage.className = "post-alert " + type;

        alertMessage.hidden = false;
    }

    function hideAlert() {
        alertMessage.hidden = true;
    }

    // ======================================
    // 5. CHỌN LOẠI TIN ĐĂNG
    // ======================================

    function selectPostType(type) {
        currentType = type;

        postType.value = type;

        const found = type === "found";

        // Thay đổi nhãn địa điểm.

        const locationLabel = byId("locationLabel");

        if (locationLabel) {
            locationLabel.textContent = found
                ? "Địa điểm nhặt được"
                : "Địa điểm mất";
        }

        // Thay đổi nhãn thời gian.

        const timeLabel = byId("eventTimeLabel");

        if (
            timeLabel &&
            timeLabel.firstChild &&
            timeLabel.firstChild.nodeType === 3
        ) {
            timeLabel.firstChild.textContent = found
                ? "Thời gian nhặt được "
                : "Thời gian mất ";
        }

        // Hiển thị lưu ý dành cho đồ nhặt được.

        const foundNotice = byId("foundNotice");

        if (foundNotice) {
            foundNotice.hidden = !found;
        }

        // Thay đổi trạng thái nút lựa chọn.

        lostButton.classList.toggle(
            "active",
            type === "lost"
        );

        foundButton.classList.toggle(
            "active",
            type === "found"
        );

        lostButton.setAttribute(
            "aria-pressed",
            String(type === "lost")
        );

        foundButton.setAttribute(
            "aria-pressed",
            String(type === "found")
        );

        // Thay đổi nội dung gợi ý.

        if (type === "lost") {
            title.placeholder =
                "Ví dụ: Mất ví tiền màu đen";

            locationInput.placeholder =
                "Ví dụ: Khu vực nhà A1";

            description.placeholder =
                "Mô tả đặc điểm đồ vật và hoàn cảnh bị mất...";
        } else {
            title.placeholder =
                "Ví dụ: Nhặt được thẻ sinh viên";

            locationInput.placeholder =
                "Ví dụ: Sân trường Đại học Quy Nhơn";

            description.placeholder =
                "Mô tả đồ vật và hoàn cảnh nhặt được...";
        }
    }

    // Sự kiện chọn đồ bị mất.

    lostButton.addEventListener("click", function (event) {
        event.preventDefault();

        if (!submitting) {
            selectPostType("lost");
        }
    });

    // Sự kiện chọn đồ nhặt được.

    foundButton.addEventListener("click", function (event) {
        event.preventDefault();

        if (!submitting) {
            selectPostType("found");
        }
    });

    // ======================================
    // 6. GIỚI HẠN NGÀY VÀ THỜI GIAN
    // ======================================

    function getLocalDate() {
        const now = new Date();

        const year = now.getFullYear();

        const month = String(
            now.getMonth() + 1
        ).padStart(2, "0");

        const day = String(
            now.getDate()
        ).padStart(2, "0");

        return `${year}-${month}-${day}`;
    }

    // Không cho chọn ngày trong tương lai.

    eventDate.max = getLocalDate();

    // ======================================
    // 7. ĐẾM SỐ KÝ TỰ MÔ TẢ
    // ======================================

    function updateDescriptionCount() {
        const descriptionCount = byId("descriptionCount");

        if (descriptionCount) {
            descriptionCount.textContent =
                description.value.length + "/3000";
        }
    }

    description.addEventListener(
        "input",
        updateDescriptionCount
    );

    updateDescriptionCount();

    // ======================================
    // 8. LẤY DANH MỤC VÀ TOKEN CSRF
    // ======================================

    async function initialize() {
        submitButton.disabled = true;

        form.hidden = true;

        if (loadingState) {
            loadingState.hidden = false;
        }

        try {
            const response = await fetch(
                apiUrl + "?action=init",
                {
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );

            // Kiểm tra phiên đăng nhập.

            if (response.status === 401) {
                window.location.replace(
                    "/timkiemdothatlac/frontend/html/login.html"
                );

                return;
            }

            // Chuyển dữ liệu JSON.

            const data = await response.json();

            // Điều hướng nếu không có quyền.

            if (data.redirect) {
                window.location.replace(data.redirect);

                return;
            }

            // Kiểm tra kết quả trả về.

            if (
                !response.ok ||
                !data.success ||
                !data.csrf_token ||
                !Array.isArray(data.categories)
            ) {
                throw new Error(
                    data.message || "Không thể tải dữ liệu."
                );
            }

            // Kiểm tra trang còn tồn tại.

            if (!root.isConnected) {
                return;
            }

            // Lưu token bảo mật.

            csrfToken = data.csrf_token;

            if (csrfInput) {
                csrfInput.value = csrfToken;
            }

            // Đồng bộ giới hạn hình ảnh từ hệ thống.

            MAX_IMAGES = Math.max(
                1,
                Math.min(
                    5,
                    Number(data.max_images) || 5
                )
            );

            MAX_SIZE =
                Math.max(
                    1,
                    Math.min(
                        5,
                        Number(data.max_image_size_mb) || 5
                    )
                ) * 1024 * 1024;

            // Cập nhật số lượng ảnh.

            imageCount.textContent =
                selectedImages.length +
                "/" +
                MAX_IMAGES +
                " ảnh";

            // Cập nhật hướng dẫn tải ảnh.

            const uploadLimitText = byId("uploadLimitText");

            if (uploadLimitText) {
                uploadLimitText.textContent =
                    "Tối đa " +
                    MAX_IMAGES +
                    " ảnh, " +
                    MAX_SIZE / (1024 * 1024) +
                    " MB mỗi ảnh";
            }

            // Xóa danh mục cũ.

            category.replaceChildren();

            // Tạo lựa chọn mặc định.

            const defaultOption =
                document.createElement("option");

            defaultOption.value = "";

            defaultOption.textContent =
                "-- Chọn loại đồ vật --";

            category.appendChild(defaultOption);

            // Thêm danh mục từ hệ thống.

            data.categories.forEach(function (item) {
                const option =
                    document.createElement("option");

                option.value = item.id;

                option.textContent = item.name;

                category.appendChild(option);
            });

            // Hiển thị biểu mẫu đăng tin.

            form.hidden = false;

            initialized = true;

            submitButton.disabled = false;

        } catch (error) {
            showAlert(
                "Không thể tải dữ liệu đăng tin. " +
                "Vui lòng tải lại trang."
            );

            console.error(error);

        } finally {
            // Ẩn trạng thái đang tải.

            if (loadingState) {
                loadingState.hidden = true;
            }
        }
    }

    // ======================================
    // 9. KIỂM TRA HÌNH ẢNH
    // ======================================

    function addImages(files) {
        if (submitting || !initialized) {
            return;
        }

        hideAlert();

        const errors = [];

        for (const file of files) {

            // Kiểm tra số lượng ảnh theo cài đặt hệ thống.

            if (selectedImages.length >= MAX_IMAGES) {
                errors.push(
                    "Chỉ được tải tối đa " +
                    MAX_IMAGES +
                    " hình ảnh."
                );

                break;
            }

            // Kiểm tra định dạng ảnh.

            if (!ALLOWED_TYPES.includes(file.type)) {
                errors.push(
                    file.name +
                    ": Chỉ hỗ trợ JPG, PNG và WEBP."
                );

                continue;
            }

            // Kiểm tra ảnh rỗng và dung lượng ảnh.

            if (file.size <= 0 || file.size > MAX_SIZE) {
                errors.push(
                    file.name +
                    ": Ảnh phải có dung lượng từ 1 byte đến " +
                    MAX_SIZE / (1024 * 1024) +
                    " MB."
                );

                continue;
            }

            // Kiểm tra hình ảnh trùng lặp.

            const duplicate = selectedImages.some(
                function (item) {
                    return (
                        item.name === file.name &&
                        item.size === file.size &&
                        item.lastModified === file.lastModified
                    );
                }
            );

            if (duplicate) {
                continue;
            }

            // Thêm ảnh hợp lệ.

            selectedImages.push(file);
        }

        // Cập nhật ảnh xem trước.

        renderImages();

        // Hiển thị lỗi nếu có.

        if (errors.length > 0) {
            showAlert(
                [...new Set(errors)].join(" ")
            );
        }
    }

    // ======================================
    // 10. HIỂN THỊ ẢNH XEM TRƯỚC
    // ======================================

    function renderImages() {

        // Giải phóng URL hình ảnh cũ.

        previewUrls.forEach(function (url) {
            URL.revokeObjectURL(url);
        });

        previewUrls = [];

        // Xóa vùng ảnh xem trước cũ.

        imagePreview.replaceChildren();

        // Hiển thị từng hình ảnh.

        selectedImages.forEach(function (file, index) {

            // Tạo khung ảnh.

            const item = document.createElement("div");

            item.className = "preview-item";

            // Tạo thành phần hình ảnh.

            const image = document.createElement("img");

            const url = URL.createObjectURL(file);

            previewUrls.push(url);

            image.alt = "Ảnh đồ vật " + (index + 1);

            image.loading = "eager";

            image.decoding = "async";

            image.src = url;

            // Tạo nút xóa ảnh.

            const removeButton =
                document.createElement("button");

            removeButton.type = "button";

            removeButton.className = "remove-image";

            removeButton.textContent = "×";

            removeButton.setAttribute(
                "aria-label",
                "Xóa ảnh " + (index + 1)
            );

            // Xử lý sự kiện xóa ảnh.

            removeButton.addEventListener(
                "click",
                function () {
                    if (submitting) {
                        return;
                    }

                    selectedImages.splice(index, 1);

                    renderImages();
                }
            );

            // Thêm ảnh vào giao diện.

            item.appendChild(image);

            item.appendChild(removeButton);

            imagePreview.appendChild(item);
        });

        // Cập nhật số lượng ảnh.

        imageCount.textContent =
            selectedImages.length +
            "/" +
            MAX_IMAGES +
            " ảnh";
    }

    // ======================================
    // 11. CHỌN ẢNH TỪ MÁY TÍNH
    // ======================================

    uploadZone.addEventListener(
        "click",
        function (event) {
            if (event.target === imageInput) {
                return;
            }

            event.preventDefault();

            if (!submitting && initialized) {
                imageInput.click();
            }
        }
    );

    // Hỗ trợ thao tác bằng bàn phím.

    uploadZone.addEventListener(
        "keydown",
        function (event) {
            if (
                event.key === "Enter" ||
                event.key === " "
            ) {
                event.preventDefault();

                if (!submitting && initialized) {
                    imageInput.click();
                }
            }
        }
    );

    // Xử lý khi chọn ảnh.

    imageInput.addEventListener(
        "change",
        function () {
            if (!submitting && initialized) {
                addImages(
                    Array.from(imageInput.files)
                );
            }

            imageInput.value = "";
        }
    );

    // ======================================
    // 12. KÉO THẢ HÌNH ẢNH
    // ======================================

    uploadZone.addEventListener(
        "dragover",
        function (event) {
            event.preventDefault();

            if (!submitting && initialized) {
                uploadZone.classList.add("dragging");
            }
        }
    );

    uploadZone.addEventListener(
        "dragleave",
        function () {
            uploadZone.classList.remove("dragging");
        }
    );

    uploadZone.addEventListener(
        "drop",
        function (event) {
            event.preventDefault();

            uploadZone.classList.remove("dragging");

            if (!submitting && initialized) {
                addImages(
                    Array.from(event.dataTransfer.files)
                );
            }
        }
    );

    // ======================================
    // 13. HIỂN THỊ LỖI NHẬP LIỆU
    // ======================================

    function setError(input, message) {
        input.classList.toggle(
            "is-invalid",
            message !== ""
        );

        const errorElement =
            byId(input.id + "Error");

        if (errorElement) {
            errorElement.textContent = message;
        }

        if (message !== "") {
            input.setAttribute(
                "aria-invalid",
                "true"
            );
        } else {
            input.removeAttribute("aria-invalid");
        }
    }

    // Danh sách trường cần kiểm tra.

    const fields = [
        title,
        category,
        locationInput,
        eventDate,
        eventTime,
        description
    ];

    // Xóa lỗi khi người dùng nhập lại.

    fields.forEach(function (input) {
        input.addEventListener(
            "input",
            function () {
                setError(input, "");

                hideAlert();
            }
        );
    });

    // ======================================
    // 14. KIỂM TRA BIỂU MẪU
    // ======================================

    function validateForm() {

        fields.forEach(function (input) {
            setError(input, "");
        });

        const errors = [];

        function invalid(input, message) {
            setError(input, message);

            errors.push(message);
        }

        // Lấy dữ liệu người dùng nhập.

        const titleValue = title.value.trim();

        const locationValue =
            locationInput.value.trim();

        const descriptionValue =
            description.value.trim();

        // Kiểm tra tên đồ vật.

        if (
            titleValue.length < 3 ||
            titleValue.length > 200
        ) {
            invalid(
                title,
                "Tên đồ vật phải từ 3 đến 200 ký tự."
            );
        }

        // Kiểm tra danh mục.

        if (!category.value) {
            invalid(
                category,
                "Vui lòng chọn loại đồ vật."
            );
        }

        // Kiểm tra địa điểm.

        if (
            locationValue.length < 3 ||
            locationValue.length > 255
        ) {
            invalid(
                locationInput,
                "Địa điểm phải từ 3 đến 255 ký tự."
            );
        }

        // Kiểm tra ngày.

        if (!eventDate.value) {
            invalid(
                eventDate,
                "Vui lòng chọn ngày."
            );
        }

        // Kiểm tra thời gian.

        if (!eventTime.value) {
            invalid(
                eventTime,
                "Vui lòng chọn thời gian."
            );
        }

        // Kiểm tra thời gian trong tương lai.

        if (eventDate.value && eventTime.value) {
            const selectedDate = new Date(
                eventDate.value +
                "T" +
                eventTime.value
            );

            if (
                Number.isNaN(selectedDate.getTime()) ||
                selectedDate > new Date()
            ) {
                invalid(
                    eventDate,
                    "Thời gian không được ở tương lai."
                );
            }
        }

        // Kiểm tra mô tả.

        if (
            descriptionValue.length < 10 ||
            descriptionValue.length > 3000
        ) {
            invalid(
                description,
                "Mô tả phải từ 10 đến 3000 ký tự."
            );
        }

        // Kiểm tra lại số lượng ảnh trước khi gửi.

        if (selectedImages.length > MAX_IMAGES) {
            errors.push(
                "Chỉ được tải tối đa " +
                MAX_IMAGES +
                " hình ảnh."
            );
        }

        // Kiểm tra lại định dạng và dung lượng ảnh.

        for (const file of selectedImages) {
            if (!ALLOWED_TYPES.includes(file.type)) {
                errors.push(
                    file.name +
                    ": Chỉ hỗ trợ JPG, PNG và WEBP."
                );

                break;
            }

            if (
                file.size <= 0 ||
                file.size > MAX_SIZE
            ) {
                errors.push(
                    file.name +
                    ": Ảnh phải có dung lượng từ 1 byte đến " +
                    MAX_SIZE / (1024 * 1024) +
                    " MB."
                );

                break;
            }
        }

        // Hiển thị lỗi đầu tiên.

        if (errors.length > 0) {
            showAlert(errors[0]);

            const firstInvalid =
                form.querySelector(".is-invalid");

            if (firstInvalid) {
                firstInvalid.focus();
            }

            return false;
        }

        return true;
    }

    // ======================================
    // 15. TRẠNG THÁI ĐANG ĐĂNG TIN
    // ======================================

    const originalButtonContent =
        submitButton.innerHTML;

    function setLoading(loading) {
        submitting = loading;

        submitButton.disabled =
            loading || !initialized;

        if (loading) {
            submitButton.textContent =
                "Đang đăng tin...";
        } else {
            submitButton.innerHTML =
                originalButtonContent;
        }
    }

    // ======================================
    // 16. GỬI DỮ LIỆU ĐẾN PHP
    // ======================================

    form.addEventListener(
        "submit",
        async function (event) {
            event.preventDefault();

            // Ngăn gửi nhiều lần.

            if (
                submitting ||
                !initialized ||
                !csrfToken
            ) {
                return;
            }

            hideAlert();

            // Kiểm tra dữ liệu.

            if (!validateForm()) {
                return;
            }

            // Tạo dữ liệu biểu mẫu.

            const formData = new FormData(form);

            formData.set(
                "action",
                "create"
            );

            formData.set(
                "csrf_token",
                csrfToken
            );

            formData.set(
                "post_type",
                currentType
            );

            // Chuẩn hóa dữ liệu văn bản.

            formData.set(
                "title",
                title.value.trim()
            );

            formData.set(
                "location",
                locationInput.value.trim()
            );

            formData.set(
                "description",
                description.value.trim()
            );

            // Xóa dữ liệu ảnh mặc định.

            formData.delete("images[]");

            if (imageInput.name) {
                formData.delete(imageInput.name);
            }

            // Thêm ảnh đã được kiểm tra.

            selectedImages.forEach(function (file) {
                formData.append(
                    "images[]",
                    file,
                    file.name
                );
            });

            // Bắt đầu xử lý.

            setLoading(true);

            try {
                const response = await fetch(
                    apiUrl,
                    {
                        method: "POST",
                        body: formData,
                        credentials: "same-origin"
                    }
                );

                // Kiểm tra phiên đăng nhập.

                if (response.status === 401) {
                    window.location.replace(
                        "/timkiemdothatlac/frontend/html/login.html"
                    );

                    return;
                }

                // Nhận kết quả từ PHP.

                const result = await response.json();

                // Kiểm tra đăng tin thành công.

                if (response.ok && result.success) {

                    if (!root.isConnected) {
                        return;
                    }

                    // Đặt lại biểu mẫu.

                    form.reset();

                    updateDescriptionCount();

                    // Xóa danh sách ảnh.

                    selectedImages = [];

                    renderImages();

                    // Chọn lại loại tin mặc định.

                    selectPostType("lost");

                    // Khôi phục token CSRF.

                    if (csrfInput) {
                        csrfInput.value = csrfToken;
                    }

                    // Hiển thị hộp thoại thành công.

                    if (
                        successDialog &&
                        typeof successDialog.showModal === "function"
                    ) {
                        successDialog.showModal();
                    } else {
                        showAlert(
                            result.message ||
                            "Đăng tin thành công.",
                            "success"
                        );
                    }

                } else {
                    showAlert(
                        result.message ||
                        "Không thể đăng tin."
                    );
                }

            } catch (error) {
                console.error(error);

                showAlert(
                    "Lỗi kết nối máy chủ. " +
                    "Vui lòng kiểm tra tin của bạn " +
                    "trước khi gửi lại."
                );

            } finally {
                setLoading(false);
            }
        }
    );

    // ======================================
    // 17. KHỞI CHẠY CHỨC NĂNG ĐĂNG TIN
    // ======================================

    selectPostType("lost");

    renderImages();

    initialize();

    // ======================================
    // 18. GIẢI PHÓNG BỘ NHỚ
    // ======================================

    // Khi người dùng chuyển sang chức năng khác,
    // giải phóng các URL ảnh xem trước.

    const observer = new MutationObserver(
        function () {
            if (!root.isConnected) {
                previewUrls.forEach(function (url) {
                    URL.revokeObjectURL(url);
                });

                previewUrls = [];

                observer.disconnect();
            }
        }
    );

    observer.observe(
        document.body,
        {
            childList: true,
            subtree: true
        }
    );
};

// ==========================================
// 19. HỖ TRỢ KHỞI TẠO TRANG
// ==========================================

if (document.readyState === "loading") {
    document.addEventListener(
        "DOMContentLoaded",
        function () {
            window.initPostPage();
        },
        {
            once: true
        }
    );
} else {
    window.initPostPage();
}

/* ==========================================
   KẾT THÚC FILE POST.JS
   ========================================== */
