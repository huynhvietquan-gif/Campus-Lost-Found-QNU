
document.addEventListener("DOMContentLoaded", async function () {

    const countdownElement =
        document.getElementById("countdown");

    const loginUrl = "/timkiemdothatlac/frontend/html/login.html";

    // Kiểm tra người dùng vừa đặt lại mật khẩu

    try {

        const response = await fetch(
            "/timkiemdothatlac/backend/php/reset-success.php",
            {
                credentials: "same-origin",
                cache: "no-store"
            }
        );

        const result = await response.json();

        if (!response.ok || !result.success) {

            window.location.replace(loginUrl);

            return;

        }

    } catch (error) {

        window.location.replace(loginUrl);

        return;

    }

    // Thời gian đếm ngược

    let seconds = 5;

    countdownElement.textContent = seconds;

    const timer = setInterval(function () {

        seconds--;

        countdownElement.textContent = seconds;

        if (seconds <= 0) {

            clearInterval(timer);

            window.location.replace(loginUrl);

        }

    }, 1000);

});
