const list = document.getElementById('filterable');
if (list) {
  const search = document.querySelector('.filters input');
  const ready = document.getElementById('readyOnly');
  const categories = document.querySelectorAll('.category-buttons button');
  const select = document.getElementById('categorySelect');
  const scope = document.getElementById('scope');
  const pages = document.getElementById('pages');
  const prev = document.getElementById('prev');
  const next = document.getElementById('next');
  const pageSize = scope ? 6 : 12;
  const rows = Array.from(list.children, row => ({
    row, text: (row.querySelector('div').textContent + ' ' + row.dataset.category).toLocaleLowerCase('id-ID')
  }));
  let currentPage = 0;
  function show(page = 0) {
    const term = search.value.trim().toLocaleLowerCase('id-ID');
    const onlyReady = ready.getAttribute('aria-pressed') === 'true';
    const category = select?.value || '';
    categories.forEach(b => b.setAttribute('aria-pressed', String(b.dataset.category === category)));
    let count = 0;
    rows.forEach(({row, text}) => {
      const match = (!category || row.dataset.category === category) &&
        (!onlyReady || row.dataset.available === 'yes') && text.includes(term);
      row.hidden = !match || Math.floor(count / pageSize) !== page;
      if (match) count++;
    });
    currentPage = page;
    const total = Math.ceil(count / pageSize);
    pages.hidden = total <= 1;
    pages.querySelector('span').textContent = count ? (page + 1) + ' / ' + total : '';
    prev.disabled = page === 0;
    next.disabled = page + 1 >= total;
    document.getElementById('noMatches').hidden = count > 0;
  }
  search.addEventListener('input', () => show());
  ready.addEventListener('click', () => {
    ready.setAttribute('aria-pressed', String(ready.getAttribute('aria-pressed') !== 'true'));
    show();
  });
  categories.forEach(b => b.addEventListener('click', () => { select.value = b.dataset.category; show(); }));
  select?.addEventListener('change', () => show());
  scope?.addEventListener('change', () => {
    const params = new URLSearchParams({page:'dashboard', type:scope.value});
    if (search.value) params.set('q', search.value);
    location.search = params.toString();
  });
  prev.addEventListener('click', () => show(currentPage - 1));
  next.addEventListener('click', () => show(currentPage + 1));
  show();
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


