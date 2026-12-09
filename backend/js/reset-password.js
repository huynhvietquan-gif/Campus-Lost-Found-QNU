console.log("RESET JS VERSION 2");
document.addEventListener("DOMContentLoaded", function () {

    // 1. Khởi tạo thành phần HTML

    const form =
        document.getElementById("resetForm");

    const password =
        document.getElementById("password");

    const confirmPassword =
        document.getElementById("confirmPassword");

    const alertMessage =
        document.getElementById("alertMessage");

    const submitButton =
        document.getElementById("submitButton");

    const retryContainer =
        document.getElementById("retryContainer");

    let csrfToken = "";


    // ========================================
// 2. LẤY TOKEN TỪ LIÊN KẾT EMAIL
// ========================================

// Lấy token từ phần query string

const params = new URLSearchParams(
    window.location.search
);


// Lấy token từ phần fragment

const hashParams = new URLSearchParams(
    window.location.hash.substring(1)
);


// Xác định token khôi phục mật khẩu

const token = (
    params.get("token") ||
    hashParams.get("token") ||
    ""
).trim();


// Kiểm tra token phục vụ quá trình debug

console.log("Có token:", Boolean(token));

console.log("Độ dài token:", token.length);

    // 3. Hiển thị thông báo

    function showAlert(message) {

        alertMessage.textContent = message;

        alertMessage.hidden = false;

    }


    // 4. Kiểm tra liên kết khôi phục

    async function initialize() {

        if (!/^[a-f0-9]{64}$/.test(token)) {

            showAlert("Liên kết khôi phục không hợp lệ.");

            retryContainer.hidden = false;

            return;

        }

        try {

            const response = await fetch(
                "/timkiemdothatlac/backend/php/reset-password.php",
                {
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );

            const data = await response.json();

            if (!response.ok || !data.csrf_token) {

                throw new Error("Lỗi khởi tạo.");

            }

            csrfToken = data.csrf_token;

            const formData = new FormData();

            formData.append("action", "validate");

            formData.append("token", token);

            formData.append("csrf_token", csrfToken);

            const check = await fetch(
                "/timkiemdothatlac/backend/php/reset-password.php",
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin"
                }
            );

            const result = await check.json();

            if (check.ok && result.success) {

                form.hidden = false;

            } else {

                showAlert(result.message);

                retryContainer.hidden = false;

            }

        } catch (error) {

            showAlert("Không thể kết nối hệ thống.");

            retryContainer.hidden = false;

        }

    }


    // 5. Hiện hoặc ẩn mật khẩu

    const toggleButtons =
        document.querySelectorAll(".toggle-password");

    toggleButtons.forEach(function (button) {

        button.addEventListener("click", function () {

            const input = document.getElementById(
                button.dataset.target
            );

            const visible = input.type === "password";

            input.type = visible ? "text" : "password";

            button.classList.toggle(
                "is-visible",
                visible
            );

            button.setAttribute(
                "aria-pressed",
                String(visible)
            );

            button.setAttribute(
                "aria-label",
                visible ? "Ẩn mật khẩu" : "Hiện mật khẩu"
            );

        });

    });


    // 6. Hiển thị lỗi từng trường

    function setError(input, message) {

        document.getElementById(
            input.id + "Error"
        ).textContent = message;

        input.classList.toggle(
            "is-invalid",
            message !== ""
        );

    }


    // 7. Kiểm tra mật khẩu

    function validateForm() {

        setError(password, "");

        setError(confirmPassword, "");

        let valid = true;

        if (Array.from(password.value).length < 8) {

            setError(
                password,
                "Mật khẩu phải có ít nhất 8 ký tự."
            );

            valid = false;

        }

        if (
            new TextEncoder().encode(password.value).length > 72
        ) {

            setError(
                password,
                "Mật khẩu không được vượt quá 72 byte."
            );

            valid = false;

        }

        if (confirmPassword.value === "") {

            setError(
                confirmPassword,
                "Vui lòng xác nhận mật khẩu."
            );

            valid = false;

        } else if (password.value !== confirmPassword.value) {

            setError(
                confirmPassword,
                "Mật khẩu xác nhận không khớp."
            );

            valid = false;

        }

        return valid;

    }

    [password, confirmPassword].forEach(function (input) {

        input.addEventListener("input", function () {

            setError(input, "");

            alertMessage.hidden = true;

        });

    });


    // 8. Gửi yêu cầu đặt lại mật khẩu

    form.addEventListener("submit", async function (event) {

        event.preventDefault();

        if (submitButton.disabled) {

            return;

        }

        if (!validateForm()) {

            return;

        }

        const formData = new FormData();

        formData.append("action", "reset");

        formData.append("token", token);

        formData.append("csrf_token", csrfToken);

        formData.append("password", password.value);

        formData.append(
            "confirm_password",
            confirmPassword.value
        );

        submitButton.disabled = true;

        submitButton.textContent = "Đang xử lý...";

        alertMessage.hidden = true;

        try {

            const response = await fetch(
                "/timkiemdothatlac/backend/php/reset-password.php",
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin"
                }
            );

            const result = await response.json();

            if (response.ok && result.success) {

                form.reset();

                window.location.replace(
                    "/timkiemdothatlac/frontend/html/reset-success.html"
                );

            } else {

                showAlert(result.message);

                if (response.status === 410) {

                    form.hidden = true;

                    retryContainer.hidden = false;

                }

            }

        } catch (error) {

            showAlert("Không thể kết nối máy chủ.");

        } finally {

            submitButton.disabled = false;

            submitButton.textContent = "Đặt lại mật khẩu";

        }

    });

    initialize();

});
