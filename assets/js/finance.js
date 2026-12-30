(() => {
  const form = document.getElementById('expenseForm');
  const rowsEl = document.getElementById('expenseRows');
  const filterCat = document.getElementById('filterCategory');
  const filterSearch = document.getElementById('filterSearch');
  const splitMode = document.getElementById('splitMode');
  const customBox = document.getElementById('customGuestBox');
  const submitBtn = document.getElementById('submitExpenseBtn');
  const copyBtn = document.getElementById('copySummaryBtn');

  let state = null;

  const fmtMoney = (cents) =>
    new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format((cents || 0) / 100);

  const esc = (str) =>
    String(str ?? '').replace(/[&<>"']/g, (m) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));

  function showToast(msg) {
    const el = document.getElementById('nyeToast');
    document.getElementById('nyeToastBody').textContent = msg;
    bootstrap.Toast.getOrCreateInstance(el).show();
  }

  function render() {
    if (!state) return;

    document.getElementById('kpiTotal').textContent = fmtMoney(state.total_cents);
    document.getElementById('kpiAttending').textContent = String(state.attending_count);
    document.getElementById('kpiAvg').textContent = fmtMoney(state.avg_split_cents);

    const topEntry = Object.entries(state.category_totals || {})
      .sort((a, b) => b[1] - a[1])[0];
    document.getElementById('kpiTopCategory').textContent =
      topEntry && topEntry[1] > 0 ? `${topEntry[0]} (${fmtMoney(topEntry[1])})` : '—';

    const catVal = filterCat.value;
    const qVal = filterSearch.value.trim().toLowerCase();

    const filtered = (state.expenses || []).filter((e) => {
      const okCat = !catVal || e.category === catVal;
      const okQ = !qVal || e.title.toLowerCase().includes(qVal) || (e.notes || '').toLowerCase().includes(qVal);
      return okCat && okQ;
    });

    if (filtered.length === 0) {
      rowsEl.innerHTML = '<tr><td colspan="6" class="text-center text-secondary py-4">No expenses match.</td></tr>';
    } else {
      rowsEl.innerHTML = filtered.map((e) => `
        <tr>
          <td>
            <div class="fw-semibold">${esc(e.title)}</div>
            ${e.notes ? `<div class="small text-secondary">${esc(e.notes)}</div>` : ''}
          </td>
          <td><span class="badge text-bg-secondary">${esc(e.category)}</span></td>
          <td>${esc(e.paid_by_name || 'Unassigned')}</td>
          <td class="text-secondary small tabular-nums">${esc(e.expense_date)}</td>
          <td class="text-end fw-semibold tabular-nums">${fmtMoney(e.amount_cents)}</td>
          <td class="text-end">
            <button type="button" class="btn btn-sm btn-outline-danger del-expense" data-id="${e.id}">Delete</button>
          </td>
        </tr>
      `).join('');
    }

    const balancesEl = document.getElementById('guestBalances');
    balancesEl.innerHTML = (state.per_guest || []).map((g) => {
      const cls = g.net_cents > 0 ? 'text-success' : g.net_cents < 0 ? 'text-warning' : 'text-secondary';
      const label = g.net_cents > 0 ? `Gets ${fmtMoney(g.net_cents)}` : g.net_cents < 0 ? `Owes ${fmtMoney(-g.net_cents)}` : 'Settled';
      return `
        <div class="list-group-item d-flex justify-content-between align-items-center px-0">
          <div>
            <div class="fw-medium">${esc(g.name)}</div>
            <div class="small text-secondary tabular-nums">Paid ${fmtMoney(g.paid_cents)} · Owed ${fmtMoney(g.owed_cents)}</div>
          </div>
          <span class="fw-semibold tabular-nums ${cls}">${label}</span>
        </div>
      `;
    }).join('');

    const settleEl = document.getElementById('settlementList');
    if (!state.settlements || state.settlements.length === 0) {
      settleEl.innerHTML = '<div class="text-secondary">No pending transfers.</div>';
    } else {
      settleEl.innerHTML = state.settlements.map((s) => `
        <div class="py-1 border-bottom border-secondary-subtle tabular-nums">
          <strong>${esc(s.from_name)}</strong> → <strong>${esc(s.to_name)}</strong>: <span class="text-warning">${fmtMoney(s.amount_cents)}</span>
        </div>
      `).join('');
    }
  }

  async function loadSummary() {
    const res = await fetch(`api/finance_summary.php?event_id=${form.dataset.eventId}`);
    const json = await res.json();
    if (json.ok) {
      state = json.data;
      render();
    }
  }

  splitMode.addEventListener('change', () => {
    customBox.classList.toggle('d-none', splitMode.value !== 'custom_guests');
  });

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const fd = new FormData(form);
    const amountPesos = Number(fd.get('amount'));
    const amountCents = Math.round(amountPesos * 100);
    const guestIds = Array.from(document.querySelectorAll('.custom-guest-cb:checked')).map((cb) => Number(cb.value));

    submitBtn.disabled = true;
    try {
      const res = await fetch('api/add_expense.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          csrf_token: form.dataset.csrf, event_id: Number(form.dataset.eventId),
          title: fd.get('title'),
          category: fd.get('category'),
          amount_cents: amountCents,
          paid_by_guest_id: fd.get('paid_by_guest_id') || null,
          split_mode: fd.get('split_mode'),
          expense_date: fd.get('expense_date'),
          notes: fd.get('notes'),
          guest_ids: guestIds,
        }),
      });
      const json = await res.json();
      if (!json.ok) {
        showToast(json.error || 'Could not save expense.');
        return;
      }
      state = json.data;
      render();
      form.reset();
      customBox.classList.add('d-none');
      showToast('Expense added and splits updated.');
    } finally {
      submitBtn.disabled = false;
    }
  });

  rowsEl.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('.del-expense');
    if (!btn) return;
    const id = Number(btn.dataset.id);
    const res = await fetch('api/delete_expense.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ csrf_token: form.dataset.csrf, event_id: Number(form.dataset.eventId), id }),
    });
    const json = await res.json();
    if (json.ok) {
      state = json.data;
      render();
      showToast('Expense deleted.');
    }
  });

  filterCat.addEventListener('change', render);
  filterSearch.addEventListener('input', render);

  copyBtn.addEventListener('click', async () => {
    if (!state) return;
    const lines = [
      `NYE Total Spend: ${fmtMoney(state.total_cents)} (${state.attending_count} attending)`,
      ...(state.settlements || []).map((s) => `- ${s.from_name} pays ${s.to_name}: ${fmtMoney(s.amount_cents)}`),
    ];
    await navigator.clipboard.writeText(lines.join('\n'));
    showToast('Summary copied to clipboard.');
  });

  loadSummary();
})();
