<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function csrfToken(): string
{
    if (empty($_SESSION['finance_csrf'])) {
        $_SESSION['finance_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['finance_csrf'];
}

function verifyCsrf(?string $token): bool
{
    return is_string($token)
        && !empty($_SESSION['finance_csrf'])
        && hash_equals($_SESSION['finance_csrf'], $token);
}

function computeExactSplits(int $amountCents, array $guestIds): array
{
    $ids = array_values(array_unique(array_map('intval', $guestIds)));
    sort($ids, SORT_NUMERIC);
    $count = count($ids);

    if ($count === 0 || $amountCents <= 0) {
        return [];
    }

    $base = intdiv($amountCents, $count);
    $rem  = $amountCents % $count;

    $splits = [];
    foreach ($ids as $idx => $gid) {
        $splits[$gid] = $base + ($idx < $rem ? 1 : 0);
    }
    return $splits;
}

function computeSettlements(array $perGuest): array
{
    $debtors = [];
    $creditors = [];

    foreach ($perGuest as $row) {
        $net = (int)$row['net_cents'];
        if ($net < 0) {
            $debtors[] = ['id' => (int)$row['guest_id'], 'name' => (string)$row['name'], 'amt' => -$net];
        } elseif ($net > 0) {
            $creditors[] = ['id' => (int)$row['guest_id'], 'name' => (string)$row['name'], 'amt' => $net];
        }
    }

    $transfers = [];
    $i = 0;
    $j = 0;

    while ($i < count($debtors) && $j < count($creditors)) {
        $pay = min($debtors[$i]['amt'], $creditors[$j]['amt']);
        if ($pay > 0) {
            $transfers[] = [
                'from_guest_id' => $debtors[$i]['id'],
                'from_name'     => $debtors[$i]['name'],
                'to_guest_id'   => $creditors[$j]['id'],
                'to_name'       => $creditors[$j]['name'],
                'amount_cents'  => $pay,
            ];
            $debtors[$i]['amt']   -= $pay;
            $creditors[$j]['amt'] -= $pay;
        }
        if ($debtors[$i]['amt'] === 0) {
            $i++;
        }
        if ($creditors[$j]['amt'] === 0) {
            $j++;
        }
    }

    return $transfers;
}

function buildFinanceSummary(PDO $pdo): array
{
    $guests = $pdo->query("SELECT id, name, is_attending FROM guests ORDER BY name ASC")->fetchAll();
    $attendingIds = [];
    $perGuest = [];

    foreach ($guests as $g) {
        $gid = (int)$g['id'];
        if ((int)$g['is_attending'] === 1) {
            $attendingIds[] = $gid;
        }
        $perGuest[$gid] = [
            'guest_id'     => $gid,
            'name'         => $g['name'],
            'is_attending' => (int)$g['is_attending'] === 1,
            'paid_cents'   => 0,
            'owed_cents'   => 0,
            'net_cents'    => 0,
        ];
    }

    $expenses = $pdo->query("
        SELECT e.id, e.title, e.category, e.amount_cents, e.paid_by_guest_id,
               e.split_mode, e.expense_date, e.notes, g.name AS paid_by_name
        FROM expenses e
        LEFT JOIN guests g ON g.id = e.paid_by_guest_id
        ORDER BY e.expense_date DESC, e.id DESC
    ")->fetchAll();

    $splitsRows = $pdo->query("SELECT expense_id, guest_id, share_cents FROM expense_splits")->fetchAll();
    $splitsByExpense = [];
    foreach ($splitsRows as $sr) {
        $eid = (int)$sr['expense_id'];
        $gid = (int)$sr['guest_id'];
        $amt = (int)$sr['share_cents'];
        $splitsByExpense[$eid][] = ['guest_id' => $gid, 'share_cents' => $amt];
        if (isset($perGuest[$gid])) {
            $perGuest[$gid]['owed_cents'] += $amt;
        }
    }

    $totalCents = 0;
    $categoryTotals = [
        'Food & Drinks' => 0,
        'Venue'         => 0,
        'Decor'         => 0,
        'Activities'    => 0,
        'Other'         => 0,
    ];

    foreach ($expenses as &$exp) {
        $amt = (int)$exp['amount_cents'];
        $eid = (int)$exp['id'];
        $payerId = $exp['paid_by_guest_id'] !== null ? (int)$exp['paid_by_guest_id'] : null;

        $exp['amount_cents'] = $amt;
        $exp['splits'] = $splitsByExpense[$eid] ?? [];

        $totalCents += $amt;
        $cat = $exp['category'];
        $categoryTotals[$cat] = ($categoryTotals[$cat] ?? 0) + $amt;

        if ($payerId !== null && isset($perGuest[$payerId])) {
            $perGuest[$payerId]['paid_cents'] += $amt;
        }
    }
    unset($exp);

    foreach ($perGuest as &$row) {
        $row['net_cents'] = $row['paid_cents'] - $row['owed_cents'];
    }
    unset($row);

    $perGuestList = array_values($perGuest);
    $attendingCount = count($attendingIds);
    $avgSplitCents = $attendingCount > 0 ? intdiv($totalCents, $attendingCount) : 0;

    return [
        'total_cents'     => $totalCents,
        'attending_count' => $attendingCount,
        'avg_split_cents' => $avgSplitCents,
        'category_totals' => $categoryTotals,
        'guests'          => $guests,
        'expenses'        => $expenses,
        'per_guest'       => $perGuestList,
        'settlements'     => computeSettlements($perGuestList),
    ];
}
