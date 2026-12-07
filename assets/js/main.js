document.addEventListener("DOMContentLoaded", function () {
  // Mobile sidebar open/close
  const sidebar = document.getElementById("sidebar");
  const overlay = document.getElementById("sidebarOverlay");
  const toggleBtn = document.getElementById("sidebarToggle");

  function toggleSidebar() {
    sidebar.classList.toggle("show");
    overlay.classList.toggle("show");
  }
  if (sidebar && overlay && toggleBtn) {
    toggleBtn.addEventListener("click", toggleSidebar);
    overlay.addEventListener("click", toggleSidebar);
  }

  // Show / hide password on the login page
  const pwInput = document.getElementById("password");
  const pwBtn = document.getElementById("togglePassword");
  if (pwInput && pwBtn) {
    pwBtn.addEventListener("click", function () {
      const show = pwInput.type === "password";
      pwInput.type = show ? "text" : "password";
      pwBtn.innerHTML = show
        ? '<i class="fa-solid fa-eye-slash"></i>'
        : '<i class="fa-solid fa-eye"></i>';
    });
  }

  // Auto-close success/error messages after 4 seconds
  document.querySelectorAll(".alert-auto").forEach(function (a) {
    setTimeout(function () {
      bootstrap.Alert.getOrCreateInstance(a).close();
    }, 4000);
  });

  // ----- Add/Edit modal (shared by all management pages) -----
  const formModal = document.getElementById("formModal");
  if (formModal) {
    formModal.addEventListener("show.bs.modal", function (ev) {
      const btn = ev.relatedTarget;
      const form = formModal.querySelector("form");
      const rec =
        btn && btn.dataset.record ? JSON.parse(btn.dataset.record) : {};
      const isEdit = !!rec.id;

      form.reset();
      form.querySelector('[name="action"]').value = isEdit ? "edit" : "add";
      form.querySelector('[name="id"]').value = rec.id || "";
      Object.keys(rec).forEach(function (k) {
        const field = form.querySelector('[name="' + k + '"]');
        if (field && k !== "action") field.value = rec[k];
      });

      formModal.querySelector(".modal-title").textContent =
        (isEdit ? "Edit " : "Add ") + formModal.dataset.entity;
      const pw = form.querySelector('[name="password"]');
      if (pw) pw.required = !isEdit; // password is optional when editing
      formModal.querySelectorAll("[data-edit-only]").forEach(function (el) {
        el.classList.toggle("d-none", !isEdit);
      });
    });
  }

  // ----- Delete confirmation modal -----
  const deleteModal = document.getElementById("deleteModal");
  if (deleteModal) {
    deleteModal.addEventListener("show.bs.modal", function (ev) {
      deleteModal.querySelector('[name="id"]').value =
        ev.relatedTarget.dataset.id;
      document.getElementById("deleteName").textContent =
        ev.relatedTarget.dataset.name;
    });
  }
});
