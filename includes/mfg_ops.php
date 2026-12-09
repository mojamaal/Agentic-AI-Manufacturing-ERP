<?php
/**
 * Planning & scheduling, Time-and-Action (TNA), machines & maintenance,
 * employees, attendance and payroll (EPF / ETF).
 */

// =====================================================================
// PRODUCTION PLANNING & SCHEDULING
// =====================================================================

function working_days_between(string $from, string $to): int
{
    $n = 0;
    for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) if (date('N', $t) < 7) $n++;   // Mon–Sat
    return max(1, $n);
}

function schedule_add(int $moId, int $lineId, int $qty, string $start, string $end, string $note = ''): int
{
    return mfg_tx(function (PDO $pdo) use ($moId, $lineId, $qty, $start, $end, $note) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo || !in_array($mo['status'], ['draft', 'released', 'in_progress'], true)) throw new RuntimeException('Only open manufacturing orders can be scheduled.');
        $line = mfg_row('SELECT * FROM production_lines WHERE id = :id', [':id' => $lineId]);
        if (!$line) throw new RuntimeException('Choose a production line.');
        if ($qty <= 0) throw new RuntimeException('Enter the quantity to schedule.');
        if ($end < $start) throw new RuntimeException('The end date cannot be before the start date.');
        $already = (int) mfg_val("SELECT COALESCE(SUM(qty),0) FROM mo_schedule WHERE mo_id = :m AND status IN ('planned','active')", [':m' => $moId]);
        if ($already + $qty > (int) $mo['qty_planned']) throw new RuntimeException('Only ' . number_format((int) $mo['qty_planned'] - $already) . ' pcs of this order are still unscheduled.');
        $days = working_days_between($start, $end);
        $target = (int) ceil($qty / $days);
        $pdo->prepare('INSERT INTO mo_schedule (mo_id, line_id, qty, start_date, end_date, daily_target, note, created_by) VALUES (:m,:l,:q,:s,:e,:t,:n,:u)')
            ->execute([':m' => $moId, ':l' => $lineId, ':q' => $qty, ':s' => $start, ':e' => $end, ':t' => $target, ':n' => $note ?: null, ':u' => current_user()['id'] ?? null]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE manufacturing_orders SET line_id = COALESCE(line_id, :l), start_date = COALESCE(start_date, :s), due_date = COALESCE(due_date, :e) WHERE id = :id')->execute([':l' => $lineId, ':s' => $start, ':e' => $end, ':id' => $moId]);
        log_activity('schedule_add', "{$mo['mo_no']} → {$line['code']} · " . number_format($qty) . " pcs · $start to $end · target $target/day", 'mo', $moId);
        return $id;
    });
}

/** Move the unfinished part of a schedule slot to another line. */
function schedule_reassign(int $schedId, int $newLineId, ?string $newStart = null, ?string $newEnd = null): int
{
    return mfg_tx(function (PDO $pdo) use ($schedId, $newLineId, $newStart, $newEnd) {
        $s = mfg_row('SELECT * FROM mo_schedule WHERE id = :id FOR UPDATE', [':id' => $schedId]);
        if (!$s || !in_array($s['status'], ['planned', 'active'], true)) throw new RuntimeException('This schedule slot cannot be reassigned.');
        if ((int) $s['line_id'] === $newLineId) throw new RuntimeException('Choose a different production line.');
        $done = (int) mfg_val('SELECT COALESCE(SUM(qty_output),0) FROM production_logs WHERE mo_id = :m AND line_id = :l', [':m' => $s['mo_id'], ':l' => $s['line_id']]);
        $left = max(0, (int) $s['qty'] - $done);
        if ($left <= 0) throw new RuntimeException('Nothing is left to reassign — this line has already produced its quantity.');
        $new = mfg_row('SELECT * FROM production_lines WHERE id = :id', [':id' => $newLineId]);
        $start = $newStart ?: max(app_today(), $s['start_date']); $end = $newEnd ?: max($s['end_date'], $start);
        $pdo->prepare("UPDATE mo_schedule SET qty = :q, status = 'reassigned', note = CONCAT(COALESCE(note,''), ' [Unfinished ', :l, ' pcs moved to ', :n, ']') WHERE id = :id")->execute([':q' => $done, ':l' => $left, ':n' => $new['code'], ':id' => $schedId]);
        $pdo->prepare('INSERT INTO mo_schedule (mo_id, line_id, qty, start_date, end_date, daily_target, note, created_by) VALUES (:m,:l,:q,:s,:e,:t,:n,:u)')
            ->execute([':m' => $s['mo_id'], ':l' => $newLineId, ':q' => $left, ':s' => $start, ':e' => $end, ':t' => (int) ceil($left / working_days_between($start, $end)), ':n' => 'Reassigned from earlier line', ':u' => current_user()['id'] ?? null]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE manufacturing_orders SET line_id = :l WHERE id = :id')->execute([':l' => $newLineId, ':id' => $s['mo_id']]);
        log_activity('schedule_reassign', "Order #{$s['mo_id']} · $left pcs moved to {$new['code']}", 'mo', (int) $s['mo_id']);
        return $id;
    });
}

/** Schedule slots with progress, planned-to-date and a behind / on-track flag. */
function schedule_overview(?int $lineId = null): array
{
    $w = "s.status IN ('planned','active') AND mo.status IN ('draft','released','in_progress')" . ($lineId ? ' AND s.line_id = ' . (int) $lineId : '');
    $rows = mfg_fetch("SELECT s.*, mo.mo_no, mo.due_date AS mo_due, mo.status AS mo_status, mo.priority, p.name AS style, c.business_name AS customer, pl.code AS line_code, pl.name AS line_name, pl.daily_target AS line_target,
        COALESCE((SELECT SUM(l.qty_output) FROM production_logs l WHERE l.mo_id = s.mo_id AND l.line_id = s.line_id),0) AS produced
        FROM mo_schedule s JOIN manufacturing_orders mo ON mo.id = s.mo_id JOIN products p ON p.id = mo.product_id LEFT JOIN customers c ON c.id = mo.customer_id JOIN production_lines pl ON pl.id = s.line_id WHERE $w ORDER BY s.line_id, s.start_date");
    $today = app_today();
    foreach ($rows as &$r) {
        $elapsed = $today < $r['start_date'] ? 0 : working_days_between($r['start_date'], min($today, $r['end_date']));
        $r['planned_to_date'] = min((int) $r['qty'], $elapsed * (int) $r['daily_target']);
        $r['pct'] = $r['qty'] > 0 ? min(100, round($r['produced'] / $r['qty'] * 100)) : 0;
        $r['gap'] = (int) $r['planned_to_date'] - (int) $r['produced'];
        $r['behind'] = $r['gap'] > max(20, $r['qty'] * 0.05);
        $r['overdue'] = $today > $r['end_date'] && $r['produced'] < $r['qty'];
        $r['due_risk'] = $r['mo_due'] && $r['end_date'] > $r['mo_due'];
    }
    return $rows;
}

/** Capacity per line for the next N days: scheduled vs available. */
function line_capacity(int $days = 14): array
{
    $from = app_today(); $to = date('Y-m-d', strtotime("$from +$days days"));
    $out = [];
    foreach (mfg_fetch("SELECT * FROM production_lines WHERE is_active = 1 AND kind = 'sewing' ORDER BY code") as $l) {
        $wd = working_days_between($from, $to);
        $cap = $wd * (int) $l['daily_target'];
        $sched = 0.0;
        foreach (mfg_fetch("SELECT s.* FROM mo_schedule s JOIN manufacturing_orders mo ON mo.id = s.mo_id WHERE s.line_id = :l AND s.status IN ('planned','active') AND mo.status IN ('draft','released','in_progress') AND s.end_date >= :f AND s.start_date <= :t", [':l' => $l['id'], ':f' => $from, ':t' => $to]) as $s) {
            $a = max($s['start_date'], $from); $b = min($s['end_date'], $to);
            $done = (int) mfg_val('SELECT COALESCE(SUM(qty_output),0) FROM production_logs WHERE mo_id = :m AND line_id = :l', [':m' => $s['mo_id'], ':l' => $l['id']]);
            $left = max(0, (int) $s['qty'] - $done);
            $span = working_days_between($s['start_date'] > $from ? $s['start_date'] : $from, $s['end_date'] < $from ? $from : $s['end_date']);
            $sched += $left * min(1, working_days_between($a, $b) / max(1, $span));
        }
        $out[] = $l + ['capacity' => $cap, 'scheduled' => (int) round($sched), 'free' => max(0, $cap - (int) round($sched)), 'util' => $cap > 0 ? min(150, round($sched / $cap * 100)) : 0];
    }
    return $out;
}

// =====================================================================
// TIME & ACTION (TNA)
// =====================================================================

function tna_template(): array
{
    // [name, department, auto key, end as % of lead time]
    return [
        ['Customer order confirmation', 'Sales', 'confirm', 4],
        ['Sample / pre-production approval', 'Sales', null, 12],
        ['Fabric procurement & receipt', 'Procurement', 'materials', 30],
        ['Trims & accessories approval', 'Procurement', null, 30],
        ['Raw material inspection & issue', 'Stores / QC', 'issue', 38],
        ['Fabric cutting', 'Cutting', 'cutting', 48],
        ['Sewing', 'Sewing', 'sewing', 75],
        ['Finishing & final quality inspection', 'Finishing / QC', 'qc', 88],
        ['Packing & finished goods receipt', 'Packing', 'packed', 94],
        ['Dispatch to customer', 'Dispatch', 'dispatch', 100],
    ];
}

function tna_generate(int $soId): int
{
    return mfg_tx(function (PDO $pdo) use ($soId) {
        $so = mfg_row('SELECT * FROM sales_orders WHERE id = :id', [':id' => $soId]);
        if (!$so) throw new RuntimeException('Sales order not found.');
        if (!$so['required_date']) throw new RuntimeException('Set the required delivery date on the sales order first.');
        if (mfg_val('SELECT COUNT(*) FROM tna_tasks WHERE so_id = :s', [':s' => $soId])) throw new RuntimeException('This order already has a time & action plan.');
        $start = $so['order_date']; $end = $so['required_date'];
        $lead = max(10, (int) ((strtotime($end) - strtotime($start)) / 86400));
        $prevEnd = $start; $seq = 0;
        $mo = mfg_val('SELECT id FROM manufacturing_orders WHERE so_id = :s ORDER BY id LIMIT 1', [':s' => $soId]);
        foreach (tna_template() as [$name, $dept, $key, $pct]) {
            $seq++;
            $e = date('Y-m-d', strtotime($start . ' +' . (int) round($lead * $pct / 100) . ' days'));
            $s = $seq === 1 ? $start : $prevEnd;
            if ($e < $s) $e = $s;
            $pdo->prepare('INSERT INTO tna_tasks (so_id, mo_id, seq, name, department, auto_key, planned_start, planned_end) VALUES (:so,:mo,:q,:n,:d,:k,:s,:e)')->execute([':so' => $soId, ':mo' => $mo ?: null, ':q' => $seq, ':n' => $name, ':d' => $dept, ':k' => $key, ':s' => $s, ':e' => $e]);
            if ($name !== 'Trims & accessories approval') $prevEnd = $e;
        }
        log_activity('tna_generate', "Time & action plan created for {$so['so_no']} · delivery " . fmt_date($end), 'sales_order', $soId);
        return $seq;
    });
}

/** Mark milestones complete automatically from real production events. */
function tna_autosync(int $soId): void
{
    $so = mfg_row('SELECT * FROM sales_orders WHERE id = :id', [':id' => $soId]);
    if (!$so) return;
    $mos = mfg_fetch("SELECT * FROM manufacturing_orders WHERE so_id = :s AND status <> 'cancelled'", [':s' => $soId]);
    $ids = $mos ? implode(',', array_map(fn($m) => (int) $m['id'], $mos)) : '0';
    $planned = (int) mfg_val("SELECT COALESCE(SUM(qty),0) FROM mo_lines WHERE mo_id IN ($ids)");
    $facts = [
        'confirm' => [in_array($so['status'], ['confirmed', 'partially_fulfilled', 'dispatched', 'completed'], true), substr((string) ($so['approved_at'] ?: $so['created_at']), 0, 10)],
    ];
    if ($planned > 0) {
        $matsOk = true; $lastIssue = null; $anyIssue = false;
        foreach ($mos as $m) {
            foreach (mfg_fetch('SELECT qty_required, qty_issued, qty_returned, material_id FROM mo_materials WHERE mo_id = :m', [':m' => $m['id']]) as $mm) {
                if ($m['status'] === 'draft') { $matsOk = false; continue; }
                if ((float) $mm['qty_issued'] - (float) $mm['qty_returned'] + 0.0004 < (float) $mm['qty_required'] && material_on_hand((int) $mm['material_id']) + (float) $mm['qty_issued'] - (float) $mm['qty_returned'] + 0.0004 < (float) $mm['qty_required']) $matsOk = false;
            }
        }
        $lastIssue = mfg_val("SELECT MAX(issue_date) FROM material_issues WHERE mo_id IN ($ids) AND kind = 'issue'");
        $issuedAll = (float) mfg_val("SELECT COALESCE(SUM(qty_issued - qty_returned),0) FROM mo_materials WHERE mo_id IN ($ids)") > 0 && (float) mfg_val("SELECT COALESCE(SUM(GREATEST(qty_required - (qty_issued - qty_returned),0)),0) FROM mo_materials WHERE mo_id IN ($ids)") <= 0.01 * max(1, (float) mfg_val("SELECT COALESCE(SUM(qty_required),0) FROM mo_materials WHERE mo_id IN ($ids)"));
        $cut = (int) mfg_val("SELECT COALESCE(SUM(qty_cut),0) FROM mo_lines WHERE mo_id IN ($ids)");
        $sewn = (int) mfg_val("SELECT COALESCE(SUM(qty_output),0) FROM production_logs WHERE mo_id IN ($ids)");
        $qc = (int) mfg_val("SELECT COALESCE(SUM(qty_qc),0) FROM mo_lines WHERE mo_id IN ($ids)");
        $packed = (int) mfg_val("SELECT COALESCE(SUM(qty_fg),0) FROM mo_lines WHERE mo_id IN ($ids)");
        $reject = (int) mfg_val("SELECT COALESCE(SUM(qty_rejected),0) FROM mo_lines WHERE mo_id IN ($ids)");
        $tol = $planned - $reject;
        $facts['materials'] = [$matsOk && $mos && array_filter($mos, fn($m) => $m['status'] !== 'draft'), $lastIssue ?: substr((string) $mos[0]['released_at'], 0, 10)];
        $facts['issue'] = [$issuedAll, $lastIssue];
        $facts['cutting'] = [$cut >= $planned * 0.99 + 0.0, (string) mfg_val("SELECT MAX(cut_date) FROM cutting_orders WHERE mo_id IN ($ids)")];
        $facts['sewing'] = [$sewn >= $tol * 0.99, (string) mfg_val("SELECT MAX(log_date) FROM production_logs WHERE mo_id IN ($ids)")];
        $facts['qc'] = [$qc >= $tol * 0.99, (string) mfg_val("SELECT MAX(insp_date) FROM inspections WHERE mo_id IN ($ids) AND stage = 'final'")];
        $facts['packed'] = [$packed >= $tol * 0.99, (string) mfg_val("SELECT MAX(rec_date) FROM fg_receipts WHERE mo_id IN ($ids)")];
        // progress hints (in progress)
        $facts['_cutting_started'] = $cut > 0; $facts['_sewing_started'] = $sewn > 0 || (int) mfg_val("SELECT COALESCE(SUM(qty_input),0) FROM production_logs WHERE mo_id IN ($ids)") > 0;
    }
    $dispatched = (int) mfg_val("SELECT COUNT(*) FROM deliveries WHERE so_id = :s AND status IN ('dispatched','delivered')", [':s' => $soId]);
    $facts['dispatch'] = [in_array($so['status'], ['completed'], true) || ($dispatched > 0 && (int) mfg_val("SELECT COALESCE(SUM(qty - qty_dispatched - qty_cancelled),0) FROM sales_order_items WHERE so_id = :s", [':s' => $soId]) <= 0),
        (string) mfg_val("SELECT DATE(MAX(dispatched_at)) FROM deliveries WHERE so_id = :s", [':s' => $soId])];
    foreach (mfg_fetch('SELECT * FROM tna_tasks WHERE so_id = :s AND auto_key IS NOT NULL AND status <> \'completed\'', [':s' => $soId]) as $t) {
        $f = $facts[$t['auto_key']] ?? null;
        if ($f && $f[0]) {
            $d = $f[1] ?: app_today();
            db()->prepare("UPDATE tna_tasks SET status = 'completed', actual_start = COALESCE(actual_start, planned_start), actual_end = :d WHERE id = :id")->execute([':d' => $d, ':id' => $t['id']]);
        } elseif (($t['auto_key'] === 'cutting' && !empty($facts['_cutting_started'])) || ($t['auto_key'] === 'sewing' && !empty($facts['_sewing_started']))) {
            if ($t['status'] === 'pending') db()->prepare("UPDATE tna_tasks SET status = 'in_progress', actual_start = :d WHERE id = :id")->execute([':d' => app_today(), ':id' => $t['id']]);
        }
    }
    // Manual milestones (sample approval, trims approval) are implied complete once any later milestone is done.
    $maxDone = (int) mfg_val("SELECT COALESCE(MAX(seq),0) FROM tna_tasks WHERE so_id = :s AND status = 'completed' AND auto_key IS NOT NULL", [':s' => $soId]);
    if ($maxDone) db()->prepare("UPDATE tna_tasks SET status = 'completed', actual_start = planned_start, actual_end = planned_end, remarks = COALESCE(remarks, 'Implied complete — production has progressed') WHERE so_id = :s AND auto_key IS NULL AND status <> 'completed' AND seq < :m")->execute([':s' => $soId, ':m' => $maxDone]);
}

function tna_task_state(array $t): array
{
    $today = app_today();
    if ($t['status'] === 'completed') {
        $late = $t['actual_end'] && $t['actual_end'] > $t['planned_end'] ? (int) ((strtotime($t['actual_end']) - strtotime($t['planned_end'])) / 86400) : 0;
        return ['key' => 'done', 'label' => $late ? "Done · {$late}d late" : 'Completed', 'tone' => $late ? 'warning' : 'success', 'late' => $late];
    }
    if ($today > $t['planned_end']) { $d = (int) ((strtotime($today) - strtotime($t['planned_end'])) / 86400); return ['key' => 'delayed', 'label' => "Delayed · {$d}d", 'tone' => 'error', 'late' => $d]; }
    if ($t['status'] === 'in_progress' || $today >= $t['planned_start']) return ['key' => 'active', 'label' => 'In progress', 'tone' => 'info', 'late' => 0];
    return ['key' => 'upcoming', 'label' => 'Upcoming', 'tone' => 'neutral', 'late' => 0];
}

/** Delivery risk of an order: on_track | at_risk | delayed | done | none. */
function tna_order_risk(int $soId): array
{
    $tasks = mfg_fetch('SELECT * FROM tna_tasks WHERE so_id = :s ORDER BY seq', [':s' => $soId]);
    if (!$tasks) return ['risk' => 'none', 'total' => 0, 'done' => 0, 'delayed' => 0, 'next' => null];
    $done = 0; $delayed = 0; $soon = 0; $next = null;
    foreach ($tasks as $t) {
        $s = tna_task_state($t);
        if ($s['key'] === 'done') $done++;
        if ($s['key'] === 'delayed') $delayed++;
        if ($s['key'] !== 'done' && !$next) $next = $t + ['state' => $s];
        if ($s['key'] !== 'done' && $t['planned_end'] <= date('Y-m-d', strtotime(app_today() . ' +3 days'))) $soon++;
    }
    $risk = $done === count($tasks) ? 'done' : ($delayed ? 'delayed' : ($soon > 1 ? 'at_risk' : 'on_track'));
    return ['risk' => $risk, 'total' => count($tasks), 'done' => $done, 'delayed' => $delayed, 'next' => $next];
}

function tna_update(int $taskId, string $status, ?string $start, ?string $end, string $remarks): void
{
    if (!in_array($status, ['pending', 'in_progress', 'completed'], true)) throw new RuntimeException('Invalid status.');
    $t = mfg_row('SELECT t.*, so.so_no FROM tna_tasks t JOIN sales_orders so ON so.id = t.so_id WHERE t.id = :id', [':id' => $taskId]);
    if (!$t) throw new RuntimeException('Task not found.');
    if ($status === 'completed' && !$end) $end = app_today();
    db()->prepare('UPDATE tna_tasks SET status=:s, actual_start=:a, actual_end=:e, remarks=:r, updated_by=:u WHERE id=:id')
        ->execute([':s' => $status, ':a' => $start ?: ($status !== 'pending' ? ($t['actual_start'] ?: app_today()) : null), ':e' => $status === 'completed' ? $end : null, ':r' => $remarks ?: null, ':u' => current_user()['id'] ?? null, ':id' => $taskId]);
    log_activity('tna_update', "{$t['so_no']} · {$t['name']} → " . str_replace('_', ' ', $status) . ($remarks ? ': ' . $remarks : ''), 'sales_order', (int) $t['so_id']);
}

function tna_reschedule(int $taskId, string $start, string $end): void
{
    if ($end < $start) throw new RuntimeException('End date cannot be before start date.');
    $t = mfg_row('SELECT t.*, so.so_no FROM tna_tasks t JOIN sales_orders so ON so.id = t.so_id WHERE t.id = :id', [':id' => $taskId]);
    db()->prepare('UPDATE tna_tasks SET planned_start = :s, planned_end = :e WHERE id = :id')->execute([':s' => $start, ':e' => $end, ':id' => $taskId]);
    log_activity('tna_reschedule', "{$t['so_no']} · {$t['name']} rescheduled {$t['planned_start']}–{$t['planned_end']} → $start–$end", 'sales_order', (int) $t['so_id']);
}

// =====================================================================
// SALES ORDER ↔ PRODUCTION STATUS
// =====================================================================

/** Customer-facing production status of a sales order, derived from linked manufacturing orders. */
function so_production_stage(array $so): array
{
    $steps = ['received' => 'Order received', 'confirmed' => 'Confirmed', 'materials' => 'Awaiting materials', 'planned' => 'Production planned', 'production' => 'In production', 'quality' => 'Quality inspection', 'completed' => 'Completed',
        'ready' => 'Ready for dispatch', 'dispatched' => 'Dispatched', 'invoiced' => 'Invoiced'];
    $soId = (int) $so['id'];
    if (in_array($so['status'], ['draft', 'pending_approval', 'rejected', 'cancelled'], true)) return ['key' => $so['status'] === 'cancelled' ? 'cancelled' : 'received', 'steps' => $steps, 'label' => $so['status'] === 'cancelled' ? 'Cancelled' : 'Order received'];
    $invoiced = (int) mfg_val("SELECT COUNT(*) FROM sales_invoices WHERE so_id = :s AND status <> 'void'", [':s' => $soId]);
    $disp = (int) mfg_val("SELECT COUNT(*) FROM deliveries WHERE so_id = :s AND status IN ('dispatched','delivered')", [':s' => $soId]);
    $mos = mfg_fetch("SELECT * FROM manufacturing_orders WHERE so_id = :s AND status <> 'cancelled'", [':s' => $soId]);
    $key = 'confirmed';
    if ($mos) {
        $st = array_column($mos, 'status');
        $p = ['planned' => 0, 'fg' => 0, 'qc' => 0, 'cut' => 0];
        foreach ($mos as $m) { $x = mo_progress((int) $m['id']); $p['planned'] += $x['planned']; $p['fg'] += $x['fg']; $p['qc'] += $x['qc']; $p['cut'] += $x['cut']; }
        if (!array_diff($st, ['completed', 'closed'])) $key = 'completed';
        elseif ($p['qc'] > 0 || (int) mfg_val("SELECT COUNT(*) FROM inspections WHERE mo_id IN (" . implode(',', array_column($mos, 'id')) . ") AND stage = 'final'")) $key = 'quality';
        elseif (in_array('in_progress', $st, true)) $key = 'production';
        elseif (in_array('released', $st, true)) {
            $short = false; foreach ($mos as $m) if ($m['status'] === 'released') foreach (mo_material_status((int) $m['id']) as $r) if ($r['shortage'] > 0) $short = true;
            $key = $short ? 'materials' : ((int) mfg_val("SELECT COUNT(*) FROM mo_schedule WHERE mo_id IN (" . implode(',', array_column($mos, 'id')) . ")") ? 'planned' : 'materials');
            if ($key === 'materials' && !$short) $key = 'planned';
        } else $key = 'materials';
        if ($key === 'completed' && $p['fg'] > 0) $key = 'ready';
    }
    // Only a fully shipped order counts as dispatched / invoiced; part deliveries stay at their production stage.
    $outstanding = (int) mfg_val('SELECT COALESCE(SUM(qty - qty_dispatched - qty_cancelled),0) FROM sales_order_items WHERE so_id = :s', [':s' => $soId]);
    if ($disp && $outstanding <= 0) { $key = 'dispatched'; if ($invoiced) $key = 'invoiced'; }
    return ['key' => $key, 'steps' => $steps, 'label' => $steps[$key]];
}

// =====================================================================
// MACHINES & MAINTENANCE
// =====================================================================

function machine_report_job(int $machineId, string $kind, string $problem, string $severity, ?string $when, ?string $assignedTo): int
{
    return mfg_tx(function (PDO $pdo) use ($machineId, $kind, $problem, $severity, $when, $assignedTo) {
        $m = mfg_row('SELECT * FROM machines WHERE id = :id FOR UPDATE', [':id' => $machineId]);
        if (!$m) throw new RuntimeException('Machine not found.');
        if (trim($problem) === '') throw new RuntimeException('Describe the problem or the maintenance work.');
        if ((int) mfg_val("SELECT COUNT(*) FROM machine_jobs WHERE machine_id = :m AND status <> 'resolved'", [':m' => $machineId])) throw new RuntimeException('This machine already has an open maintenance job.');
        $no = next_no('machine_job', $kind === 'breakdown' ? 'BRK' : 'PM');
        $when = $when ? str_replace('T', ' ', $when) : date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO machine_jobs (job_no, machine_id, kind, problem, severity, reported_at, reported_by, assigned_to) VALUES (:n,:m,:k,:p,:s,:w,:u,:a)')
            ->execute([':n' => $no, ':m' => $machineId, ':k' => $kind, ':p' => $problem, ':s' => $severity, ':w' => $when, ':u' => current_user()['id'] ?? null, ':a' => $assignedTo ?: null]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE machines SET status = :s WHERE id = :id')->execute([':s' => $kind === 'breakdown' ? 'breakdown' : 'under_maintenance', ':id' => $machineId]);
        log_activity($kind === 'breakdown' ? 'machine_breakdown' : 'machine_maintenance', "$no · {$m['code']} {$m['name']} · $problem" . ($assignedTo ? " · assigned to $assignedTo" : ''), 'machine', $machineId);
        return $id;
    });
}

function machine_job_start(int $jobId, ?string $assignedTo): void
{
    $j = mfg_row('SELECT * FROM machine_jobs WHERE id = :id', [':id' => $jobId]);
    if (!$j || $j['status'] !== 'reported') throw new RuntimeException('This job has already been started.');
    db()->prepare("UPDATE machine_jobs SET status = 'in_progress', started_at = NOW(), assigned_to = COALESCE(:a, assigned_to) WHERE id = :id")->execute([':a' => $assignedTo ?: null, ':id' => $jobId]);
    db()->prepare("UPDATE machines SET status = 'under_maintenance' WHERE id = :id")->execute([':id' => $j['machine_id']]);
    log_activity('machine_job_start', $j['job_no'] . ' repair started', 'machine', (int) $j['machine_id']);
}

function machine_job_resolve(int $jobId, ?string $resolvedAt, string $notes, float $parts, float $labour): void
{
    mfg_tx(function (PDO $pdo) use ($jobId, $resolvedAt, $notes, $parts, $labour) {
        $j = mfg_row('SELECT j.*, m.code, m.name, m.service_interval_days FROM machine_jobs j JOIN machines m ON m.id = j.machine_id WHERE j.id = :id FOR UPDATE', [':id' => $jobId]);
        if (!$j || $j['status'] === 'resolved') throw new RuntimeException('This job is already resolved.');
        $at = $resolvedAt ? str_replace('T', ' ', $resolvedAt) : date('Y-m-d H:i:s');
        if ($at < $j['reported_at']) throw new RuntimeException('Resolved time cannot be before the report time.');
        $down = $j['kind'] === 'breakdown' ? (int) round((strtotime($at) - strtotime($j['reported_at'])) / 60) : (int) round(max(0, strtotime($at) - strtotime($j['started_at'] ?: $j['reported_at'])) / 60);
        $expId = null; $cost = round2($parts + $labour);
        if ($cost > 0) {
            $cat = (int) mfg_val("SELECT id FROM expense_categories WHERE name = 'Machine repairs & spares'");
            $expId = expense_record($cat, substr($at, 0, 10), $cost, 'cash', 'Maintenance · ' . $j['code'], $j['job_no'], $j['problem']);
        }
        $pdo->prepare("UPDATE machine_jobs SET status = 'resolved', resolved_at = :r, downtime_minutes = :d, repair_notes = :n, parts_cost = :p, labour_cost = :l, expense_id = :e WHERE id = :id")
            ->execute([':r' => $at, ':d' => $down, ':n' => $notes ?: null, ':p' => $parts, ':l' => $labour, ':e' => $expId, ':id' => $jobId]);
        $pdo->prepare("UPDATE machines SET status = 'operational', next_service_date = :n WHERE id = :id")->execute([':n' => date('Y-m-d', strtotime(substr($at, 0, 10) . ' +' . (int) $j['service_interval_days'] . ' days')), ':id' => $j['machine_id']]);
        log_activity('machine_job_resolve', "{$j['job_no']} · {$j['code']} back in service · downtime {$down} min · cost " . format_money($cost), 'machine', (int) $j['machine_id']);
    });
}

function machine_downtime_summary(string $from, string $to): array
{
    return mfg_fetch("SELECT pl.code AS line, COUNT(j.id) AS jobs, COALESCE(SUM(j.downtime_minutes),0) AS minutes, COALESCE(SUM(j.parts_cost + j.labour_cost),0) AS cost
        FROM machine_jobs j JOIN machines m ON m.id = j.machine_id LEFT JOIN production_lines pl ON pl.id = m.line_id WHERE j.reported_at BETWEEN :f AND :t GROUP BY pl.id ORDER BY minutes DESC", [':f' => $from . ' 00:00:00', ':t' => $to . ' 23:59:59']);
}

// =====================================================================
// EMPLOYEES, ATTENDANCE, PAYROLL
// =====================================================================

function attendance_save(string $date, array $rows): int
{
    $n = 0;
    $st = db()->prepare('INSERT INTO attendance (employee_id, att_date, status, leave_type, in_time, out_time, ot_hours, note, recorded_by) VALUES (:e,:d,:s,:lt,:i,:o,:ot,:n,:u)
        ON DUPLICATE KEY UPDATE status = VALUES(status), leave_type = VALUES(leave_type), in_time = VALUES(in_time), out_time = VALUES(out_time), ot_hours = VALUES(ot_hours), note = VALUES(note), recorded_by = VALUES(recorded_by)');
    foreach ($rows as $eid => $r) {
        $status = in_array($r['status'] ?? '', ['present', 'absent', 'leave', 'half_day', 'holiday'], true) ? $r['status'] : 'present';
        $st->execute([':e' => (int) $eid, ':d' => $date, ':s' => $status, ':lt' => $status === 'leave' ? ($r['leave_type'] ?: 'annual') : null, ':i' => $r['in'] ?: null, ':o' => $r['out'] ?: null, ':ot' => max(0, (float) ($r['ot'] ?? 0)), ':n' => $r['note'] ?? null, ':u' => current_user()['id'] ?? null]);
        $n++;
    }
    log_activity('attendance_save', "Attendance recorded for $date · $n employee(s)", 'attendance');
    return $n;
}

/**
 * Monthly APIT from the company's own slab table (Settings), as "upTo:ratePct" pairs with
 * "*" for the top band, e.g. "150000:0, 233333:6, *:12". No rates are built in: empty = no tax.
 */
function apit_monthly(float $gross, string $slabs): float
{
    $tax = 0.0; $floor = 0.0;
    foreach (preg_split('/[,\n]+/', $slabs) as $part) {
        if (!preg_match('/^\s*(\*|[\d.]+)\s*:\s*([\d.]+)\s*$/', $part, $m)) continue;
        $ceiling = $m[1] === '*' ? INF : (float) $m[1];
        if ($gross > $floor) $tax += (min($gross, $ceiling) - $floor) * (float) $m[2] / 100;
        $floor = $ceiling;
    }
    return round2($tax);
}

function payroll_generate(string $period): int
{
    if (!preg_match('/^\d{4}-\d{2}$/', $period)) throw new RuntimeException('Choose the payroll month.');
    return mfg_tx(function (PDO $pdo) use ($period) {
        if (mfg_val('SELECT COUNT(*) FROM payroll_runs WHERE period = :p', [':p' => $period])) throw new RuntimeException('A payroll run already exists for ' . $period . '.');
        $wd = (float) setting('working_days_month', '26'); $hd = (float) setting('working_hours_day', '8');
        $epfE = (float) setting('epf_employee_pct', '8') / 100; $epfR = (float) setting('epf_employer_pct', '12') / 100; $etf = (float) setting('etf_pct', '3') / 100; $otm = (float) setting('ot_multiplier', '1.5');
        $no = next_no('payroll', 'PAY');
        $pdo->prepare('INSERT INTO payroll_runs (run_no, period, created_by) VALUES (:n,:p,:u)')->execute([':n' => $no, ':p' => $period, ':u' => current_user()['id'] ?? null]);
        $rid = (int) $pdo->lastInsertId();
        $from = $period . '-01'; $to = date('Y-m-t', strtotime($from));
        $tot = ['g' => 0, 'n' => 0, 'ee' => 0, 'er' => 0, 'etf' => 0];
        $slabs = setting('apit_slabs', '');
        foreach (mfg_fetch("SELECT e.*, d.is_factory FROM employees e LEFT JOIN departments d ON d.id = e.department_id WHERE e.status = 'active' AND (e.join_date IS NULL OR e.join_date <= :t)", [':t' => $to]) as $e) {
            $att = mfg_row("SELECT COUNT(*) AS n, COALESCE(SUM(status='present' OR status='holiday'),0) AS pr, COALESCE(SUM(status='half_day'),0) AS hf, COALESCE(SUM(status='absent'),0) AS ab,
                COALESCE(SUM(status='leave' AND leave_type <> 'no_pay'),0) AS lv, COALESCE(SUM(status='leave' AND leave_type = 'no_pay'),0) AS lnp, COALESCE(SUM(ot_hours),0) AS ot FROM attendance WHERE employee_id = :e AND att_date BETWEEN :f AND :t", [':e' => $e['id'], ':f' => $from, ':t' => $to]);
            $basic = (float) $e['basic_salary'];
            if ((int) $att['n'] === 0) { $worked = $wd; $absent = 0; $leave = 0; $ot = 0; $noPayDays = 0; }
            else { $worked = (float) $att['pr'] + 0.5 * (float) $att['hf']; $absent = (float) $att['ab'] + 0.5 * (float) $att['hf'] + (float) $att['lnp']; $leave = (float) $att['lv']; $ot = (float) $att['ot']; $noPayDays = $absent; }
            $noPay = round2(min($basic, $basic / $wd * $noPayDays));
            $otPay = round2($ot * ($basic / $wd / $hd) * $otm);
            $gross = round2($basic - $noPay + (float) $e['allowance'] + $otPay);
            $epfBase = round2($basic - $noPay);
            $ee = round2($epfBase * $epfE); $er = round2($epfBase * $epfR); $et = round2($epfBase * $etf);
            $apit = apit_monthly($gross, $slabs);
            $net = round2($gross - $ee - $apit);
            // Recover whole advances, oldest first, as far as this pay allows.
            $recover = 0.0;
            foreach (mfg_fetch('SELECT id, amount FROM salary_advances WHERE employee_id = :e AND run_id IS NULL AND advance_date <= :t ORDER BY advance_date, id FOR UPDATE', [':e' => $e['id'], ':t' => $to]) as $a) {
                if ($recover + (float) $a['amount'] > $net) break;
                $recover = round2($recover + (float) $a['amount']);
                $pdo->prepare('UPDATE salary_advances SET run_id = ? WHERE id = ?')->execute([$rid, $a['id']]);
            }
            $net = round2($net - $recover);
            $pdo->prepare('INSERT INTO payslips (run_id, employee_id, days_worked, days_absent, leave_days, ot_hours, basic, allowance, ot_pay, no_pay, gross, epf_employee, net, epf_employer, etf, is_factory) VALUES (:r,:e,:dw,:da,:lv,:ot,:b,:al,:op,:np,:g,:ee,:n,:er,:et,:f)')
                ->execute([':r' => $rid, ':e' => $e['id'], ':dw' => $worked, ':da' => $absent, ':lv' => $leave, ':ot' => $ot, ':b' => $basic, ':al' => $e['allowance'], ':op' => $otPay, ':np' => $noPay, ':g' => $gross, ':ee' => $ee, ':n' => $net, ':er' => $er, ':et' => $et, ':f' => (int) $e['is_factory']]);
            if ($apit > 0 || $recover > 0) $pdo->prepare('UPDATE payslips SET apit = ?, other_deduction = ? WHERE run_id = ? AND employee_id = ?')->execute([$apit, $recover, $rid, $e['id']]);
            $tot['g'] += $gross; $tot['n'] += $net; $tot['ee'] += $ee; $tot['er'] += $er; $tot['etf'] += $et;
        }
        $pdo->prepare('UPDATE payroll_runs SET total_gross=:g, total_net=:n, total_epf_employee=:ee, total_epf_employer=:er, total_etf=:et WHERE id=:id')->execute([':g' => round2($tot['g']), ':n' => round2($tot['n']), ':ee' => round2($tot['ee']), ':er' => round2($tot['er']), ':et' => round2($tot['etf']), ':id' => $rid]);
        log_activity('payroll_generate', "$no · $period · gross " . format_money($tot['g']) . ' · net ' . format_money($tot['n']), 'payroll', $rid);
        return $rid;
    });
}

/** Approve: posts wages & statutory contributions to the ledger. */
function payroll_approve(int $runId): void
{
    mfg_tx(function (PDO $pdo) use ($runId) {
        $r = mfg_row('SELECT * FROM payroll_runs WHERE id = :id FOR UPDATE', [':id' => $runId]);
        if (!$r || $r['status'] !== 'draft') throw new RuntimeException('Only a draft payroll can be approved.');
        $f = mfg_row('SELECT COALESCE(SUM(gross + epf_employer + etf),0) v FROM payslips WHERE run_id = :r AND is_factory = 1', [':r' => $runId]);
        $o = mfg_row('SELECT COALESCE(SUM(gross + epf_employer + etf),0) v FROM payslips WHERE run_id = :r AND is_factory = 0', [':r' => $runId]);
        $statutory = (float) $r['total_epf_employee'] + (float) $r['total_epf_employer'] + (float) $r['total_etf'];
        $x = mfg_row('SELECT COALESCE(SUM(apit),0) apit, COALESCE(SUM(other_deduction),0) adv FROM payslips WHERE run_id = :r', [':r' => $runId]);
        post_journal($pdo, date('Y-m-t', strtotime($r['period'] . '-01')), 'Payroll ' . $r['run_no'] . ' · ' . $r['period'], 'payroll', $runId, $r['run_no'],
            [['5300', round2((float) $f['v']), 0], ['6010', round2((float) $o['v']), 0], ['2300', 0, (float) $r['total_net']], ['2310', 0, round2($statutory)], ['2320', 0, round2((float) $x['apit'])], ['1400', 0, round2((float) $x['adv'])]]);
        $pdo->prepare("UPDATE payroll_runs SET status = 'approved', approved_by = :u, approved_at = NOW() WHERE id = :id")->execute([':u' => current_user()['id'] ?? null, ':id' => $runId]);
        log_activity('payroll_approve', "{$r['run_no']} approved · net pay " . format_money($r['total_net']) . ' · EPF/ETF ' . format_money($statutory), 'payroll', $runId);
    });
}

function payroll_pay(int $runId, string $method, string $date): void
{
    mfg_tx(function (PDO $pdo) use ($runId, $method, $date) {
        $r = mfg_row('SELECT * FROM payroll_runs WHERE id = :id FOR UPDATE', [':id' => $runId]);
        if (!$r || $r['status'] !== 'approved') throw new RuntimeException('Approve the payroll before paying salaries.');
        post_journal($pdo, $date, 'Salaries paid · ' . $r['run_no'], 'payroll', $runId, $r['run_no'], [['2300', (float) $r['total_net'], 0], [method_account($method), 0, (float) $r['total_net']]]);
        $pdo->prepare("UPDATE payroll_runs SET status = 'paid', paid_at = NOW() WHERE id = :id")->execute([':id' => $runId]);
        log_activity('payroll_pay', "{$r['run_no']} salaries paid via " . method_label($method) . ' · ' . format_money($r['total_net']), 'payroll', $runId);
    });
}

/** Remit EPF / ETF to the Labour Department / EPF Board. */
function payroll_remit_statutory(int $runId, string $method, string $date): void
{
    mfg_tx(function (PDO $pdo) use ($runId, $method, $date) {
        $r = mfg_row('SELECT * FROM payroll_runs WHERE id = :id', [':id' => $runId]);
        if (!$r || !in_array($r['status'], ['approved', 'paid'], true)) throw new RuntimeException('Approve the payroll first.');
        if (mfg_val("SELECT COUNT(*) FROM journal_entries WHERE ref_type = 'payroll_remit' AND ref_id = :i", [':i' => $runId])) throw new RuntimeException('EPF / ETF for this payroll has already been remitted.');
        $amt = round2((float) $r['total_epf_employee'] + (float) $r['total_epf_employer'] + (float) $r['total_etf']);
        post_journal($pdo, $date, 'EPF / ETF remitted · ' . $r['run_no'], 'payroll_remit', $runId, $r['run_no'], [['2310', $amt, 0], [method_account($method), 0, $amt]]);
        log_activity('payroll_remit', "{$r['run_no']} · EPF/ETF " . format_money($amt) . ' remitted', 'payroll', $runId);
    });
}
