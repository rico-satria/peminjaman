function filterRows(query) {
  const normalizedQuery = query.trim().toLocaleLowerCase("id-ID");
  const availableOnly = document.querySelector('[data-availability="available"]')?.classList.contains("active");

  document.querySelectorAll("#filterable .catalog-card").forEach((card) => {
    const isMatch = card.innerText
      .toLocaleLowerCase("id-ID")
      .includes(normalizedQuery);
    card.hidden = !isMatch || (availableOnly && card.dataset.available !== "yes");
  });
}

document.querySelectorAll("[data-availability]").forEach((button) => {
  button.addEventListener("click", () => {
    document.querySelectorAll("[data-availability]").forEach((item) => item.classList.remove("active"));
    button.classList.add("active");
    filterRows(document.querySelector(".filters input")?.value || "");
  });
});

document.querySelectorAll("[data-loan-filter]").forEach((button) => {
  button.addEventListener("click", () => {
    document.querySelectorAll("[data-loan-filter]").forEach((item) => item.classList.remove("active"));
    button.classList.add("active");
    document.querySelectorAll("tr[data-loan-status]").forEach((row) => {
      const filter = button.dataset.loanFilter;
      row.hidden = filter === "menunggu" ? row.dataset.loanStatus !== "menunggu" :
        filter === "history" ? !["ditolak", "dikembalikan"].includes(row.dataset.loanStatus) : false;
    });
  });
});

document.querySelectorAll("[data-open-user-dialog]").forEach((button) => {
  button.addEventListener("click", () => {
    const dialog = document.getElementById(button.dataset.openUserDialog);
    if (dialog && !dialog.open) dialog.showModal();
  });
});

document.querySelectorAll("[data-close-user-dialog]").forEach((button) => {
  button.addEventListener("click", () => button.closest("dialog")?.close());
});

const sidebar = document.getElementById("sidebar");
const menuToggle = document.querySelector(".menu-toggle");

if (sidebar && menuToggle) {
  const scrim = document.createElement("button");
  scrim.type = "button";
  scrim.className = "sidebar-scrim";
  scrim.setAttribute("aria-label", "Tutup menu navigasi");
  document.body.appendChild(scrim);

  const setSidebarOpen = (isOpen) => {
    sidebar.classList.toggle("open", isOpen);
    scrim.classList.toggle("open", isOpen);
    menuToggle.setAttribute("aria-expanded", String(isOpen));
  };

  menuToggle.setAttribute("aria-label", "Buka menu navigasi");
  menuToggle.setAttribute("aria-controls", "sidebar");
  menuToggle.setAttribute("aria-expanded", "false");
  menuToggle.removeAttribute("onclick");
  menuToggle.addEventListener("click", () =>
    setSidebarOpen(!sidebar.classList.contains("open")),
  );
  scrim.addEventListener("click", () => setSidebarOpen(false));
  sidebar
    .querySelectorAll("a")
    .forEach((link) =>
      link.addEventListener("click", () => setSidebarOpen(false)),
    );

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") setSidebarOpen(false);
  });
}

const profile = document.querySelector(".profile");

if (profile) {
  const profileMenu = profile.querySelector(".profile-menu");

  profile.setAttribute("role", "button");
  profile.setAttribute("tabindex", "0");
  profile.setAttribute("aria-haspopup", "menu");
  profile.setAttribute("aria-expanded", "false");

  const setProfileOpen = (isOpen) => {
    profile.classList.toggle("open", isOpen);
    profile.setAttribute("aria-expanded", String(isOpen));
  };

  profile.addEventListener("click", (event) => {
    if (event.target.closest(".profile-menu")) return;
    event.stopPropagation();
    setProfileOpen(!profile.classList.contains("open"));
  });

  profile.addEventListener("keydown", (event) => {
    if (event.key === "Enter" || event.key === " ") {
      event.preventDefault();
      setProfileOpen(!profile.classList.contains("open"));
    }
    if (event.key === "Escape") {
      setProfileOpen(false);
      profile.focus();
    }
  });

  if (profileMenu) {
    profileMenu.setAttribute("role", "menu");
    profileMenu.querySelectorAll("a").forEach((link) => {
      link.setAttribute("role", "menuitem");
    });
  }

  document.addEventListener("click", (event) => {
    if (!profile.contains(event.target)) setProfileOpen(false);
  });
}
