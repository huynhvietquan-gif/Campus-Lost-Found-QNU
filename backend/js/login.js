
// ==========================================
// 1. CHỜ TRANG HTML TẢI HOÀN TẤT
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    // Lấy các thành phần HTML cần sử dụng

    const loginForm =
        document.getElementById("loginForm");

    const identifierInput =
        document.getElementById("identifier");

    const passwordInput =
        document.getElementById("password");

    const rememberInput =
        document.getElementById("remember");

    const togglePassword =
        document.getElementById("togglePassword");

    const loginButton =
        document.getElementById("loginButton");

    const buttonText =
        document.getElementById("buttonText");

    const loadingSpinner =
        document.getElementById("loadingSpinner");

    const alertMessage =
        document.getElementById("alertMessage");

    let csrfToken = "";

    let isSubmitting = false;


    // ======================================
    // 2. LẤY TOKEN BẢO MẬT TỪ PHP
    // ======================================

    async function initializeLogin() {

        loginButton.disabled = true;

        try {

            const response = await fetch("/timkiemdothatlac/backend/php/login.php", {

                method: "GET",

                credentials: "same-origin",

                cache: "no-store"

            });

            if (!response.ok) {

                throw new Error("Không thể kết nối máy chủ.");

            }

            const data = await response.json();

            if (data.redirect) {

                window.location.href = data.redirect;

                return;

            }

            if (!data.csrf_token) {

                throw new Error("Không nhận được token bảo mật.");

            }

            csrfToken = data.csrf_token;

            loginButton.disabled = false;

        } catch (error) {

            showAlert(

                "Không thể kết nối hệ thống. Vui lòng tải lại trang.",

                "error"

            );

        }

    }


    // ======================================
    // 3. HIỆN VÀ ẨN MẬT KHẨU
    // ======================================

    togglePassword.addEventListener("click", function () {

        const isHidden =
            passwordInput.type === "password";

        if (isHidden) {

            passwordInput.type = "text";

            togglePassword.classList.add("is-visible");

            togglePassword.setAttribute(
                "aria-label",
                "Ẩn mật khẩu"
            );

            togglePassword.setAttribute(
                "aria-pressed",
                "true"
            );

        } else {

            passwordInput.type = "password";

            togglePassword.classList.remove("is-visible");

            togglePassword.setAttribute(
                "aria-label",
                "Hiện mật khẩu"
            );

            togglePassword.setAttribute(
                "aria-pressed",
                "false"
            );

        }

    });


    // ======================================
    // 4. HÀM HIỂN THỊ LỖI TỪNG TRƯỜNG
    // ======================================

    function showFieldError(input, message) {

        const errorElement =
            document.getElementById(input.id + "Error");

        input.classList.add("is-invalid");

        input.setAttribute("aria-invalid", "true");

        errorElement.textContent = message;

    }


    // ======================================
    // 5. HÀM XÓA LỖI NHẬP LIỆU
    // ======================================

    function clearFieldError(input) {

        const errorElement =
            document.getElementById(input.id + "Error");

        input.classList.remove("is-invalid");

        input.removeAttribute("aria-invalid");

        errorElement.textContent = "";

    }


    // ======================================
    // 6. HIỂN THỊ THÔNG BÁO CHUNG
    // ======================================

    function showAlert(message, type) {

        alertMessage.textContent = message;

        alertMessage.className =
            "alert-message " + type;

        alertMessage.hidden = false;

    }

    function hideAlert() {

        alertMessage.hidden = true;

        alertMessage.textContent = "";

    }


    // ======================================
    // 7. KIỂM TRA EMAIL HOẶC MSSV
    // ======================================

    function validateIdentifier() {

        const identifier =
            identifierInput.value.trim();

        clearFieldError(identifierInput);

        if (identifier === "") {

            showFieldError(

                identifierInput,

                "Vui lòng nhập email hoặc mã số sinh viên."

            );

            return false;

        }

        // Nếu có ký tự @ thì kiểm tra email

        if (identifier.includes("@")) {

            const emailPattern =
                /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

            if (!emailPattern.test(identifier)) {

                showFieldError(

                    identifierInput,

                    "Email không đúng định dạng."

                );

                return false;

            }

        } else {

            // Kiểm tra MSSV theo giới hạn của database

            const studentCodePattern =
                /^[A-Za-z0-9-]{1,30}$/;

            if (!studentCodePattern.test(identifier)) {

                showFieldError(

                    identifierInput,

                    "Mã số sinh viên không hợp lệ."

                );

                return false;

            }

        }

        return true;

    }


    // ======================================
    // 8. KIỂM TRA MẬT KHẨU
    // ======================================

    function validatePassword() {

        clearFieldError(passwordInput);

        if (passwordInput.value === "") {

            showFieldError(

                passwordInput,

                "Vui lòng nhập mật khẩu."

            );

            return false;

        }

        return true;

    }


    // ======================================
    // 9. XÓA LỖI KHI NGƯỜI DÙNG NHẬP LẠI
    // ======================================

    identifierInput.addEventListener("input", function () {

        clearFieldError(identifierInput);

        hideAlert();

    });

    passwordInput.addEventListener("input", function () {

        clearFieldError(passwordInput);

        hideAlert();

    });


    // ======================================
    // 10. TRẠNG THÁI ĐANG ĐĂNG NHẬP
    // ======================================

    function setLoading(isLoading) {

        isSubmitting = isLoading;

        loginButton.disabled = isLoading;

        loadingSpinner.hidden = !isLoading;

        if (isLoading) {

            buttonText.textContent = "Đang đăng nhập...";

        } else {

            buttonText.textContent = "Đăng nhập";

        }

    }


    // ======================================
    // 11. XỬ LÝ SỰ KIỆN ĐĂNG NHẬP
    // ======================================

    loginForm.addEventListener("submit", async function (event) {

        // Ngăn trình duyệt tải lại trang

        event.preventDefault();

        if (isSubmitting || !csrfToken) {

            return;

        }

        hideAlert();

        // Kiểm tra từng trường dữ liệu

        const identifierValid = validateIdentifier();

        const passwordValid = validatePassword();

        if (!identifierValid || !passwordValid) {

            if (!identifierValid) {

                identifierInput.focus();

            } else {

                passwordInput.focus();

            }

            return;

        }

        // Tạo đối tượng dữ liệu gửi đến PHP

        const formData = new FormData();

        formData.append(

            "identifier",

            identifierInput.value.trim()

        );

        formData.append(

            "password",

            passwordInput.value

        );

        formData.append(

            "remember",

            rememberInput.checked ? "1" : "0"

        );

        formData.append("csrf_token", csrfToken);

        setLoading(true);

        let loginSucceeded = false;

        try {

            // Gửi dữ liệu đến file login.php

            const response = await fetch("/timkiemdothatlac/backend/php/login.php", {

                method: "POST",

                body: formData,

                credentials: "same-origin"

            });

            // Nhận dữ liệu JSON từ PHP

            const result = await response.json();

            if (response.ok && result.success) {

                loginSucceeded = true;

                showAlert(

                    "Đăng nhập thành công!",

                    "success"

                );

                // Chuyển trang theo vai trò tài khoản

                window.location.href = result.redirect;

            } else {

                showAlert(

                    result.message ||
                    "Đăng nhập không thành công.",

                    "error"

                );

            }

        } catch (error) {

            showAlert(

                "Không thể kết nối máy chủ. Vui lòng thử lại.",

                "error"

            );

        } finally {

            if (!loginSucceeded) {

                setLoading(false);

            }

        }

    });


    // Khởi tạo trang đăng nhập

    initializeLogin();

});
