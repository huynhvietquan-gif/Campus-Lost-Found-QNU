window.initProfilePage = async function (root, signal, renderUser) {
  const form = root.querySelector("form");
  const file = root.querySelector("#profileFile");
  const preview = root.querySelector("#profilePreview");
  const message = root.querySelector("#profileMessage");
  const save = root.querySelector("#profileSave");
  const cancel = root.querySelector("#profileCancel");

  let original;
  let token;
  let objectUrl;

  const fields = ["full_name", "student_code", "email", "phone", "role"];

  const API_URL = "/timkiemdothatlac/backend/php/profile.php";

  const BASE_URL = "/timkiemdothatlac/";

  // 1. Hiển thị thông báo
  function notify(text, error = false) {
    message.textContent = text;
    message.classList.toggle("error", error);
  }

  // 2. Giải phóng ảnh xem trước
  function release() {
    if (objectUrl) {
      URL.revokeObjectURL(objectUrl);
      objectUrl = null;
    }
  }

  signal.addEventListener("abort", release, {
    once: true,
  });

  // 3. Khôi phục thông tin hồ sơ
  function reset() {
    release();
    form.reset();

    fields.forEach(function (key) {
      root.querySelector("#pf_" + key).value =
        key === "role" ? "Sinh viên" : (original[key] ?? "");
    });

    preview.hidden = !original.avatar;

    if (original.avatar) {
      preview.src = new URL(
        original.avatar,
        new URL(BASE_URL, location.origin),
      ).href;
    } else {
      preview.removeAttribute("src");
    }
  }

  // 4. Gọi API
  async function request(options) {
    const response = await fetch(API_URL, {
      credentials: "same-origin",
      cache: "no-store",
      ...options,
    });

    if (response.status === 401) {
      location.replace(BASE_URL + "frontend/html/login.html");

      throw new Error("Phiên đăng nhập hết hạn.");
    }

    const data = await response.json();

    if (!response.ok || !data.success) {
      throw new Error(data.message || "Không thể xử lý hồ sơ.");
    }

    return data;
  }

  // 5. Tải thông tin người dùng
  save.disabled = true;
  cancel.disabled = true;
  file.disabled = true;

  const data = await request({ signal });

  if (signal.aborted) {
    return;
  }

  original = data.user;
  token = data.csrf_token;

  reset();

  save.disabled = false;
  cancel.disabled = false;
  file.disabled = false;

  // 6. Chọn ảnh đại diện
  file.addEventListener("change", function () {
    const selected = file.files[0];

    if (!selected) {
      return;
    }

    const allowedTypes = ["image/jpeg", "image/png"];

    if (!allowedTypes.includes(selected.type) || selected.size > 2097152) {
      file.value = "";

      release();

      preview.hidden = !original.avatar;

      if (original.avatar) {
        preview.src = BASE_URL + original.avatar;
      }

      notify("Ảnh phải là JPG hoặc PNG, tối đa 2MB.", true);

      return;
    }

    release();

    objectUrl = URL.createObjectURL(selected);

    preview.src = objectUrl;
    preview.hidden = false;

    notify("");
  });

  // 7. Hủy thay đổi
  cancel.addEventListener("click", function () {
    reset();

    notify("Đã hủy thay đổi.");
  });

  // 8. Lưu thông tin hồ sơ
  form.addEventListener("submit", async function (event) {
    event.preventDefault();
    if (changingPassword || save.disabled) {
      return;
    }

    const body = new FormData(form);

    body.append("csrf_token", token);

    save.disabled = true;
    cancel.disabled = true;
    file.disabled = true;

    try {
      const result = await request({
        method: "POST",
        body: body,
        signal: signal,
      });

      if (signal.aborted) {
        return;
      }

      original = result.user;

      reset();

      // Đồng bộ thông tin trên Trang chủ
      renderUser(original);

      notify(result.message);
    } catch (error) {
      if (!signal.aborted) {
        notify(error.message, true);
      }
    } finally {
      save.disabled = false;
      cancel.disabled = false;
      file.disabled = false;
    }
  });
  // ==========================================
  // 9. ĐỔI MẬT KHẨU
  // ==========================================

  const passwordForm = root.querySelector("#profilePasswordForm");

  const passwordSubmit = root.querySelector("#profilePasswordSubmit");

  const passwordMessage = root.querySelector("#profilePasswordMessage");

  let changingPassword = false;

  function showPasswordMessage(text, error = false) {
    passwordMessage.textContent = text;

    passwordMessage.classList.toggle("error", error);
  }

  passwordForm.addEventListener("reset", function () {
    showPasswordMessage("");
  });

  passwordForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    if (changingPassword || save.disabled) {
      return;
    }

    if (changingPassword || save.disabled || signal.aborted) {
      return;
    }

    const currentPassword = passwordForm.elements.current_password.value;

    const newPassword = passwordForm.elements.new_password.value;

    const confirmPassword = passwordForm.elements.confirm_password.value;

    if (!currentPassword) {
      showPasswordMessage("Vui lòng nhập mật khẩu hiện tại.", true);

      return;
    }

    if (
      Array.from(newPassword).length < 8 ||
      new TextEncoder().encode(newPassword).length > 72
    ) {
      showPasswordMessage(
        "Mật khẩu mới phải có ít nhất 8 ký tự " + "và không vượt quá 72 byte.",
        true,
      );

      return;
    }

    if (newPassword !== confirmPassword) {
      showPasswordMessage("Mật khẩu xác nhận không khớp.", true);

      return;
    }

    if (currentPassword === newPassword) {
      showPasswordMessage("Mật khẩu mới phải khác mật khẩu hiện tại.", true);

      return;
    }

    const body = new FormData(passwordForm);

    body.set("action", "change_password");

    body.set("csrf_token", token);

    changingPassword = true;

    passwordSubmit.disabled = true;

    save.disabled = true;

    passwordSubmit.textContent = "Đang xử lý...";

    showPasswordMessage("");

    try {
      const result = await request({
        method: "POST",

        body: body,

        signal: signal,
      });

      if (signal.aborted) {
        return;
      }

      // Đồng bộ CSRF Token mới.

      if (result.csrf_token) {
        token = result.csrf_token;
      }

      passwordForm.reset();

      showPasswordMessage(result.message || "Đổi mật khẩu thành công.");
    } catch (error) {
      if (!signal.aborted) {
        showPasswordMessage(error.message || "Không thể đổi mật khẩu.", true);
      }
    } finally {
      changingPassword = false;

      passwordSubmit.disabled = false;

      save.disabled = false;

      passwordSubmit.textContent = "Đổi mật khẩu";
    }
  });
};
