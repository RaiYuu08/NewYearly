<?php
declare(strict_types=1);

require_once __DIR__ . '/config/finance_db.php';
require_once __DIR__ . '/includes/finance_helpers.php';

$pdo = getFinancePdo();
$summary = buildFinanceSummary($pdo);
$csrf = csrfToken();

$pageTitle = 'Expense Tracker — NewYearly';
$activeNav = 'expenses';
require __DIR__ . '/includes/ui_header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h1 class="h3 mb-1">Expense Tracker &amp; Splits</h1>
    <p class="text-secondary mb-0">Running totals, exact per-guest shares, and simplified settlements.</p>
  </div>
  <button id="copySummaryBtn" type="button" class="btn btn-outline-warning btn-sm">Copy Group Summary</button>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card nye-card p-3">
      <div class="text-secondary small">Total Spend</div>
      <div id="kpiTotal" class="fs-4 fw-bold tabular-nums nye-accent">&#8369;0.00</div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card nye-card p-3">
      <div class="text-secondary small">Attending Guests</div>
      <div id="kpiAttending" class="fs-4 fw-bold tabular-nums">0</div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card nye-card p-3">
      <div class="text-secondary small">Avg. Split / Guest</div>
      <div id="kpiAvg" class="fs-4 fw-bold tabular-nums">&#8369;0.00</div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card nye-card p-3">
      <div class="text-secondary small">Top Category</div>
      <div id="kpiTopCategory" class="fs-5 fw-bold text-truncate">—</div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card nye-card p-3 mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h5 mb-0">Expenses</h2>
        <div class="d-flex gap-2">
          <select id="filterCategory" class="form-select form-select-sm" style="width:auto;">
            <option value="">All Categories</option>
            <option value="Food & Drinks">Food &amp; Drinks</option>
            <option value="Venue">Venue</option>
            <option value="Decor">Decor</option>
            <option value="Activities">Activities</option>
            <option value="Other">Other</option>
          </select>
          <input id="filterSearch" type="search" class="form-control form-control-sm" placeholder="Search item...">
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-dark table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>Item</th>
              <th>Category</th>
              <th>Paid By</th>
              <th>Date</th>
              <th class="text-end">Amount</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody id="expenseRows"></tbody>
        </table>
      </div>
    </div>

    <div class="row g-3">
      <div class="col-md-6">
        <div class="card nye-card p-3 h-100">
          <h2 class="h6 mb-3">Per-Guest Balances</h2>
          <div id="guestBalances" class="list-group list-group-flush"></div>
        </div>
      </div>
      <div class="col-md-6">
        <div class="card nye-card p-3 h-100">
          <h2 class="h6 mb-3">Simplified Settlements</h2>
          <div id="settlementList" class="small"></div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card nye-card p-3 sticky-top" style="top: 5rem;">
      <h2 class="h5 mb-3">Add Expense</h2>
      <form id="expenseForm" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <div class="mb-3">
          <label class="form-label">Title</label>
          <input type="text" name="title" class="form-control" required placeholder="e.g., Sparklers & Grill Pack">
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label">Amount (&#8369;)</label>
            <input type="number" name="amount" class="form-control tabular-nums" step="0.01" min="0.01" required>
          </div>
          <div class="col-6">
            <label class="form-label">Category</label>
            <select name="category" class="form-select">
              <option value="Food & Drinks">Food &amp; Drinks</option>
              <option value="Venue">Venue</option>
              <option value="Decor">Decor</option>
              <option value="Activities">Activities</option>
              <option value="Other">Other</option>
            </select>
          </div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label">Paid By</label>
            <select name="paid_by_guest_id" class="form-select">
              <option value="">Unassigned</option>
              <?php foreach ($summary['guests'] as $g): ?>
                <option value="<?= (int)$g['id'] ?>"><?= htmlspecialchars($g['name'], ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label">Date</label>
            <input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>">
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label">Split Mode</label>
          <select id="splitMode" name="split_mode" class="form-select">
            <option value="equal_attending">Equal among attending guests</option>
            <option value="custom_guests">Custom selected guests</option>
          </select>
        </div>

        <div id="customGuestBox" class="mb-3 d-none border rounded p-2">
          <div class="small text-secondary mb-1">Select guests to split:</div>
          <?php foreach ($summary['guests'] as $g): ?>
            <div class="form-check">
              <input class="form-check-input custom-guest-cb" type="checkbox" value="<?= (int)$g['id'] ?>" id="cg_<?= (int)$g['id'] ?>">
              <label class="form-check-label" for="cg_<?= (int)$g['id'] ?>">
                <?= htmlspecialchars($g['name'], ENT_QUOTES, 'UTF-8') ?>
              </label>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="mb-3">
          <label class="form-label">Notes (optional)</label>
          <input type="text" name="notes" class="form-control" maxlength="255" placeholder="Receipt ref or details">
        </div>

        <button id="submitExpenseBtn" type="submit" class="btn btn-warning w-100 fw-semibold">Save Expense</button>
      </form>
    </div>
  </div>
</div>

<script src="assets/js/finance.js"></script>
<?php require __DIR__ . '/includes/ui_footer.php'; ?>
