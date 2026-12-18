const availability = document.getElementById('readyOnly');
function filterRows(query) {
  const term = query.trim().toLocaleLowerCase('id-ID');
  const onlyReady = availability.getAttribute('aria-pressed') === 'true';
  let count = 0;
  document.querySelectorAll('#filterable .asset-line').forEach(row => {
    row.hidden = (onlyReady && row.dataset.available !== 'yes') ||
      !row.textContent.toLocaleLowerCase('id-ID').includes(term);
    if (!row.hidden) count++;
  });
  document.getElementById('noMatches').hidden = count > 0;
}
if (availability) {
  filterRows(document.querySelector('.filters input').value);
  availability.addEventListener('click', () => {
    const pressed = availability.getAttribute('aria-pressed') === 'true';
    availability.setAttribute('aria-pressed', String(!pressed));
    filterRows(document.querySelector('.filters input').value);
  });
}

document.addEventListener('click', event => {
  document.querySelectorAll('.fly[open]').forEach(menu => {
    if (!menu.contains(event.target)) menu.open = false;
  });
});
document.addEventListener('keydown', event => {
  if (event.key !== 'Escape') return;
  document.querySelectorAll('.fly[open]').forEach(menu => {
    menu.open = false;
    menu.querySelector('summary').focus();
  });
});

// Use the same headings for stacked rows on narrow screens.
document.querySelectorAll('.table-wrap table').forEach(table => {
  const headings = [...table.querySelectorAll('thead th')].map(th => th.textContent.trim());
  if (!headings.length) return;
  table.querySelectorAll('tbody tr').forEach(row => {
    [...row.cells].forEach((cell, i) => { cell.dataset.heading = headings[i] || ''; });
  });
  table.classList.add('responsive');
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


const railButton = document.getElementById('railButton');
if (railButton) {
  const rail = railButton.closest('.rail');
  function expandMenu(open) {
    rail.classList.toggle('expanded', open);
    railButton.setAttribute('aria-expanded', String(open));
    railButton.setAttribute('aria-label', open ? 'Tutup menu' : 'Perluas menu');
  }
  railButton.addEventListener('click', () => expandMenu(!rail.classList.contains('expanded')));
  document.addEventListener('click', e => { if (!rail.contains(e.target)) expandMenu(false); });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && rail.classList.contains('expanded')) {
      expandMenu(false);
      railButton.focus();
    }
  });
}
