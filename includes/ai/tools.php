<?php
/**
 * Tool registry and read tools. Every tool returns
 *   ['summary' => string, 'rows' => list of flat arrays, 'url' => app path, 'note' => string]
 * and is only offered to (and runnable by) users holding its permission.
 */

/** name => [agent, permission (string|any-of array|''), description, properties, required, handler] */
function ai_tools(): array
{
    static $tools = null;
    if ($tools !== null) return $tools;
    $s = fn(string $d) => ['type' => 'string', 'description' => $d];
    $n = fn(string $d) => ['type' => 'number', 'description' => $d];
    $order = $s('Sales order number (SO-…) or manufacturing order number (MO-…)');
    $days = $n('Look-back window in days (default 30)');
    return $tools = [
        'factory_briefing' => ['insights', '', 'Today\'s factory briefing: open alerts, production, attendance and what needs attention.', [], [], 'ai_t_briefing'],
        'search_records' => ['insights', '', 'Find customers, styles, materials, orders, suppliers or machines by name or code.', ['query' => $s('Text to look for')], ['query'], 'ai_t_search'],
        'list_orders' => ['order', ['sales.view', 'mfg.view'], 'Open customer orders with delivery date, production stage and milestone risk.', ['customer' => $s('Optional buyer name or code'), 'only_at_risk' => ['type' => 'boolean']], [], 'ai_t_orders'],
        'order_detail' => ['order', ['sales.view', 'mfg.view'], 'One order: lines, manufacturing progress, milestones and materials.', ['order' => $order], ['order'], 'ai_t_order'],
        'diagnose_order' => ['planning', ['mfg.view', 'tna.view'], 'Why an order is late or at risk: current rate, required rate, projected completion and evidence-based reasons.', ['order' => $order], ['order'], 'ai_t_diagnose'],
        'milestones_due' => ['order', 'tna.view', 'Overdue and upcoming time-and-action milestones across orders.', ['days' => $n('Days ahead (default 7)')], [], 'ai_t_milestones'],
        'samples_status' => ['order', ['tna.view', 'sales.view'], 'Samples awaiting work or buyer approval.', [], [], 'ai_t_samples'],
        'buyer_profile' => ['order', 'customers.view', 'A buyer\'s business model, terms, quality, label and packaging requirements and order history.', ['customer' => $s('Buyer name or code')], ['customer'], 'ai_t_buyer'],
        'cost_variance' => ['costing', 'costing.view', 'Estimated versus actual cost and margin for a manufacturing order, with the drivers of the difference.', ['order' => $order], ['order'], 'ai_t_variance'],
        'order_margins' => ['finance', 'costing.view', 'Margin of manufacturing orders, lowest first.', [], [], 'ai_t_margins'],
        'cost_estimate' => ['costing', 'costing.view', 'Estimate unit cost and margin for a style at a selling price, from its active BOM.', ['style' => $s('Style code or name'), 'qty' => $n('Pieces'), 'unit_price' => $n('Selling price per piece, optional')], ['style'], 'ai_t_estimate'],
        'material_status' => ['material', ['mrp.view', 'inventory.view'], 'Stock position and shortages. With a material: on hand, allocated, on order. Without: all shortages for open orders.', ['material' => $s('Optional material code or name')], [], 'ai_t_material'],
        'fabric_rolls' => ['material', 'mfg.view', 'Available and quarantined fabric rolls with lot and shade.', ['material' => $s('Optional fabric code or name')], [], 'ai_t_rolls'],
        'buyer_materials' => ['material', ['mfg.view', 'inventory.view'], 'Buyer-owned (CMT) materials held, kept separate from company stock.', [], [], 'ai_t_buyer_materials'],
        'purchase_followups' => ['material', 'purchase.view', 'Open purchase orders, overdue deliveries and open RFQs.', [], [], 'ai_t_po'],
        'supplier_performance' => ['material', 'suppliers.view', 'Supplier on-time delivery and rejection rates.', [], [], 'ai_t_suppliers'],
        'capacity' => ['planning', 'mfg.view', 'Sewing line capacity, load and free capacity.', ['days' => $n('Days ahead (default 14)')], [], 'ai_t_capacity'],
        'smv_calculator' => ['planning', 'mfg.view', 'Daily output from operators, SMV and efficiency.', ['operators' => $n('Operators'), 'smv' => $n('Standard minute value per garment'), 'efficiency_pct' => $n('Line efficiency %'), 'minutes' => $n('Working minutes per day (default 480)'), 'qty' => $n('Optional order quantity')], ['operators', 'smv', 'efficiency_pct'], 'ai_t_smv'],
        'cutting_performance' => ['cutting', 'mfg.view', 'Cutting orders with planned versus consumed fabric.', ['days' => $days], [], 'ai_t_cutting'],
        'line_performance' => ['sewing', 'mfg.view', 'Output versus target, efficiency, rework and downtime per sewing line, with delay reasons.', ['days' => $days], [], 'ai_t_lines'],
        'line_bottleneck' => ['sewing', 'mfg.view', 'Line balancing for a style: per-operation SMV, takt time and bottleneck operations.', ['style' => $s('Style code or name'), 'operators' => $n('Operators on the line (default 30)')], ['style'], 'ai_t_bottleneck'],
        'quality_report' => ['quality', 'mfg.view', 'Inspection pass rate, DHU, top defects and worst lines or orders.', ['days' => $days, 'order' => $order], [], 'ai_t_quality'],
        'attendance_summary' => ['workforce', 'hr.view', 'Attendance, absentees by line and overtime for a date.', ['date' => $s('YYYY-MM-DD, default latest recorded')], [], 'ai_t_attendance'],
        'skills_search' => ['workforce', ['hr.view', 'planning.manage'], 'Operators skilled in an operation.', ['operation' => $s('Operation name')], ['operation'], 'ai_t_skills'],
        'machine_status' => ['maintenance', 'machines.view', 'Machines down, overdue preventive maintenance, repeat breakdowns and low spares.', [], [], 'ai_t_machines'],
        'financial_summary' => ['finance', 'reports.finance', 'Profit and loss, cash position, receivables and payables.', ['days' => $days], [], 'ai_t_finance'],
        'receivables' => ['finance', ['finance.view', 'invoices.view'], 'Open and overdue customer invoices.', [], [], 'ai_t_receivables'],
        'payables' => ['finance', 'finance.view', 'Open and overdue supplier bills.', [], [], 'ai_t_payables'],
        'dispatch_readiness' => ['dispatch', ['delivery.view', 'mfg.view'], 'Orders ready or not ready to ship, shipments and export document gaps.', [], [], 'ai_t_dispatch'],
        'trends' => ['insights', 'reports.view', 'Monthly trend of output, rejection and orders booked.', [], [], 'ai_t_trends'],
        'order_feasibility' => ['orchestrator', ['mo.create', 'planning.manage', 'sales.create'], 'Check whether a new order can be accepted: materials, capacity, cost and margin, samples, quality, machines and a dated plan. Use for "can we take this order".',
            ['style' => $s('Style code or name'), 'qty' => $n('Pieces'), 'delivery_date' => $s('YYYY-MM-DD'), 'unit_price' => $n('Offered price per piece, optional'), 'customer' => $s('Buyer, optional')], ['style', 'qty', 'delivery_date'], 'ai_t_feasibility'],
    ];
}

function ai_allowed(array $user, string|array $perm): bool
{
    if ($perm === '' || $perm === []) return true;
    foreach ((array) $perm as $p) if (user_can($user, $p)) return true;
    return false;
}

function ai_result(string $summary, array $rows = [], string $url = '', string $note = ''): array
{
    return ['summary' => $summary, 'rows' => array_values($rows), 'url' => $url, 'note' => $note];
}

// ---- lookups -----------------------------------------------------------
function ai_like(string $q): string { return '%' . addcslashes(trim($q), '%_\\') . '%'; }

function ai_find(string $table, array $cols, string $q, string $where = '1'): ?array
{
    $q = trim($q);
    if ($q === '') return null;
    foreach ($cols as $c) if ($r = mfg_row("SELECT * FROM $table WHERE $where AND $c = :q LIMIT 1", [':q' => $q])) return $r;
    foreach ($cols as $c) if ($r = mfg_row("SELECT * FROM $table WHERE $where AND $c LIKE :q ORDER BY id LIMIT 1", [':q' => ai_like($q)])) return $r;
    return null;
}
function ai_need(?array $row, string $what): array { if (!$row) throw new RuntimeException("$what was not found. Use search_records to get the exact code."); return $row; }
function ai_style(string $q): array { return ai_need(ai_find('products', ['code', 'name'], $q, "item_type = 'style'") ?? ai_find('products', ['code', 'name'], $q, "item_type <> 'material'"), "Style '$q'"); }
function ai_customer(string $q): array { return ai_need(ai_find('customers', ['code', 'business_name'], $q), "Buyer '$q'"); }
function ai_machine(string $q): array { return ai_need(ai_find('machines', ['code', 'name'], $q), "Machine '$q'"); }
function ai_material(string $q): array { return ai_need(ai_find('products', ['code', 'name'], $q, "item_type = 'material'"), "Material '$q'"); }
function ai_line(string $q): array
{
    if (preg_match('/(\d+)/', $q, $m) && ($r = mfg_row('SELECT * FROM production_lines WHERE code = :c', [':c' => sprintf('LINE-%02d', $m[1])]))) return $r;
    return ai_need(ai_find('production_lines', ['code', 'name'], $q), "Line '$q'");
}

/** SQL condition limiting sales orders to the user's own when they may not see all. */
function ai_so_scope(string $alias = 'so'): string
{
    return can('sales.view_all') || !can('sales.view') || current_user()['role'] !== 'sales_rep' ? '1' : "$alias.rep_id = " . (int) current_user()['id'];
}

/** Resolve "SO-00001" / "MO-00003" (or just the digits with a prefix hint) to [salesOrder|null, manufacturingOrders]. */
function ai_order(string $ref): array
{
    $ref = strtoupper(trim($ref));
    if (preg_match('/^([A-Z]+)[\s\-]*0*(\d+)$/', $ref, $m)) $ref = sprintf('%s-%05d', $m[1], $m[2]);
    $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE mo_no = :r', [':r' => $ref]);
    $so = $mo ? ($mo['so_id'] ? mfg_row('SELECT * FROM sales_orders WHERE id = :id', [':id' => $mo['so_id']]) : null)
        : mfg_row('SELECT * FROM sales_orders so WHERE (so_no = :r OR customer_po_ref = :r2) AND ' . ai_so_scope(), [':r' => $ref, ':r2' => $ref]);
    if (!$mo && !$so) throw new RuntimeException("Order '$ref' was not found.");
    $mos = $mo ? [$mo] : mfg_fetch("SELECT * FROM manufacturing_orders WHERE so_id = :s AND status <> 'cancelled' ORDER BY id", [':s' => $so['id']]);
    return [$so, $mos];
}

// ---- handlers ----------------------------------------------------------
function ai_t_briefing(array $a, array $user): array
{
    ai_monitor_maybe();
    $alerts = ai_insights_for($user, 15);
    $facts = [];
    if (ai_allowed($user, 'mfg.view')) {
        $last = mfg_val('SELECT MAX(log_date) FROM production_logs WHERE log_date <= :d', [':d' => app_today()]);
        if ($last) {
            $r = mfg_row('SELECT SUM(qty_output) o, SUM(target_qty) t FROM production_logs WHERE log_date = :d', [':d' => $last]);
            $facts[] = 'Sewing output on ' . fmt_date($last) . ': ' . number_format((float) $r['o']) . ' of ' . number_format((float) $r['t']) . ' pcs target' . ($last < app_today() ? ' (latest day recorded; nothing entered for today yet)' : '') . '.';
        }
        $facts[] = (int) mfg_val("SELECT COUNT(*) FROM manufacturing_orders WHERE status IN ('released','in_progress')") . ' manufacturing orders in production.';
    }
    if (ai_allowed($user, 'hr.view')) {
        $d = mfg_val('SELECT MAX(att_date) FROM attendance WHERE att_date <= :d', [':d' => app_today()]);
        if ($d) $facts[] = 'Attendance ' . fmt_date($d) . ': ' . (int) mfg_val("SELECT COUNT(*) FROM attendance WHERE att_date = :d AND status IN ('present','half_day')", [':d' => $d]) . ' present, ' . (int) mfg_val("SELECT COUNT(*) FROM attendance WHERE att_date = :d AND status = 'absent'", [':d' => $d]) . ' absent.';
    }
    $crit = count(array_filter($alerts, fn($x) => $x['severity'] === 'critical'));
    return ai_result('Briefing for ' . fmt_date(app_today()) . ': ' . count($alerts) . ' open alert(s) shown, ' . $crit . ' critical. ' . implode(' ', $facts),
        array_map(fn($x) => ['severity' => $x['severity'], 'type' => $x['kind'], 'issue' => $x['title'], 'detail' => $x['detail'], 'suggestion' => $x['recommendation']], $alerts), '/ai/briefing.php');
}

function ai_t_search(array $a, array $user): array
{
    $q = ai_like((string) $a['query']);
    $rows = [];
    $add = function (string $type, string $perm, string $sql) use (&$rows, $q, $user) {
        if (!user_can($user, $perm)) return;
        foreach (mfg_fetch($sql, [':a' => $q, ':b' => $q]) as $r) $rows[] = ['type' => $type] + $r;
    };
    $add('buyer', 'customers.view', 'SELECT code, business_name AS name FROM customers WHERE code LIKE :a OR business_name LIKE :b LIMIT 8');
    $add('style/product', 'catalog.view', "SELECT code, name FROM products WHERE item_type <> 'material' AND parent_id IS NULL AND (code LIKE :a OR name LIKE :b) LIMIT 8");
    $add('material', 'catalog.view', "SELECT code, name FROM products WHERE item_type = 'material' AND (code LIKE :a OR name LIKE :b) LIMIT 8");
    $add('sales order', 'sales.view', 'SELECT so_no AS code, status AS name FROM sales_orders so WHERE (so_no LIKE :a OR customer_po_ref LIKE :b) AND ' . ai_so_scope() . ' LIMIT 8');
    $add('manufacturing order', 'mfg.view', 'SELECT mo_no AS code, status AS name FROM manufacturing_orders WHERE mo_no LIKE :a OR notes LIKE :b LIMIT 8');
    $add('supplier', 'suppliers.view', 'SELECT code, name FROM suppliers WHERE code LIKE :a OR name LIKE :b LIMIT 8');
    $add('machine', 'machines.view', 'SELECT code, name FROM machines WHERE code LIKE :a OR name LIKE :b LIMIT 8');
    return ai_result(count($rows) . " match(es) for '{$a['query']}'.", $rows);
}

function ai_t_orders(array $a, array $user): array
{
    $where = "so.status IN ('draft','pending_approval','confirmed','partially_fulfilled') AND " . ai_so_scope();
    $p = [];
    if (!empty($a['customer'])) { $c = ai_customer((string) $a['customer']); $where .= ' AND so.customer_id = :c'; $p[':c'] = $c['id']; }
    $rows = [];
    foreach (mfg_fetch("SELECT so.*, c.business_name FROM sales_orders so JOIN customers c ON c.id = so.customer_id WHERE $where ORDER BY so.required_date IS NULL, so.required_date LIMIT 40", $p) as $so) {
        $risk = tna_order_risk((int) $so['id']);
        if (!empty($a['only_at_risk']) && !in_array($risk['risk'], ['delayed', 'at_risk'], true)) continue;
        $rows[] = ['order' => $so['so_no'], 'buyer' => $so['business_name'], 'delivery' => $so['required_date'], 'stage' => so_production_stage($so)['label'],
            'milestones' => $risk['total'] ? "{$risk['done']}/{$risk['total']} done, {$risk['delayed']} delayed" : 'no plan'];
    }
    return ai_result(count($rows) . ' open order(s).', $rows, '/sales/orders.php');
}

function ai_t_order(array $a, array $user): array
{
    [$so, $mos] = ai_order((string) $a['order']);
    $rows = [];
    foreach ($mos as $mo) {
        $p = mo_progress((int) $mo['id']);
        $style = mfg_val('SELECT name FROM products WHERE id = :i', [':i' => $mo['product_id']]);
        $rows[] = ['manufacturing_order' => $mo['mo_no'], 'style' => $style, 'status' => $mo['status'], 'due' => $mo['due_date'], 'planned' => $p['planned'], 'cut' => $p['cut'], 'sewn' => $p['sewn'], 'passed_qc' => $p['qc'], 'packed' => $p['packed'], 'in_store' => $p['fg'], 'rejected' => $p['rejected']];
    }
    $sum = '';
    if ($so) {
        $risk = tna_order_risk((int) $so['id']);
        $buyer = mfg_val('SELECT business_name FROM customers WHERE id = :i', [':i' => $so['customer_id']]);
        $qty = (int) mfg_val('SELECT SUM(qty) FROM sales_order_items WHERE so_id = :s', [':s' => $so['id']]);
        $sum = "{$so['so_no']} for $buyer: " . number_format($qty) . " pcs, status {$so['status']}, delivery " . fmt_date($so['required_date']) . '. Stage: ' . so_production_stage($so)['label']
            . ($risk['total'] ? ". Milestones {$risk['done']}/{$risk['total']} done, {$risk['delayed']} delayed" . ($risk['next'] ? ", next: {$risk['next']['name']}" : '') : '. No milestone plan') . '.';
    }
    return ai_result($sum ?: 'Manufacturing order detail.', $rows, $so ? '/sales/order_view.php?id=' . $so['id'] : '/mfg/order_view.php?id=' . $mos[0]['id']);
}

/** Pace of a manufacturing order: what is left, how fast it is moving and when it is likely to finish. */
function ai_mo_pace(array $mo): array
{
    $p = mo_progress((int) $mo['id']);
    $days = mfg_fetch('SELECT log_date, SUM(qty_output) o FROM production_logs WHERE mo_id = :m AND log_date <= :d GROUP BY log_date ORDER BY log_date DESC LIMIT 7', [':m' => $mo['id'], ':d' => app_today()]);
    $rate = $days ? array_sum(array_column($days, 'o')) / count($days) : 0;
    $remaining = max(0, $p['planned'] - $p['sewn']);
    $left = $mo['due_date'] && $mo['due_date'] >= app_today() ? working_days_between(app_today(), $mo['due_date']) : 0;
    $projected = null;
    if ($rate > 0 && $remaining > 0) {
        $need = (int) ceil($remaining / $rate); $d = strtotime(app_today());
        while ($need > 0) { $d = strtotime('+1 day', $d); if (date('N', $d) != 7) $need--; }
        $projected = date('Y-m-d', $d);
    }
    return ['progress' => $p, 'rate' => $rate, 'remaining' => $remaining, 'days_left' => $left, 'required' => $left ? $remaining / $left : $remaining, 'projected' => $projected, 'last_log' => $days[0]['log_date'] ?? null];
}

function ai_t_diagnose(array $a, array $user): array
{
    [$so, $mos] = ai_order((string) $a['order']);
    $rows = []; $head = [];
    $why = function (string $cause, string $evidence, string $type = 'actual') use (&$rows) { $rows[] = ['cause' => $cause, 'evidence' => $evidence, 'type' => $type]; };
    if (!$mos) $why('No manufacturing order yet', 'Production has not been planned for this order.');
    foreach ($mos as $mo) {
        if (in_array($mo['status'], ['completed', 'closed', 'cancelled'], true)) { $head[] = "{$mo['mo_no']} is {$mo['status']}."; continue; }
        $x = ai_mo_pace($mo); $no = $mo['mo_no'];
        $head[] = "$no: " . number_format($x['remaining']) . ' of ' . number_format($x['progress']['planned']) . ' pcs still to sew, due ' . fmt_date($mo['due_date'])
            . ($x['rate'] ? ', recent pace ' . number_format($x['rate']) . '/day' . ($x['days_left'] ? ' vs ' . number_format($x['required']) . '/day needed' : '') : ', no sewing output recorded yet')
            . ($x['projected'] ? '. Projected sewing finish ' . fmt_date($x['projected']) . ' (prediction)' : '') . '.';
        if ($mo['due_date'] && $mo['due_date'] < app_today()) $why('Past due date', "$no was due " . fmt_date($mo['due_date']) . '.');
        if ($x['projected'] && $mo['due_date'] && $x['projected'] > $mo['due_date']) $why('Pace too slow', "At the recent pace $no finishes sewing after its due date.", 'prediction');
        if ($mo['status'] === 'draft') $why('Not released', "$no is still a draft; materials are not reserved and cutting cannot start.");
        if (!$x['last_log'] && $mo['status'] !== 'draft') $why('Sewing not started', "No output logged for $no." . ($x['progress']['cut'] ? '' : ' Nothing has been cut.'), 'actual');
        elseif ($x['last_log'] && $x['last_log'] < date('Y-m-d', strtotime(app_today() . ' -3 days'))) $why('No recent production entries', "Last output for $no was logged on " . fmt_date($x['last_log']) . '. Either work stopped or entries are missing.');
        foreach (mo_material_status((int) $mo['id']) as $m) if ($m['shortage'] > 0) {
            $po = mfg_row("SELECT po.po_no, po.expected_date FROM purchase_order_items i JOIN purchase_orders po ON po.id = i.po_id WHERE i.product_id = :p AND po.status IN ('approved','sent','partially_received','pending_approval','draft') AND i.received_qty < i.qty ORDER BY po.expected_date LIMIT 1", [':p' => $m['material_id']]);
            $why('Material shortage', "{$m['name']}: short " . fmt_qty($m['shortage']) . " {$m['base_unit']}" . ($po ? "; {$po['po_no']} expected " . fmt_date($po['expected_date']) . ($po['expected_date'] < app_today() ? ' (overdue)' : '') : '; no purchase order open') . '.');
        }
        foreach (mfg_fetch("SELECT delay_reason, SUM(downtime_min) m, COUNT(*) c FROM production_logs WHERE mo_id = :i AND delay_reason IS NOT NULL AND delay_reason <> '' GROUP BY delay_reason ORDER BY m DESC LIMIT 4", [':i' => $mo['id']]) as $d)
            $why('Recorded delay', "{$d['delay_reason']}: {$d['m']} downtime minutes over {$d['c']} entries.");
        $q = quality_summary('2000-01-01', app_today(), (int) $mo['id']);
        if ($q['insp'] > 0 && $q['pass_rate'] < 92) $why('Quality losses', "Pass rate {$q['pass_rate']}%" . ($q['defects'] ? ', mostly ' . $q['defects'][0]['name'] : '') . '.');
        if ($mo['line_id']) foreach (mfg_fetch("SELECT code, name FROM machines WHERE line_id = :l AND status IN ('breakdown','under_maintenance')", [':l' => $mo['line_id']]) as $mc) $why('Machine out of service', "{$mc['code']} {$mc['name']} on the order's line.");
    }
    if ($so) foreach (mfg_fetch("SELECT name, planned_end, remarks FROM tna_tasks WHERE so_id = :s AND status <> 'completed' AND planned_end < :d ORDER BY seq", [':s' => $so['id'], ':d' => app_today()]) as $t)
        $why('Milestone overdue', "{$t['name']} was due " . fmt_date($t['planned_end']) . ($t['remarks'] ? " ({$t['remarks']})" : '') . '.');
    if (!$rows) $why('No problem found', 'No shortage, overdue milestone, recorded delay or quality issue is on file.');
    return ai_result(implode(' ', $head) ?: 'No manufacturing data for this order.', $rows, $so ? '/mfg/tna_view.php?so=' . $so['id'] : '/mfg/order_view.php?id=' . $mos[0]['id'],
        'Causes are limited to what has been recorded in the ERP.');
}

function ai_t_milestones(array $a, array $user): array
{
    $to = date('Y-m-d', strtotime(app_today() . ' +' . max(1, (int) ($a['days'] ?? 7)) . ' days'));
    $rows = mfg_fetch("SELECT so.so_no AS `order`, t.name AS milestone, t.department, t.planned_end AS due, IF(t.planned_end < :d, 'overdue', 'upcoming') AS state FROM tna_tasks t JOIN sales_orders so ON so.id = t.so_id
        WHERE t.status <> 'completed' AND t.planned_end <= :t AND so.status NOT IN ('completed','cancelled','rejected') AND " . ai_so_scope() . ' ORDER BY t.planned_end LIMIT 40', [':d' => app_today(), ':t' => $to]);
    return ai_result(count($rows) . ' milestone(s) overdue or due by ' . fmt_date($to) . '.', $rows, '/mfg/tna.php');
}

function ai_t_samples(array $a, array $user): array
{
    $rows = mfg_fetch("SELECT s.sample_no AS sample, p.name AS style, c.business_name AS buyer, s.stage, s.status, s.due_date AS due, s.submitted_date AS submitted, s.buyer_comments AS comments
        FROM samples s JOIN products p ON p.id = s.style_id LEFT JOIN customers c ON c.id = s.customer_id WHERE s.status NOT IN ('approved','rejected') ORDER BY s.due_date LIMIT 40");
    return ai_result(count($rows) . ' sample(s) open.', $rows, '/merch/samples.php');
}

function ai_t_buyer(array $a, array $user): array
{
    $c = ai_customer((string) $a['customer']);
    $p = mfg_row('SELECT * FROM buyer_profiles WHERE customer_id = :c', [':c' => $c['id']]);
    $h = mfg_row("SELECT COUNT(*) n, COALESCE(SUM(total),0) v FROM sales_orders WHERE customer_id = :c AND status NOT IN ('cancelled','rejected')", [':c' => $c['id']]);
    $late = mfg_row("SELECT COUNT(*) total, SUM(d.delivered_at > CONCAT(so.required_date, ' 23:59:59')) late FROM deliveries d JOIN sales_orders so ON so.id = d.so_id WHERE d.customer_id = :c AND d.status = 'delivered' AND so.required_date IS NOT NULL", [':c' => $c['id']]);
    $rows = [];
    foreach (['business_model' => 'Business model', 'currency' => 'Currency', 'incoterm' => 'Incoterm', 'destination_country' => 'Destination', 'aql_level' => 'AQL', 'quality_requirements' => 'Quality', 'label_requirements' => 'Labels', 'packaging_requirements' => 'Packaging', 'delivery_instructions' => 'Delivery'] as $k => $label)
        $rows[] = ['item' => $label, 'value' => $p[$k] ?? 'not recorded'];
    $rows[] = ['item' => 'Payment terms', 'value' => $c['payment_terms_days'] . ' days'];
    $rows[] = ['item' => 'Claims / returns', 'value' => (int) mfg_val('SELECT COUNT(*) FROM sales_returns WHERE customer_id = :c', [':c' => $c['id']])];
    $rows[] = ['item' => 'Delivery performance', 'value' => $late['total'] ? ($late['total'] - (int) $late['late']) . " of {$late['total']} deliveries on time" : 'no completed deliveries'];
    return ai_result("{$c['business_name']} ({$c['code']}): {$h['n']} order(s) worth " . format_money((float) $h['v']) . '.', $rows, '/sales/customer_view.php?id=' . $c['id']);
}

function ai_t_variance(array $a, array $user): array
{
    [, $mos] = ai_order((string) $a['order']);
    $rows = []; $head = [];
    foreach ($mos as $mo) {
        $c = mo_cost_summary((int) $mo['id']);
        $head[] = "{$mo['mo_no']}: planned cost " . format_money($c['planned']['total']) . ', actual so far ' . format_money($c['actual_total']) . ', planned margin ' . format_money($c['planned_margin'])
            . ($c['is_final'] ? ', actual margin ' . format_money($c['margin']) : ' (order still open, actual is incomplete)') . '.';
        foreach (['material', 'labour', 'overhead'] as $k) $rows[] = ['order' => $mo['mo_no'], 'element' => $k, 'planned' => round($c['planned'][$k] ?? 0, 2), 'actual' => $c[$k], 'difference' => round($c[$k] - ($c['planned'][$k] ?? 0), 2)];
        foreach (mo_material_consumption((int) $mo['id']) as $m) if ($m['variance_cost'] > 0) $rows[] = ['order' => $mo['mo_no'], 'element' => "over-consumption: {$m['name']}", 'planned' => (float) $m['qty_required'], 'actual' => $m['consumed'], 'difference' => $m['variance_cost']];
        $rw = (float) mfg_val('SELECT COALESCE(SUM(qty_rework),0) FROM production_logs WHERE mo_id = :m', [':m' => $mo['id']]);
        if ($rw > 0) $head[] = "Rework logged: " . number_format($rw) . ' pcs, which adds labour that is not in the plan.';
    }
    return ai_result(implode(' ', $head) ?: 'No manufacturing order to cost.', $rows, $mos ? '/mfg/costing.php?mo=' . $mos[0]['id'] : '/mfg/costing.php', 'Freight, rush shipping and claims appear only if booked against the order.');
}

function ai_t_margins(array $a, array $user): array
{
    $rows = [];
    foreach (mfg_fetch("SELECT mo.id, mo.mo_no, mo.status, p.name FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id WHERE mo.status <> 'cancelled' ORDER BY mo.id DESC LIMIT 20") as $mo) {
        $c = mo_cost_summary((int) $mo['id']);
        $rev = $c['is_final'] ? $c['revenue'] : $c['planned_revenue'];
        $rows[] = ['order' => $mo['mo_no'], 'style' => $mo['name'], 'basis' => $c['is_final'] ? 'actual' : 'planned', 'revenue' => $rev, 'margin' => $c['margin'], 'margin_pct' => $rev > 0 ? round($c['margin'] / $rev * 100, 1) : 0];
    }
    usort($rows, fn($x, $y) => $x['margin_pct'] <=> $y['margin_pct']);
    return ai_result('Margins by manufacturing order, lowest first. Company minimum is ' . setting('min_order_margin_pct', '20') . '%.', $rows, '/mfg/costing.php');
}

function ai_t_estimate(array $a, array $user): array
{
    $st = ai_style((string) $a['style']);
    $bom = bom_active((int) $st['id']) ?? bom_active((int) ($st['parent_id'] ?: $st['id']));
    if (!$bom) return ai_result("{$st['name']} has no active bill of materials, so its cost cannot be estimated.", [], '/mfg/boms.php');
    $mat = bom_unit_material_cost((int) $bom['id']);
    $unit = $mat + (float) $bom['std_labour'] + (float) $bom['std_overhead'];
    $price = (float) ($a['unit_price'] ?? 0) ?: (float) $st['default_price'];
    $qty = max(1, (int) ($a['qty'] ?? 1000));
    $margin = $price > 0 ? ($price - $unit) / $price * 100 : 0;
    $rows = [['element' => 'Material', 'per_piece' => round($mat, 2), 'total' => round($mat * $qty, 2)], ['element' => 'Labour', 'per_piece' => (float) $bom['std_labour'], 'total' => round($bom['std_labour'] * $qty, 2)],
        ['element' => 'Overhead', 'per_piece' => (float) $bom['std_overhead'], 'total' => round($bom['std_overhead'] * $qty, 2)], ['element' => 'Cost', 'per_piece' => round($unit, 2), 'total' => round($unit * $qty, 2)],
        ['element' => 'Selling price', 'per_piece' => $price, 'total' => round($price * $qty, 2)]];
    return ai_result("{$st['name']} (BOM {$bom['bom_no']} v{$bom['version']}): cost " . format_money($unit) . ' per piece, margin ' . round($margin, 1) . '% at ' . format_money($price) . '; minimum is ' . setting('min_order_margin_pct', '20') . '%.',
        $rows, '/mfg/bom_view.php?id=' . $bom['id'], 'Material at current average cost. Freight, FX movement and outsourced processes are not included.');
}

function ai_t_material(array $a, array $user): array
{
    if (!empty($a['material'])) {
        $m = ai_material((string) $a['material']); $id = (int) $m['id'];
        $on = material_on_hand($id); $al = material_allocated($id); $oo = material_on_order($id);
        $rows = mfg_fetch('SELECT w.name AS store, SUM(s.on_hand) AS on_hand, SUM(s.quarantine) AS quarantine, SUM(s.damaged) AS damaged FROM stock s JOIN warehouses w ON w.id = s.warehouse_id WHERE s.product_id = :p GROUP BY w.id', [':p' => $id]);
        return ai_result("{$m['name']} ({$m['code']}): " . fmt_qty($on) . " {$m['base_unit']} on hand, " . fmt_qty($al) . ' allocated to open orders, ' . fmt_qty($oo) . ' on order, free ' . fmt_qty($on - $al) . '.', $rows, '/mfg/materials.php');
    }
    $short = array_filter(mrp_calculate(), fn($r) => $r['shortage'] > 0);
    $rows = array_map(fn($r) => ['material' => $r['name'], 'code' => $r['code'], 'short' => $r['shortage'], 'unit' => $r['unit'], 'needed_by' => $r['needed_by'], 'lead_days' => $r['lead_time'], 'orders' => implode(', ', $r['orders'])], $short);
    return ai_result(count($rows) ? count($rows) . ' material(s) short for open manufacturing orders (including drafts).' : 'No material shortages for open manufacturing orders.', $rows, '/mfg/mrp.php',
        'Open purchase orders are already counted as incoming; check their delivery dates separately.');
}

function ai_t_rolls(array $a, array $user): array
{
    $w = "r.status <> 'consumed'"; $p = [];
    if (!empty($a['material'])) { $m = ai_material((string) $a['material']); $w .= ' AND r.material_id = :m'; $p[':m'] = $m['id']; }
    $rows = mfg_fetch("SELECT r.roll_no AS roll, p.name AS fabric, r.lot_no AS lot, r.shade, r.width_cm, r.remaining_m AS metres, r.status FROM fabric_rolls r JOIN products p ON p.id = r.material_id WHERE $w ORDER BY p.name, r.id LIMIT 50", $p);
    return ai_result(count($rows) . ' roll(s) listed, ' . number_format(array_sum(array_column($rows, 'metres')), 1) . ' m in total.', $rows, '/mfg/rolls.php');
}

function ai_t_buyer_materials(array $a, array $user): array
{
    $rows = mfg_fetch('SELECT c.business_name AS buyer, b.description, b.unit, b.qty_received AS received, b.qty_issued AS issued, b.qty_returned AS returned, b.qty_received - b.qty_issued - b.qty_returned AS balance FROM buyer_materials b JOIN customers c ON c.id = b.customer_id ORDER BY c.business_name');
    return ai_result(count($rows) . ' buyer-owned material record(s). These are not part of company stock value.', $rows, '/merch/buyer_materials.php');
}

function ai_t_po(array $a, array $user): array
{
    $rows = mfg_fetch("SELECT po.po_no AS po, s.name AS supplier, po.status, po.expected_date AS expected, po.total, IF(po.expected_date < :d AND po.status IN ('approved','sent','partially_received'), 'overdue', '') AS flag
        FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id WHERE po.status IN ('draft','pending_approval','approved','sent','partially_received') ORDER BY po.expected_date LIMIT 30", [':d' => app_today()]);
    $rfq = (int) mfg_val("SELECT COUNT(*) FROM rfqs WHERE status = 'open'");
    return ai_result(count($rows) . " open purchase order(s); $rfq RFQ(s) open.", $rows, '/purchasing/orders.php');
}

function ai_t_suppliers(array $a, array $user): array
{
    $rows = mfg_fetch("SELECT s.name AS supplier, COUNT(DISTINCT g.id) AS receipts, ROUND(100 * AVG(g.received_date <= po.expected_date)) AS on_time_pct,
        ROUND(100 * SUM(gi.qty_rejected) / NULLIF(SUM(gi.qty_received + gi.qty_rejected), 0), 2) AS rejected_pct
        FROM suppliers s LEFT JOIN goods_receipts g ON g.supplier_id = s.id LEFT JOIN purchase_orders po ON po.id = g.po_id LEFT JOIN grn_items gi ON gi.grn_id = g.id WHERE s.is_active = 1 GROUP BY s.id ORDER BY receipts DESC");
    return ai_result('Supplier delivery and rejection record from goods receipts.', $rows, '/purchasing/suppliers.php', 'Suppliers with no receipts have no measured performance.');
}

function ai_t_capacity(array $a, array $user): array
{
    $days = max(3, (int) ($a['days'] ?? 14));
    $rows = array_map(fn($l) => ['line' => $l['code'], 'name' => $l['name'], 'daily_target' => (int) $l['daily_target'], 'capacity' => $l['capacity'], 'loaded' => $l['scheduled'], 'free' => $l['free'], 'utilisation_pct' => $l['util']], line_capacity($days));
    return ai_result("Capacity for the next $days days: " . number_format(array_sum(array_column($rows, 'free'))) . ' pcs free across sewing lines.', $rows, '/mfg/planning.php', 'Capacity uses each line\'s daily target and a six-day week; load counts scheduled, unfinished pieces only.');
}

function ai_t_smv(array $a, array $user): array
{
    $ops = (float) $a['operators']; $smv = (float) $a['smv']; $eff = (float) $a['efficiency_pct']; $min = (float) ($a['minutes'] ?? 480) ?: 480;
    if ($smv <= 0 || $ops <= 0 || $eff <= 0) throw new RuntimeException('Operators, SMV and efficiency must be above zero.');
    $out = (int) floor($ops * $min * ($eff / 100) / $smv);
    $extra = !empty($a['qty']) && $out ? ' ' . number_format((float) $a['qty']) . ' pcs need ' . ceil($a['qty'] / $out) . ' working days.' : '';
    return ai_result("$ops operators × $min min × $eff% ÷ $smv SMV = " . number_format($out) . ' pcs per day.' . $extra);
}

function ai_t_cutting(array $a, array $user): array
{
    $from = date('Y-m-d', strtotime(app_today() . ' -' . max(1, (int) ($a['days'] ?? 60)) . ' days'));
    $rows = mfg_fetch("SELECT c.co_no AS cutting, mo.mo_no AS mo, c.status, c.planned_fabric AS planned_m, c.consumed_fabric AS used_m, ROUND(c.consumed_fabric - c.planned_fabric, 2) AS variance_m,
        (SELECT SUM(qty_cut) FROM cutting_sizes WHERE cutting_id = c.id) AS pieces FROM cutting_orders c JOIN manufacturing_orders mo ON mo.id = c.mo_id WHERE c.created_at >= :f ORDER BY c.id DESC LIMIT 25", [':f' => $from]);
    return ai_result(count($rows) . ' cutting order(s). Positive variance means more fabric used than planned.', $rows, '/mfg/cutting.php');
}

function ai_t_lines(array $a, array $user): array
{
    $days = max(1, (int) ($a['days'] ?? 30));
    $from = date('Y-m-d', strtotime(app_today() . " -$days days"));
    $rows = [];
    foreach (line_performance($from, app_today()) as $l) {
        $reason = mfg_val("SELECT delay_reason FROM production_logs WHERE line_id = :l AND log_date >= :f AND delay_reason <> '' GROUP BY delay_reason ORDER BY SUM(downtime_min) DESC LIMIT 1", [':l' => $l['id'], ':f' => $from]);
        $rows[] = ['line' => $l['code'], 'name' => $l['name'], 'output' => (int) $l['output'], 'target' => (int) $l['target'], 'achieved_pct' => $l['target'] > 0 ? round($l['output'] / $l['target'] * 100) : 0,
            'rework' => (int) $l['rework'], 'downtime_min' => (int) $l['downtime'], 'main_delay' => $reason ?: ''];
    }
    return ai_result("Sewing lines over the last $days days.", $rows, '/mfg/production.php', 'Lines with zero target had no entries in the window.');
}

function ai_t_bottleneck(array $a, array $user): array
{
    $st = ai_style((string) $a['style']);
    $ops = mfg_fetch('SELECT * FROM style_operations WHERE style_id = :s ORDER BY seq', [':s' => $st['id']]);
    if (!$ops) return ai_result("{$st['name']} has no operation breakdown yet. Add operations and SMVs under Work Study.", [], '/mfg/workstudy.php?style=' . $st['id']);
    $total = array_sum(array_column($ops, 'smv')); $people = max(1, (int) ($a['operators'] ?? 30));
    $takt = $total / $people;
    $rows = array_map(fn($o) => ['op' => $o['seq'], 'operation' => $o['name'], 'smv' => (float) $o['smv'], 'operators_needed' => round($o['smv'] / $takt, 1), 'machine' => $o['machine_type']], $ops);
    $max = $rows; usort($max, fn($x, $y) => $y['smv'] <=> $x['smv']);
    return ai_result("{$st['name']}: total SMV " . round($total, 2) . ", takt " . round($takt, 3) . " min with $people operators. Heaviest operation: {$max[0]['operation']} ({$max[0]['smv']} SMV).", $rows, '/mfg/workstudy.php?style=' . $st['id']);
}

function ai_t_quality(array $a, array $user): array
{
    $days = max(1, (int) ($a['days'] ?? 30)); $moId = null;
    $from = date('Y-m-d', strtotime(app_today() . " -$days days"));
    if (!empty($a['order'])) { [, $mos] = ai_order((string) $a['order']); $moId = $mos ? (int) $mos[0]['id'] : 0; $from = '2000-01-01'; }
    $q = quality_summary($from, app_today(), $moId);
    $defects = array_sum(array_column($q['defects'], 'q'));
    $dhu = $q['insp'] > 0 ? round($defects / $q['insp'] * 100, 2) : 0;
    $rows = [];
    foreach (array_slice($q['defects'], 0, 8) as $d) $rows[] = ['group' => 'defect', 'name' => $d['name'], 'quantity' => (float) $d['q'], 'fail_pct' => ''];
    foreach ($q['by_line'] as $l) $rows[] = ['group' => 'line (inline)', 'name' => $l['code'], 'quantity' => (float) $l['fail'], 'fail_pct' => $l['insp'] > 0 ? round($l['fail'] / $l['insp'] * 100, 1) : 0];
    foreach (array_slice($q['by_mo'], 0, 5) as $m) $rows[] = ['group' => 'order', 'name' => "{$m['mo_no']} {$m['style']}", 'quantity' => (float) $m['fail'], 'fail_pct' => $m['insp'] > 0 ? round($m['fail'] / $m['insp'] * 100, 1) : 0];
    return ai_result($q['insp'] > 0 ? number_format((float) $q['insp']) . " pcs inspected, pass rate {$q['pass_rate']}%, DHU $dhu, rework " . number_format((float) $q['rework']) . ', rejected ' . number_format((float) $q['reject']) . '.' : 'No inspections recorded in this period.', $rows, '/mfg/quality.php');
}

function ai_t_attendance(array $a, array $user): array
{
    $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($a['date'] ?? '')) ? $a['date'] : mfg_val('SELECT MAX(att_date) FROM attendance WHERE att_date <= :d', [':d' => app_today()]);
    if (!$d) return ai_result('No attendance has been recorded.', [], '/hr/attendance.php');
    $rows = mfg_fetch("SELECT COALESCE(pl.code, dp.name, 'Other') AS area, COUNT(*) AS marked, SUM(a.status IN ('present','half_day')) AS present, SUM(a.status = 'absent') AS absent, SUM(a.status = 'leave') AS on_leave, SUM(a.ot_hours) AS ot_hours
        FROM attendance a JOIN employees e ON e.id = a.employee_id LEFT JOIN production_lines pl ON pl.id = e.line_id LEFT JOIN departments dp ON dp.id = e.department_id WHERE a.att_date = :d GROUP BY area ORDER BY area", [':d' => $d]);
    return ai_result('Attendance on ' . fmt_date($d) . ': ' . array_sum(array_column($rows, 'present')) . ' present, ' . array_sum(array_column($rows, 'absent')) . ' absent, ' . array_sum(array_column($rows, 'on_leave')) . ' on leave, ' . number_format((float) array_sum(array_column($rows, 'ot_hours')), 1) . ' OT hours.', $rows, '/hr/attendance.php?date=' . $d);
}

function ai_t_skills(array $a, array $user): array
{
    $rows = mfg_fetch("SELECT e.emp_no, e.full_name AS name, pl.code AS line, k.operation, k.level, k.efficiency_pct FROM employee_skills k JOIN employees e ON e.id = k.employee_id LEFT JOIN production_lines pl ON pl.id = e.line_id
        WHERE e.status = 'active' AND k.operation LIKE :q ORDER BY k.efficiency_pct DESC LIMIT 25", [':q' => ai_like((string) $a['operation'])]);
    return ai_result(count($rows) . " operator(s) with a recorded skill matching '{$a['operation']}'.", $rows, '/hr/skills.php');
}

function ai_t_machines(array $a, array $user): array
{
    $rows = [];
    foreach (mfg_fetch("SELECT m.code, m.name, m.status, j.problem, j.reported_at FROM machines m LEFT JOIN machine_jobs j ON j.machine_id = m.id AND j.status <> 'resolved' WHERE m.status IN ('breakdown','under_maintenance')") as $m) $rows[] = ['issue' => 'out of service', 'machine' => "{$m['code']} {$m['name']}", 'detail' => $m['problem'] . ($m['reported_at'] ? ' since ' . fmt_date($m['reported_at']) : '')];
    foreach (mfg_fetch("SELECT code, name, next_service_date FROM machines WHERE status <> 'retired' AND next_service_date < :d", [':d' => app_today()]) as $m) $rows[] = ['issue' => 'service overdue', 'machine' => "{$m['code']} {$m['name']}", 'detail' => 'was due ' . fmt_date($m['next_service_date'])];
    foreach (mfg_fetch("SELECT m.code, m.name, COUNT(*) c, SUM(j.downtime_minutes) d FROM machine_jobs j JOIN machines m ON m.id = j.machine_id WHERE j.kind = 'breakdown' AND j.reported_at >= DATE_SUB(:d, INTERVAL 60 DAY) GROUP BY m.id HAVING c >= 2 ORDER BY c DESC", [':d' => app_today()]) as $m) $rows[] = ['issue' => 'repeat breakdowns', 'machine' => "{$m['code']} {$m['name']}", 'detail' => "{$m['c']} in 60 days, " . (int) $m['d'] . ' downtime minutes'];
    foreach (mfg_fetch('SELECT code, name, qty_on_hand, reorder_level FROM machine_spares WHERE qty_on_hand <= reorder_level') as $s) $rows[] = ['issue' => 'spare low', 'machine' => "{$s['code']} {$s['name']}", 'detail' => fmt_qty((float) $s['qty_on_hand']) . ' left, reorder at ' . fmt_qty((float) $s['reorder_level'])];
    return ai_result($rows ? count($rows) . ' maintenance item(s) need attention.' : 'No machine problems on record.', $rows, '/mfg/machines.php');
}

function ai_t_finance(array $a, array $user): array
{
    $days = max(1, (int) ($a['days'] ?? 30));
    $from = date('Y-m-d', strtotime(app_today() . " -$days days"));
    $pl = gl_pnl($from, app_today()); $cash = cash_position();
    $rows = [];
    $flat = function (array $arr, string $prefix = '') use (&$flat, &$rows) { foreach ($arr as $k => $v) { if (is_array($v)) { if (!array_is_list($v)) $flat($v, "$prefix$k "); } elseif (is_numeric($v)) $rows[] = ['measure' => ucfirst(str_replace('_', ' ', $prefix . $k)), 'amount' => round((float) $v, 2)]; } };
    $flat($pl); $flat($cash, 'cash ');
    foreach (['Receivables' => receivables_total(), 'Receivables overdue' => receivables_overdue(), 'Payables' => payables_total(), 'Payables overdue' => payables_overdue()] as $k => $v) $rows[] = ['measure' => $k, 'amount' => round($v, 2)];
    return ai_result("Booked figures for the last $days days, with current balances.", $rows, '/finance/statements.php', 'From the general ledger; unposted costs are not included.');
}

function ai_t_receivables(array $a, array $user): array
{
    $rows = mfg_fetch("SELECT i.inv_no AS invoice, c.business_name AS buyer, i.due_date AS due, i.total - i.paid_amount - i.credited_amount AS balance, GREATEST(DATEDIFF(:d, i.due_date), 0) AS days_overdue
        FROM sales_invoices i JOIN customers c ON c.id = i.customer_id WHERE i.status IN ('unpaid','partial') ORDER BY i.due_date LIMIT 30", [':d' => app_today()]);
    return ai_result('Receivables ' . format_money(receivables_total()) . ', of which overdue ' . format_money(receivables_overdue()) . '.', $rows, '/finance/receivables.php');
}

function ai_t_payables(array $a, array $user): array
{
    $rows = mfg_fetch("SELECT b.bill_no AS bill, s.name AS supplier, b.due_date AS due, b.total - b.paid_amount AS balance, GREATEST(DATEDIFF(:d, b.due_date), 0) AS days_overdue FROM supplier_invoices b JOIN suppliers s ON s.id = b.supplier_id WHERE b.status IN ('unpaid','partial') ORDER BY b.due_date LIMIT 30", [':d' => app_today()]);
    return ai_result('Payables ' . format_money(payables_total()) . ', of which overdue ' . format_money(payables_overdue()) . '.', $rows, '/finance/payables.php');
}

function ai_t_dispatch(array $a, array $user): array
{
    $rows = [];
    foreach (mfg_fetch("SELECT so.*, c.business_name FROM sales_orders so JOIN customers c ON c.id = so.customer_id WHERE so.status IN ('confirmed','partially_fulfilled') AND " . ai_so_scope() . ' ORDER BY so.required_date LIMIT 25') as $so) {
        $q = mfg_row('SELECT SUM(qty - qty_dispatched - qty_cancelled) outstanding FROM sales_order_items WHERE so_id = :s', [':s' => $so['id']]);
        $fg = mfg_row("SELECT COALESCE(SUM(l.qty_packed),0) packed, COALESCE(SUM(l.qty_fg),0) fg FROM mo_lines l JOIN manufacturing_orders m ON m.id = l.mo_id WHERE m.so_id = :s AND m.status <> 'cancelled'", [':s' => $so['id']]);
        $sh = mfg_row("SELECT * FROM shipments WHERE so_id = :s AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [':s' => $so['id']]);
        $gaps = [];
        if ($sh) { foreach (['forwarder' => 'forwarder', 'bl_awb_no' => 'BL/AWB', 'customs_ref' => 'customs ref'] as $k => $l) if (!$sh[$k]) $gaps[] = $l; if ($sh['lc_expiry'] && $sh['etd'] && $sh['lc_expiry'] < $sh['etd']) $gaps[] = 'LC expires before ETD'; }
        $rows[] = ['order' => $so['so_no'], 'buyer' => $so['business_name'], 'delivery' => $so['required_date'], 'to_ship' => (int) $q['outstanding'], 'in_fg_store' => (int) $fg['fg'], 'shipment' => $sh ? "{$sh['shipment_no']} {$sh['status']}, ETD " . fmt_date($sh['etd']) : 'not booked', 'missing' => implode(', ', $gaps)];
    }
    return ai_result(count($rows) . ' order(s) awaiting shipment.', $rows, '/sales/shipments.php');
}

function ai_t_trends(array $a, array $user): array
{
    $rows = [];
    for ($i = 5; $i >= 0; $i--) {
        $m = date('Y-m', strtotime(date('Y-m-01', strtotime(app_today())) . " -$i months"));
        $p = mfg_row('SELECT COALESCE(SUM(qty_output),0) o, COALESCE(SUM(target_qty),0) t FROM production_logs WHERE DATE_FORMAT(log_date, "%Y-%m") = :m', [':m' => $m]);
        $q = mfg_row("SELECT COALESCE(SUM(qty_reject),0) r, COALESCE(SUM(qty_inspected),0) i FROM inspections WHERE DATE_FORMAT(insp_date, '%Y-%m') = :m AND stage <> 'material'", [':m' => $m]);
        $so = mfg_row("SELECT COUNT(*) n, COALESCE(SUM(total),0) v FROM sales_orders WHERE DATE_FORMAT(order_date, '%Y-%m') = :m AND status NOT IN ('cancelled','rejected','draft')", [':m' => $m]);
        $rows[] = ['month' => $m, 'sewn' => (int) $p['o'], 'target' => (int) $p['t'], 'reject_pct' => $q['i'] > 0 ? round($q['r'] / $q['i'] * 100, 2) : 0, 'orders' => (int) $so['n'], 'order_value' => (float) $so['v']];
    }
    return ai_result('Six-month trend of production, rejection and orders booked.', $rows, '/reports/index.php');
}

function ai_t_feasibility(array $a, array $user): array
{
    $st = ai_style((string) $a['style']);
    $qty = (int) $a['qty']; $due = (string) $a['delivery_date'];
    if ($qty <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) || $due <= app_today()) throw new RuntimeException('Give a quantity above zero and a future delivery date as YYYY-MM-DD.');
    $rows = []; $blockers = []; $risks = [];
    $add = function (string $agent, string $finding, string $status = 'ok') use (&$rows, &$blockers, &$risks) {
        $rows[] = ['agent' => $agent, 'finding' => $finding, 'status' => $status];
        if ($status === 'blocker') $blockers[] = $finding; elseif ($status === 'risk') $risks[] = $finding;
    };
    $bom = bom_active((int) $st['id']) ?? bom_active((int) ($st['parent_id'] ?: $st['id']));

    // Material
    $matReady = app_today(); $shortages = [];
    if (!$bom) $add('Material', 'No active bill of materials, so material needs cannot be checked.', 'blocker');
    else {
        $variants = mfg_fetch('SELECT id AS product_id FROM products WHERE parent_id = :p AND is_active = 1', [':p' => $st['id']]) ?: [['product_id' => $st['id']]];
        $each = intdiv($qty, count($variants)); $extra = $qty - $each * count($variants);
        $lines = array_map(fn($v, $i) => ['product_id' => $v['product_id'], 'qty' => $each + ($i === 0 ? $extra : 0)], $variants, array_keys($variants));
        foreach (bom_explode((int) $bom['id'], $lines) as $mid => $r) {
            $mid = (int) $mid;
            $prod = mfg_row('SELECT * FROM products WHERE id = :i', [':i' => $mid]);
            $free = material_on_hand($mid) - material_allocated($mid) + material_on_order($mid);
            $short = round($r['qty'] - max(0, $free), 3);
            if ($short <= 0) continue;
            $lead = (int) $prod['lead_time_days'] ?: 14;
            $eta = date('Y-m-d', strtotime(app_today() . " +$lead days"));
            $matReady = max($matReady, $eta);
            $shortages[] = ['material_id' => $mid, 'code' => $prod['code'], 'name' => $prod['name'], 'qty' => ceil($short), 'unit' => $prod['base_unit'], 'eta' => $eta];
            $add('Material', "{$prod['name']}: need " . fmt_qty($r['qty']) . ", short " . fmt_qty(ceil($short)) . " {$prod['base_unit']}; $lead days lead time, earliest " . fmt_date($eta) . '.', $eta >= $due ? 'blocker' : 'risk');
        }
        if (!$shortages) $add('Material', 'All BOM materials are covered by free stock and open purchase orders.');
    }

    // Sampling
    $approved = (int) mfg_val("SELECT COUNT(*) FROM samples WHERE style_id = :s AND status = 'approved' AND stage IN ('pre_production','production')", [':s' => $st['id']]);
    $add('Order & Merchandising', $approved ? 'A pre-production sample is already approved for this style.' : 'No approved pre-production sample on file; sampling and buyer approval are needed before cutting.', $approved ? 'ok' : 'risk');
    if (!$approved) $matReady = max($matReady, date('Y-m-d', strtotime(app_today() . ' +10 days')));

    // Capacity
    $smv = (float) mfg_val('SELECT SUM(smv) FROM style_operations WHERE style_id = :s', [':s' => $st['id']]) ?: (float) ($bom['sam_minutes'] ?? 0);
    $hist = mfg_row('SELECT SUM(qty_output) o, SUM(workers * hours) h FROM production_logs WHERE log_date >= DATE_SUB(:d, INTERVAL 90 DAY)', [':d' => app_today()]);
    $start = date('Y-m-d', strtotime("$matReady +2 days"));
    $latestSew = date('Y-m-d', strtotime("$due -6 days"));
    $plan = []; $placed = 0;
    if ($latestSew <= $start) $add('Production Planning', 'Materials and samples cannot be ready early enough to sew before the delivery date.', 'blocker');
    else {
        $workdays = working_days_between($start, $latestSew);
        $lines = line_capacity(max(1, (int) ceil((strtotime($latestSew) - strtotime(app_today())) / 86400)));
        usort($lines, fn($x, $y) => $y['free'] <=> $x['free']);
        foreach ($lines as $l) {
            $perDay = $smv > 0 ? (int) floor($l['workers_planned'] * 480 * 0.65 / $smv) : (int) $l['daily_target'];
            $perDay = min($perDay ?: (int) $l['daily_target'], (int) $l['daily_target'] ?: PHP_INT_MAX);
            $loadDays = $l['daily_target'] > 0 ? (int) ceil($l['scheduled'] / $l['daily_target']) : 0;
            $freeDays = max(0, $workdays - max(0, $loadDays - working_days_between(app_today(), $start)));
            $can = min($qty - $placed, $freeDays * $perDay);
            if ($can <= 0) continue;
            $plan[] = ['line' => $l['code'], 'qty' => $can, 'per_day' => $perDay, 'days' => (int) ceil($can / max(1, $perDay))];
            if (($placed += $can) >= $qty) break;
        }
        $split = implode(', ', array_map(fn($p) => "{$p['line']} " . number_format($p['qty']) . " pcs ({$p['days']} days at {$p['per_day']}/day)", $plan));
        if ($placed >= $qty) $add('Production Planning', "Fits between " . fmt_date($start) . " and " . fmt_date($latestSew) . ": $split.", count($plan) > 2 ? 'risk' : 'ok');
        else $add('Production Planning', 'Only ' . number_format($placed) . ' of ' . number_format($qty) . " pcs fit before " . fmt_date($latestSew) . ($split ? " ($split)" : '') . '. Needs overtime, outsourcing or a later date.', 'blocker');
    }

    // Costing
    $unit = null;
    if ($bom && ai_allowed($user, ['costing.view', 'sales.create'])) {
        $unit = bom_unit_material_cost((int) $bom['id']) + (float) $bom['std_labour'] + (float) $bom['std_overhead'];
        $price = (float) ($a['unit_price'] ?? 0) ?: (float) $st['default_price'];
        $margin = $price > 0 ? ($price - $unit) / $price * 100 : 0;
        $min = (float) setting('min_order_margin_pct', '20');
        $text = ai_allowed($user, 'costing.view') ? 'Estimated cost ' . format_money($unit) . '/pc, margin ' . round($margin, 1) . '% at ' . format_money($price) : 'Margin at ' . format_money($price) . ($margin >= $min ? ' meets' : ' is below') . ' the company minimum';
        $add('Costing', $text . (empty($a['unit_price']) ? ' (list price assumed)' : '') . '.', $margin < 0 ? 'blocker' : ($margin < $min ? 'risk' : 'ok'));
    }
    // Quality, maintenance, workforce, finance
    $q = mfg_row("SELECT SUM(i.qty_inspected) n, SUM(i.qty_failed) f FROM inspections i JOIN manufacturing_orders m ON m.id = i.mo_id WHERE m.product_id = :s AND i.stage <> 'material'", [':s' => $st['id']]);
    if ($q['n'] > 0) { $fail = round($q['f'] / $q['n'] * 100, 1); $add('Quality', "This style's historical fail rate is $fail%.", $fail > 6 ? 'risk' : 'ok'); } else $add('Quality', 'No quality history for this style; plan tighter inline checks.', 'risk');
    $down = (int) mfg_val("SELECT COUNT(*) FROM machines WHERE status IN ('breakdown','under_maintenance')");
    $add('Maintenance', $down ? "$down machine(s) currently out of service." : 'All machines operational.', $down > 2 ? 'risk' : 'ok');
    $d = mfg_val('SELECT MAX(att_date) FROM attendance WHERE att_date <= :d', [':d' => app_today()]);
    if ($d) { $r = mfg_row("SELECT COUNT(*) n, SUM(status = 'absent') a FROM attendance WHERE att_date = :d", [':d' => $d]); $abs = $r['n'] ? round($r['a'] / $r['n'] * 100, 1) : 0; $add('HR & Workforce', "Absenteeism on " . fmt_date($d) . " was $abs%.", $abs > 8 ? 'risk' : 'ok'); }
    if (!empty($a['customer'])) {
        $c = ai_customer((string) $a['customer']);
        $overdue = (float) mfg_val("SELECT COALESCE(SUM(total - paid_amount - credited_amount),0) FROM sales_invoices WHERE customer_id = :c AND status IN ('unpaid','partial') AND due_date < :d", [':c' => $c['id'], ':d' => app_today()]);
        $add('Finance', $overdue > 0 ? "{$c['business_name']} has " . format_money($overdue) . ' overdue.' : "{$c['business_name']} has nothing overdue.", $overdue > 0 ? 'risk' : 'ok');
    }

    $verdict = $blockers ? 'NOT FEASIBLE as requested' : ($risks ? 'FEASIBLE WITH CONDITIONS' : 'FEASIBLE');
    $res = ai_result("$verdict: " . number_format($qty) . " × {$st['name']} by " . fmt_date($due) . '. ' . count($blockers) . ' blocker(s), ' . count($risks) . ' risk(s).', $rows, '',
        'Assumptions: 65% line efficiency, 480 minutes a day, six-day week, 6 days for finishing, QC and packing, 10 days for sampling if none is approved. Prediction, not a commitment.' . ($smv ? " SMV used: " . round($smv, 2) . '.' : ' No SMV on file; line targets used.'));
    $res['plan'] = ['style_id' => (int) $st['id'], 'style' => $st['name'], 'qty' => $qty, 'delivery_date' => $due, 'shortages' => $shortages, 'material_ready' => $matReady, 'sewing_start' => $start, 'lines' => $plan, 'feasible' => !$blockers];
    return $res;
}
