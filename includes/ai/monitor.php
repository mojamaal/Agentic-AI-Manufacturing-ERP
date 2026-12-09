<?php
/**
 * Proactive checks. Each finding is upserted by fingerprint; findings that no longer occur are
 * resolved and dismissed ones stay dismissed. Runs on page views when stale, or from cron.
 */
function ai_monitor_run(): int
{
    $today = app_today();
    $found = [];
    $add = function (string $fp, string $agent, string $severity, string $kind, string $title, string $detail, string $do, string $url, string $perm) use (&$found) {
        $found[$fp] = [$agent, $severity, $kind, mb_substr($title, 0, 190), $detail, $do, $url, $perm];
    };

    foreach (mfg_fetch("SELECT mo.*, p.name style FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id WHERE mo.status IN ('released','in_progress')") as $mo) {
        $x = ai_mo_pace($mo); $url = '/mfg/order_view.php?id=' . $mo['id'];
        if ($mo['due_date'] && $mo['due_date'] < $today) $add("mo-late-{$mo['id']}", 'planning', 'critical', 'actual', "{$mo['mo_no']} is past its due date", "{$mo['style']}: due " . fmt_date($mo['due_date']) . ', ' . number_format($x['remaining']) . ' pcs still to sew.', 'Re-plan the line and tell the buyer.', $url, 'mfg.view');
        elseif ($x['projected'] && $mo['due_date'] && $x['projected'] > $mo['due_date']) $add("mo-risk-{$mo['id']}", 'planning', 'warning', 'prediction', "{$mo['mo_no']} is likely to miss its due date", 'At ' . number_format($x['rate']) . ' pcs/day sewing finishes about ' . fmt_date($x['projected']) . ', due ' . fmt_date($mo['due_date']) . '.', 'Add capacity or split the order across lines.', $url, 'mfg.view');
        if ($mo['status'] === 'in_progress' && $x['last_log'] && $x['last_log'] < date('Y-m-d', strtotime("$today -3 days"))) $add("mo-quiet-{$mo['id']}", 'sewing', 'warning', 'actual', "No output logged for {$mo['mo_no']} since " . fmt_date($x['last_log']), 'Either work has stopped or entries are missing.', 'Ask the floor supervisor to record output.', '/mfg/production.php', 'mfg.view');
        foreach (mo_material_consumption((int) $mo['id']) as $m) if ($m['variance_pct'] > 5) $add("over-{$mo['id']}-{$m['material_id']}", 'cutting', 'warning', 'actual', "{$mo['mo_no']} used {$m['variance_pct']}% more {$m['name']} than planned", fmt_qty($m['variance']) . ' extra, worth ' . format_money($m['variance_cost']) . '.', 'Check marker efficiency, shade losses and issue records.', $url, 'costing.view');
    }
    foreach (mrp_calculate() as $r) if ($r['shortage'] > 0) {
        $late = $r['needed_by'] && date('Y-m-d', strtotime("$today +{$r['lead_time']} days")) > $r['needed_by'];
        $add("short-{$r['material_id']}", 'material', $late ? 'critical' : 'warning', 'actual', "Shortage: {$r['name']}", 'Short ' . fmt_qty($r['shortage']) . " {$r['unit']} for " . implode(', ', array_slice($r['orders'], 0, 3)) . ($late ? '. Lead time already exceeds the need date.' : '.'), 'Raise a purchase order.', '/mfg/mrp.php', 'mrp.view');
    }
    foreach (mfg_fetch("SELECT po.id, po.po_no, po.expected_date, s.name FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id WHERE po.status IN ('approved','sent','partially_received') AND po.expected_date < :d", [':d' => $today]) as $po)
        $add("po-late-{$po['id']}", 'material', 'warning', 'actual', "{$po['po_no']} from {$po['name']} is overdue", 'Expected ' . fmt_date($po['expected_date']) . '.', 'Chase the supplier for a new date.', '/purchasing/order_view.php?id=' . $po['id'], 'purchase.view');
    foreach (mfg_fetch("SELECT so.id, so.so_no, COUNT(*) c, MIN(t.planned_end) oldest, GROUP_CONCAT(t.name ORDER BY t.seq SEPARATOR ', ') names FROM tna_tasks t JOIN sales_orders so ON so.id = t.so_id WHERE t.status <> 'completed' AND t.planned_end < :d AND so.status NOT IN ('completed','cancelled','rejected') GROUP BY so.id", [':d' => $today]) as $t)
        $add("tna-{$t['id']}", 'order', $t['c'] > 2 ? 'critical' : 'warning', 'actual', "{$t['so_no']}: {$t['c']} milestone(s) overdue", mb_substr($t['names'], 0, 250) . '. Oldest due ' . fmt_date($t['oldest']) . '.', 'Update the milestones or recover the plan.', '/mfg/tna_view.php?so=' . $t['id'], 'tna.view');
    foreach (mfg_fetch("SELECT s.*, p.name style FROM samples s JOIN products p ON p.id = s.style_id WHERE s.status NOT IN ('approved','rejected') AND s.due_date < :d", [':d' => $today]) as $s)
        $add("sample-{$s['id']}", 'order', 'warning', 'actual', ($s['status'] === 'submitted' ? 'Buyer approval overdue: ' : 'Sample overdue: ') . $s['sample_no'], "{$s['style']}, " . str_replace('_', ' ', $s['stage']) . ' sample, due ' . fmt_date($s['due_date']) . '.', $s['status'] === 'submitted' ? 'Follow up with the buyer.' : 'Finish and submit the sample.', '/merch/samples.php', 'tna.view');

    // Lines: last 7 days against the 30 days before.
    $d7 = date('Y-m-d', strtotime("$today -7 days")); $d37 = date('Y-m-d', strtotime("$today -37 days"));
    foreach (line_performance($d7, $today) as $l) {
        if ($l['target'] <= 0) continue;
        $pct = $l['output'] / $l['target'] * 100;
        if ($pct < 80) $add("line-low-{$l['id']}", 'sewing', $pct < 65 ? 'critical' : 'warning', 'actual', "{$l['code']} at " . round($pct) . '% of target this week', number_format($l['output']) . ' of ' . number_format($l['target']) . " pcs, {$l['downtime']} downtime minutes.", 'Check bottleneck operations and downtime causes.', '/mfg/production.php', 'mfg.view');
    }
    $rate = fn(string $a, string $b) => mfg_row("SELECT SUM(qty_inspected) n, SUM(qty_failed) f FROM inspections WHERE stage <> 'material' AND insp_date > :a AND insp_date <= :b", [':a' => $a, ':b' => $b]);
    $now = $rate($d7, $today); $base = $rate($d37, $d7);
    if ($now['n'] > 50 && $base['n'] > 50) {
        $r1 = $now['f'] / $now['n'] * 100; $r0 = $base['f'] / $base['n'] * 100;
        if ($r1 > max(3, $r0 * 1.3)) $add('defect-rise', 'quality', 'warning', 'actual', 'Defect rate is rising', round($r1, 1) . '% this week against ' . round($r0, 1) . '% before.', 'Review top defects and open a corrective action.', '/mfg/quality.php', 'mfg.view');
    }
    $n = (int) mfg_val("SELECT COUNT(*) FROM inspections WHERE status = 'submitted'");
    if ($n) $add('qc-pending', 'quality', 'info', 'actual', "$n inspection(s) waiting for approval", 'Passed garments are held until approval.', 'Approve or reject them.', '/mfg/quality.php?status=submitted', 'qc.approve');

    foreach (mfg_fetch("SELECT id, code, name FROM machines WHERE status = 'breakdown'") as $m) $add("down-{$m['id']}", 'maintenance', 'critical', 'actual', "{$m['code']} is broken down", $m['name'], 'Assign a technician.', '/mfg/maintenance.php', 'machines.view');
    foreach (mfg_fetch("SELECT m.id, m.code, m.name, COUNT(*) c FROM machine_jobs j JOIN machines m ON m.id = j.machine_id WHERE j.kind = 'breakdown' AND j.reported_at >= DATE_SUB(:d, INTERVAL 30 DAY) GROUP BY m.id HAVING c >= 3", [':d' => $today]) as $m)
        $add("repeat-{$m['id']}", 'maintenance', 'warning', 'actual', "{$m['code']} broke down {$m['c']} times in 30 days", $m['name'], 'Plan an overhaul or replacement.', '/mfg/machines.php', 'machines.view');
    $pm = (int) mfg_val("SELECT COUNT(*) FROM machines WHERE status <> 'retired' AND next_service_date < :d", [':d' => $today]);
    if ($pm) $add('pm-overdue', 'maintenance', 'warning', 'actual', "Preventive maintenance overdue on $pm machine(s)", 'Overdue service raises breakdown risk.', 'Schedule the service.', '/mfg/maintenance.php', 'machines.view');
    foreach (mfg_fetch('SELECT * FROM machine_spares WHERE qty_on_hand <= reorder_level') as $s) $add("spare-{$s['id']}", 'maintenance', 'info', 'actual', "Spare part low: {$s['name']}", fmt_qty((float) $s['qty_on_hand']) . ' left.', 'Reorder the spare.', '/mfg/spares.php', 'machines.view');

    $d = mfg_val('SELECT MAX(att_date) FROM attendance WHERE att_date <= :d', [':d' => $today]);
    if ($d) foreach (mfg_fetch("SELECT pl.id, pl.code, pl.workers_planned, SUM(a.status IN ('present','half_day')) present, COUNT(*) n FROM attendance a JOIN employees e ON e.id = a.employee_id JOIN production_lines pl ON pl.id = e.line_id WHERE a.att_date = :d AND pl.kind = 'sewing' GROUP BY pl.id", [':d' => $d]) as $l)
        if ($l['n'] > 4 && $l['present'] / $l['n'] < 0.85) $add("staff-{$l['id']}", 'workforce', 'warning', 'actual', "{$l['code']} is understaffed", "{$l['present']} of {$l['n']} operators present on " . fmt_date($d) . '.', 'Move trained operators from a lighter line.', '/hr/attendance.php', 'hr.view');
    $ot = (float) mfg_val('SELECT COALESCE(SUM(ot_hours),0) FROM attendance WHERE att_date > :a AND att_date <= :b', [':a' => $d7, ':b' => $today]);
    $otBase = (float) mfg_val('SELECT COALESCE(SUM(ot_hours),0) FROM attendance WHERE att_date > :a AND att_date <= :b', [':a' => $d37, ':b' => $d7]) / 30 * 7;
    if ($ot > 50 && $otBase > 0 && $ot > $otBase * 1.3) $add('overtime', 'workforce', 'warning', 'actual', 'Overtime is climbing', number_format($ot) . ' hours this week against a ' . number_format($otBase) . ' weekly average.', 'Check which orders drive the overtime.', '/hr/attendance.php', 'hr.view');

    $od = receivables_overdue();
    if ($od > 0) $add('ar-overdue', 'finance', 'warning', 'actual', 'Overdue receivables ' . format_money($od), 'Customer invoices past their due date.', 'Follow up on collections.', '/finance/receivables.php', 'invoices.view');
    $min = (float) setting('min_order_margin_pct', '20');
    foreach (mfg_fetch("SELECT id, mo_no FROM manufacturing_orders WHERE status IN ('released','in_progress','completed')") as $mo) {
        $c = mo_cost_summary((int) $mo['id']);
        $rev = $c['is_final'] ? $c['revenue'] : $c['planned_revenue'];
        if ($rev > 0 && $c['margin'] / $rev * 100 < $min) $add("margin-{$mo['id']}", 'costing', 'warning', $c['is_final'] ? 'actual' : 'prediction', "{$mo['mo_no']} margin below {$min}%", 'Margin ' . round($c['margin'] / $rev * 100, 1) . '% on ' . format_money($rev) . '.', 'Review consumption, efficiency and price.', '/mfg/costing.php?mo=' . $mo['id'], 'costing.view');
    }
    foreach (mfg_fetch("SELECT sh.*, so.so_no FROM shipments sh JOIN sales_orders so ON so.id = sh.so_id WHERE sh.status IN ('planned','booked')") as $sh) {
        if ($sh['lc_expiry'] && $sh['lc_expiry'] <= date('Y-m-d', strtotime("$today +21 days"))) $add("lc-{$sh['id']}", 'dispatch', 'critical', 'actual', "Letter of credit for {$sh['so_no']} expires " . fmt_date($sh['lc_expiry']), "{$sh['shipment_no']}, ETD " . fmt_date($sh['etd']) . '.', 'Ship before expiry or request an extension.', '/sales/shipments.php', 'delivery.view');
        if ($sh['etd'] && $sh['etd'] <= date('Y-m-d', strtotime("$today +7 days"))) {
            $fg = (int) mfg_val("SELECT COALESCE(SUM(l.qty_fg),0) FROM mo_lines l JOIN manufacturing_orders m ON m.id = l.mo_id WHERE m.so_id = :s", [':s' => $sh['so_id']]);
            $need = (int) mfg_val('SELECT SUM(qty - qty_dispatched - qty_cancelled) FROM sales_order_items WHERE so_id = :s', [':s' => $sh['so_id']]);
            if ($fg < $need) $add("ship-{$sh['id']}", 'dispatch', 'critical', 'actual', "{$sh['so_no']} is not ready to ship", number_format($fg) . ' of ' . number_format($need) . ' pcs in finished goods, ETD ' . fmt_date($sh['etd']) . '.', 'Expedite finishing or move the booking.', '/sales/shipments.php', 'delivery.view');
        }
    }

    $up = db()->prepare("INSERT INTO ai_insights (fingerprint, agent, severity, kind, title, detail, recommendation, url, permission, first_seen, last_seen) VALUES (?,?,?,?,?,?,?,?,?,NOW(),NOW())
        ON DUPLICATE KEY UPDATE severity = VALUES(severity), kind = VALUES(kind), title = VALUES(title), detail = VALUES(detail), recommendation = VALUES(recommendation), url = VALUES(url), last_seen = NOW(),
        status = IF(status = 'resolved', 'open', status)");
    foreach ($found as $fp => $f) $up->execute(array_merge([$fp], $f));
    $keep = $found ? implode(',', array_fill(0, count($found), '?')) : "''";
    db()->prepare("UPDATE ai_insights SET status = 'resolved' WHERE status <> 'resolved' AND fingerprint NOT IN ($keep)")->execute(array_keys($found));
    db()->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('ai_monitor_last', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([(string) time()]);
    return count($found);
}

/** Run the checks if the last run is older than ten minutes. */
function ai_monitor_maybe(): void
{
    try {
        $last = (int) mfg_val("SELECT setting_value FROM settings WHERE setting_key = 'ai_monitor_last'");
        if (time() - $last >= 600) ai_monitor_run();
    } catch (Throwable $e) {
        error_log('ai_monitor: ' . $e->getMessage());
    }
}

/** Open findings the user may see, most severe first. */
function ai_insights_for(array $user, int $limit = 0, ?string $agent = null): array
{
    $rows = mfg_fetch("SELECT * FROM ai_insights WHERE status IN ('open','acknowledged') ORDER BY FIELD(severity,'critical','warning','info'), first_seen DESC");
    $rows = array_values(array_filter($rows, fn($r) => user_can($user, $r['permission']) && (!$agent || $r['agent'] === $agent)));
    return $limit ? array_slice($rows, 0, $limit) : $rows;
}
