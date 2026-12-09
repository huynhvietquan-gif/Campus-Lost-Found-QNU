
// ==========================================
// 1. KHỞI TẠO TRANG
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    const form =
        document.getElementById("registerForm");

    const fullName =
        document.getElementById("fullName");

    const studentCode =
        document.getElementById("studentCode");

    const email =
        document.getElementById("email");

    const password =
        document.getElementById("password");

    const confirmPassword =
        document.getElementById("confirmPassword");

    const agreeTerms =
        document.getElementById("agreeTerms");

    const submitButton =
        document.getElementById("submitButton");

    const buttonText =
        document.getElementById("buttonText");

    const loadingSpinner =
        document.getElementById("loadingSpinner");

    const alertMessage =
        document.getElementById("alertMessage");

    let csrfToken = "";

    let completed = false;


    // ======================================
    // 2. HIỂN THỊ THÔNG BÁO
    // ======================================

    function showAlert(message, type) {

        alertMessage.textContent = message;

        alertMessage.className =
            "alert-message " + type;

        alertMessage.hidden = false;

    }


    // ======================================
    // 3. HIỂN THỊ LỖI TỪNG TRƯỜNG
    // ======================================

    function setError(input, message) {

        const errorElement =
            document.getElementById(
                input.id + "Error"
            );

        errorElement.textContent = message;

        input.classList.toggle(
            "is-invalid",
            message !== ""
        );

        input.setAttribute(
            "aria-invalid",
            String(message !== "")
        );

        input.setAttribute(
            "aria-describedby",
            errorElement.id
        );

    }


    // ======================================
    // 4. LẤY TOKEN CSRF TỪ PHP
    // ======================================

    async function initialize() {

        try {

            const response = await fetch(
                "/timkiemdothatlac/backend/php/register.php",
                {
                    method: "GET",
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );

            const result = await response.json();

            if (!response.ok || !result.csrf_token) {

                throw new Error("Lỗi khởi tạo");

            }

            csrfToken = result.csrf_token;

            submitButton.disabled = false;

        } catch (error) {

            console.error(error);

            showAlert(
                "Không thể kết nối hệ thống. "
                + "Vui lòng tải lại trang.",
                "error"
            );

        }

    }


    // ======================================
    // 5. KIỂM TRA HỌ VÀ TÊN
    // ======================================

    function validateFullName() {

        const value = fullName.value.trim();

        if (value === "") {

            setError(
                fullName,
                "Vui lòng nhập họ và tên."
            );

            return false;

        }

        if (Array.from(value).length < 2) {

            setError(
                fullName,
                "Họ tên phải có ít nhất 2 ký tự."
            );

            return false;

        }

        if (
            !/^[\p{L}\p{M} .'-]+$/u.test(value)
            || !/\p{L}/u.test(value)
        ) {

            setError(
                fullName,
                "Họ tên không đúng định dạng."
            );

            return false;

        }

        setError(fullName, "");

        return true;

    }


    // ======================================
    // 6. KIỂM TRA MÃ SỐ SINH VIÊN
    // ======================================

    function validateStudentCode() {

        const value = studentCode.value.trim();

        if (!/^[0-9]{6,30}$/.test(value)) {

            setError(
                studentCode,
                "MSSV phải gồm từ 6 đến 30 chữ số."
            );

            return false;

        }

        setError(studentCode, "");

        return true;

    }


    // ======================================
    // 7. KIỂM TRA EMAIL
    // ======================================

    function validateEmail() {

        const value =
            email.value.trim().toLowerCase();

        const pattern =
            /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        if (!pattern.test(value)) {

            setError(
                email,
                "Vui lòng nhập email hợp lệ."
            );

            return false;

        }

        if (!value.endsWith("@st.qnu.edu.vn")) {

            setError(
                email,
                "Vui lòng sử dụng email @st.qnu.edu.vn."
            );

            return false;

        }

        setError(email, "");

        return true;

    }


    // ======================================
    // 8. KIỂM TRA MẬT KHẨU
    // ======================================

    function validatePassword() {

        const value = password.value;

        if (Array.from(value).length < 8) {

            setError(
                password,
                "Mật khẩu phải có ít nhất 8 ký tự."
            );

            return false;

        }

        if (
            new TextEncoder().encode(value).length > 72
        ) {

            setError(
                password,
                "Mật khẩu không được vượt quá 72 byte."
            );

            return false;

        }

        setError(password, "");

        return true;

    }


    // ======================================
    // 9. KIỂM TRA MẬT KHẨU XÁC NHẬN
    // ======================================

    function validateConfirmPassword() {

        if (confirmPassword.value === "") {

            setError(
                confirmPassword,
                "Vui lòng xác nhận mật khẩu."
            );

            return false;

        }

        if (
            confirmPassword.value !== password.value
        ) {

            setError(
                confirmPassword,
                "Mật khẩu xác nhận không khớp."
            );

            return false;

        }

        setError(confirmPassword, "");

        return true;

    }


    // ======================================
    // 10. KIỂM TRA ĐIỀU KHOẢN
    // ======================================

    function validateTerms() {

        if (!agreeTerms.checked) {

            setError(
                agreeTerms,
                "Bạn cần đồng ý với điều khoản sử dụng."
            );

            return false;

        }

        setError(agreeTerms, "");

        return true;

    }


    // ======================================
    // 11. KIỂM TRA TOÀN BỘ FORM
    // ======================================

    function validateForm() {

        const results = [

            validateFullName(),

            validateStudentCode(),

            validateEmail(),

            validatePassword(),

            validateConfirmPassword(),

            validateTerms()

        ];

        return results.every(
            result => result === true
        );

    }


    // ======================================
    // 12. HIỆN VÀ ẨN MẬT KHẨU
    // ======================================

    const toggleButtons =
        document.querySelectorAll(".toggle-password");

    toggleButtons.forEach(function (button) {

        button.addEventListener("click", function () {

            const input =
                document.getElementById(
                    button.dataset.target
                );

            const visible =
                input.type === "password";

            input.type = visible
                ? "text"
                : "password";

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
                visible
                    ? "Ẩn mật khẩu"
                    : "Hiện mật khẩu"
            );

        });

    });


    // ======================================
    // 13. XÓA LỖI KHI NHẬP LẠI
    // ======================================

    const fields = [

        fullName,

        studentCode,

        email,

        password,

        confirmPassword

    ];

    fields.forEach(function (input) {

        input.addEventListener("input", function () {

            setError(input, "");

            alertMessage.hidden = true;

        });

    });

    agreeTerms.addEventListener(
        "change",
        validateTerms
    );


    // ======================================
    // 14. KIỂM TRA KHI RỜI Ô NHẬP
    // ======================================

    fullName.addEventListener(
        "blur",
        validateFullName
    );

    studentCode.addEventListener(
        "blur",
        validateStudentCode
    );

    email.addEventListener(
        "blur",
        validateEmail
    );

    password.addEventListener(
        "blur",
        validatePassword
    );

    confirmPassword.addEventListener(
        "blur",
        validateConfirmPassword
    );


    // ======================================
    // 15. HỘP THOẠI ĐIỀU KHOẢN
    // ======================================

    document.querySelectorAll(
        "[data-dialog]"
    ).forEach(function (button) {

        button.addEventListener("click", function () {

            const dialog =
                document.getElementById(
                    button.dataset.dialog
                );

            dialog.showModal();

        });

    });

    document.querySelectorAll(
        ".close-dialog"
    ).forEach(function (button) {

        button.addEventListener("click", function () {

            button.closest("dialog").close();

        });

    });


    // ======================================
    // 16. TRẠNG THÁI ĐANG XỬ LÝ
    // ======================================

    function setLoading(loading) {

        submitButton.disabled =
            loading || completed;

        loadingSpinner.hidden = !loading;

        buttonText.textContent = loading
            ? "Đang đăng ký..."
            : "Đăng ký";

    }


    // ======================================
    // 17. GỬI DỮ LIỆU ĐẾN PHP
    // ======================================

    form.addEventListener("submit", async function (event) {

        event.preventDefault();

        if (
            submitButton.disabled
            || !csrfToken
            || completed
        ) {

            return;

        }

        alertMessage.hidden = true;

        if (!validateForm()) {

            const invalid =
                form.querySelector(".is-invalid");

            if (invalid) {

                invalid.focus();

            }

            return;

        }

        const formData = new FormData(form);

        formData.set(
            "csrf_token",
            csrfToken
        );

        setLoading(true);

        try {

            const response = await fetch(
                "/timkiemdothatlac/backend/php/register.php",
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin"
                }
            );

            const result = await response.json();


            // Đăng ký thành công

            if (response.ok && result.success) {

                completed = true;

                showAlert(
                    result.message,
                    "success"
                );

                form.reset();

                fields.forEach(function (input) {

                    input.disabled = true;

                });

                agreeTerms.disabled = true;

                setTimeout(function () {

                    window.location.replace(
                        "/timkiemdothatlac/frontend/html/login.html"
                    );

                }, 2000);

                return;

            }


            // Xử lý lỗi từ PHP

            if (result.errors) {

                const fieldMap = {

                    full_name: fullName,

                    student_code: studentCode,

                    email: email,

                    password: password,

                    confirm_password: confirmPassword,

                    agree_terms: agreeTerms

                };

                Object.keys(result.errors).forEach(
                    function (key) {

                        if (fieldMap[key]) {

                            setError(
                                fieldMap[key],
                                result.errors[key]
                            );

                        }

                    }
                );

            }

            showAlert(
                result.message
                || "Đăng ký không thành công.",
                "error"
            );

        } catch (error) {

            console.error(error);

            showAlert(
                "Không thể kết nối máy chủ. "
                + "Vui lòng thử lại.",
                "error"
            );

        } finally {

            setLoading(false);

            if (completed) {

                buttonText.textContent =
                    "Đăng ký thành công";

            }

        }

    });


    // ======================================
    // 18. KHỞI CHẠY TRANG ĐĂNG KÝ
    // ======================================

    initialize();

});
