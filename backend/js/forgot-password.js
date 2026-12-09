
// ========================================
// 1. KHỞI TẠO CÁC THÀNH PHẦN
// ========================================

document.addEventListener("DOMContentLoaded", function () {

    const form =
        document.getElementById("forgotForm");

    const emailInput =
        document.getElementById("email");

    const emailError =
        document.getElementById("emailError");

    const alertMessage =
        document.getElementById("alertMessage");

    const submitButton =
        document.getElementById("submitButton");

    const buttonText =
        document.getElementById("buttonText");

    const loadingSpinner =
        document.getElementById("loadingSpinner");

    let csrfToken = "";


    // ====================================
    // 2. HIỂN THỊ THÔNG BÁO
    // ====================================

    function showAlert(message, type) {

        alertMessage.textContent = message;

        alertMessage.className =
            "alert-message " + type;

        alertMessage.hidden = false;

    }


    // ====================================
    // 3. LẤY TOKEN BẢO MẬT
    // ====================================

    async function initialize() {

        submitButton.disabled = true;

        try {

            const response = await fetch(
                "/timkiemdothatlac/backend/php/forgot-password.php",
                {
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );

            const data = await response.json();

            if (!response.ok || !data.csrf_token) {

                throw new Error("Không thể khởi tạo.");

            }

            csrfToken = data.csrf_token;

            submitButton.disabled = false;

        } catch (error) {

            showAlert(
                "Không thể kết nối hệ thống. "
                + "Vui lòng tải lại trang.",
                "error"
            );

        }

    }


    // ====================================
    // 4. KIỂM TRA EMAIL
    // ====================================

    function validateEmail() {

        const email = emailInput.value.trim();

        const pattern =
            /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        emailError.textContent = "";

        emailInput.classList.remove("is-invalid");

        emailInput.removeAttribute("aria-invalid");

        let message = "";

        if (email === "") {

            message = "Vui lòng nhập email.";

        } else if (!pattern.test(email)) {

            message = "Email không đúng định dạng.";

        }

        if (message !== "") {

            emailError.textContent = message;

            emailInput.classList.add("is-invalid");

            emailInput.setAttribute(
                "aria-invalid",
                "true"
            );

            return false;

        }

        return true;

    }


    // ====================================
    // 5. XÓA LỖI KHI NHẬP LẠI
    // ====================================

    emailInput.addEventListener("input", function () {

        emailError.textContent = "";

        emailInput.classList.remove("is-invalid");

        emailInput.removeAttribute("aria-invalid");

        alertMessage.hidden = true;

    });


    // ====================================
    // 6. TRẠNG THÁI ĐANG GỬI
    // ====================================

    function setLoading(loading) {

        submitButton.disabled = loading;

        loadingSpinner.hidden = !loading;

        buttonText.textContent = loading
            ? "Đang gửi liên kết..."
            : "Gửi liên kết đặt lại mật khẩu";

    }


    // ====================================
    // 7. GỬI YÊU CẦU ĐẾN PHP
    // ====================================

    form.addEventListener("submit", async function (event) {

        event.preventDefault();

        if (submitButton.disabled || !csrfToken) {

            return;

        }

        alertMessage.hidden = true;

        if (!validateEmail()) {

            emailInput.focus();

            return;

        }

        const formData = new FormData();

        formData.append(
            "email",
            emailInput.value.trim()
        );

        formData.append("csrf_token", csrfToken);

        setLoading(true);

        try {

            const response = await fetch(
                "/timkiemdothatlac/backend/php/forgot-password.php",
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin"
                }
            );

            const result = await response.json();

            if (response.ok && result.success) {

                showAlert(result.message, "success");

                form.reset();

            } else {

                showAlert(
                    result.message || "Không thể gửi yêu cầu.",
                    "error"
                );

            }

        } catch (error) {

            showAlert(
                "Lỗi kết nối máy chủ.",
                "error"
            );

        } finally {

            setLoading(false);

        }

    });

    initialize();

});
