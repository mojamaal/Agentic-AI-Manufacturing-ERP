<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
if (!can('dashboard.view')) redirect(home_path_for(current_user()));

$pdo = db();
$period = resolve_report_period('this_month');
$from = $period['from']; $to = $period['to'];
$canFinance = can('reports.finance') || can('costing.view');
$val = fn(string $sql, array $p = []) => (float) mfg_val($sql, $p);

// ---- orders & production -------------------------------------------------
$openSO = (int) $val("SELECT COUNT(*) FROM sales_orders WHERE status IN ('confirmed','partially_fulfilled','dispatched')");
$pendingSO = (int) $val("SELECT COUNT(*) FROM sales_orders WHERE status = 'pending_approval'");
$inProd = (int) $val("SELECT COUNT(*) FROM manufacturing_orders WHERE status IN ('released','in_progress')");
$draftMO = (int) $val("SELECT COUNT(*) FROM manufacturing_orders WHERE status = 'draft'");
$lateMO = (int) $val("SELECT COUNT(*) FROM manufacturing_orders WHERE status IN ('released','in_progress') AND due_date < CURDATE()");
$awaitDel = (int) $val("SELECT COUNT(*) FROM sales_orders so WHERE so.status IN ('confirmed','partially_fulfilled') AND EXISTS (SELECT 1 FROM manufacturing_orders mo WHERE mo.so_id = so.id AND mo.status IN ('completed','closed'))");
$prodPeriod = mfg_row('SELECT COALESCE(SUM(qty_output),0) o, COALESCE(SUM(target_qty),0) t, COALESCE(SUM(qty_rework),0) r FROM production_logs WHERE log_date BETWEEN :f AND :t', [':f' => $from, ':t' => $to]);
$ach = (float) $prodPeriod['t'] > 0 ? round($prodPeriod['o'] / $prodPeriod['t'] * 100) : null;
$wipPcs = (int) $val("SELECT COALESCE(SUM(ml.qty_cut - ml.qty_fg - ml.qty_rejected),0) FROM mo_lines ml JOIN manufacturing_orders mo ON mo.id = ml.mo_id WHERE mo.status IN ('released','in_progress')");
$short = array_filter(can('mrp.view') ? mrp_calculate() : [], fn($r) => $r['shortage'] > 0);
$qs = quality_summary($from, $to);
$waste = mfg_row("SELECT COALESCE(SUM(consumed_fabric),0) u, COALESCE(SUM(planned_fabric),0) p FROM cutting_orders WHERE status IN ('cut','transferred') AND cut_date BETWEEN :f AND :t", [':f' => $from, ':t' => $to]);
$wastePct = (float) $waste['p'] > 0 ? round(((float) $waste['u'] - (float) $waste['p']) / (float) $waste['p'] * 100, 1) : 0;
$fgPcs = (int) $val("SELECT COALESCE(SUM(s.on_hand),0) FROM stock s JOIN products p ON p.id = s.product_id WHERE p.item_type = 'finished'");
$toDispatch = (int) $val("SELECT COALESCE(SUM(soi.qty - soi.qty_dispatched - soi.qty_cancelled),0) FROM sales_order_items soi JOIN sales_orders so ON so.id = soi.so_id WHERE so.status IN ('confirmed','partially_fulfilled')");
$machDown = (int) $val("SELECT COUNT(*) FROM machines WHERE status IN ('breakdown','under_maintenance')");
$tnaDelayed = (int) $val("SELECT COUNT(DISTINCT t.so_id) FROM tna_tasks t JOIN sales_orders so ON so.id = t.so_id WHERE t.status <> 'completed' AND t.planned_end < CURDATE() AND so.status NOT IN ('completed','cancelled','rejected')");
$qcPending = (int) $val("SELECT COUNT(*) FROM inspections WHERE status = 'submitted'");
$lowMat = array_filter(db()->query("SELECT id, name, base_unit, reorder_level FROM products WHERE item_type = 'material' AND is_active = 1 AND reorder_level > 0")->fetchAll(), fn($m) => material_on_hand((int) $m['id']) <= (float) $m['reorder_level']);

// ---- finance --------------------------------------------------------------
$tot = sales_totals([], $from, $to); $pnl = gl_pnl($from, $to); $cap = inventory_capital();
$ar = receivables_total(); $arOver = receivables_overdue(); $ap = payables_total(); $apOver = payables_overdue();

// ---- trends & lists ------------------------------------------------------
$trend = []; foreach (mfg_fetch('SELECT log_date d, SUM(qty_output) o, SUM(target_qty) t FROM production_logs WHERE log_date BETWEEN :f AND :t GROUP BY log_date', [':f' => $from, ':t' => $to]) as $r) $trend[$r['d']] = $r;
$labels = []; $vals = []; $tips = [];
// Long ranges plot the latest ten weeks, not the first.
for ($d = max(strtotime($from), strtotime($to . ' -69 days')); $d <= strtotime($to); $d += 86400) { $k = date('Y-m-d', $d); if (date('N', $d) == 7) continue; $labels[] = date('j M', $d); $vals[] = (int) ($trend[$k]['o'] ?? 0); $tips[] = date('D, j M', $d) . ' · target ' . number_format((int) ($trend[$k]['t'] ?? 0)); }
$perf = line_performance($from, $to);
$orders = mfg_fetch("SELECT mo.id, mo.mo_no, mo.due_date, mo.status, mo.qty_planned, p.name style, c.business_name customer FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id LEFT JOIN customers c ON c.id = mo.customer_id WHERE mo.status IN ('released','in_progress') ORDER BY mo.due_date IS NULL, mo.due_date LIMIT 7");
$topCust = sales_grouped('customer', [], $from, $to, 5); $maxC = max(1, ...array_map(fn($r) => (float) $r['net'], $topCust ?: [['net' => 1]]));
$hour = (int) date('G'); $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$allCap = max(1, $cap['raw'] + $cap['wip'] + $cap['fg']);

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
page_header($greeting . ', ' . explode(' ', current_user()['full_name'])[0], 'Factory overview for <strong>' . e($period['label']) . '</strong>' . ($period['preset'] ? ' (' . e(fmt_date($from)) . ' – ' . e(fmt_date($to)) . ')' : ''),
    (can('sales.create') ? '<a class="btn btn-primary" href="' . e(app_url('/sales/order_form.php')) . '">' . icon('plus', 16) . ' New customer order</a>' : '') . (can('reports.view') ? '<a class="btn btn-secondary" href="' . e(app_url('/reports/index.php')) . '">' . icon('bar-chart-3', 16) . ' Owner summary</a>' : ''));
render_period_filter($period);
$tiles = [
    [$lateMO, 'Orders past due date', '/mfg/orders.php?filter=late', 'red', can('mfg.view')],
    [$tnaDelayed, 'Orders with delayed milestones', '/mfg/tna.php?risk=delayed', 'red', can('tna.view')],
    [count($short), 'Material shortages', '/mfg/mrp.php', 'amber', can('mrp.view')],
    [$pendingSO, 'Customer orders to approve', '/sales/orders.php?status=pending_approval', 'amber', can('sales.approve')],
    [$draftMO, 'Manufacturing orders to release', '/mfg/orders.php?status=draft', 'blue', can('mo.release')],
    [$qcPending, 'Inspections to approve', '/mfg/quality.php?status=submitted', 'blue', can('qc.approve')],
    [$machDown, 'Machines out of service', '/mfg/machines.php?status=down', 'red', can('machines.view')],
    [$awaitDel, 'Orders ready to dispatch', '/sales/orders.php', 'green', can('delivery.view')],
];
$tiles = array_filter($tiles, fn($t) => $t[4] && $t[0] > 0);
?>
<?php if ($tiles): ?><div class="alert-tiles mt-4"><?php foreach ($tiles as [$n, $l, $href, $tone]): ?><a class="alert-tile <?= $tone ?>" href="<?= e(app_url($href)) ?>"><span class="at-n"><?= $n ?></span><span class="at-l"><?= e($l) ?></span></a><?php endforeach; ?></div><?php else: ?><div class="callout good mt-4 mb-4"><?= icon('check-circle-2', 16) ?> Nothing needs urgent attention right now.</div><?php endif; ?>

<div class="grid grid-5 mb-4">
  <?= kpi('Open customer orders', (string) $openSO, 'clipboard-list', 'blue', $pendingSO . ' awaiting approval', '/sales/orders.php') ?>
  <?= kpi('In production', (string) $inProd, 'factory', 'amber', number_format($wipPcs) . ' pcs work-in-progress · ' . $lateMO . ' late', '/mfg/orders.php?status=open') ?>
  <?= kpi('Pieces sewn', number_format($prodPeriod['o']), 'shirt', 'green', $ach !== null ? $ach . '% of target' : 'No targets recorded', '/mfg/production.php') ?>
  <?= kpi('Quality pass rate', $qs['insp'] > 0 ? $qs['pass_rate'] . '%' : '—', 'badge-check', $qs['pass_rate'] >= 95 || $qs['insp'] == 0 ? 'green' : 'amber', number_format($qs['fail']) . ' failed · ' . number_format($qs['rework']) . ' to rework', '/mfg/quality.php') ?>
  <?= kpi('Fabric use vs plan', ($wastePct > 0 ? '+' : '') . $wastePct . '%', 'scroll', $wastePct > (float) setting('fabric_wastage_alert_pct', '3') ? 'red' : 'green', 'Actual consumption vs BOM', '/reports/materials.php') ?>
</div>
<?php if ($canFinance): ?><div class="grid grid-5 mb-4">
  <?= kpi('Sales', format_money_short($tot['net']), 'banknote', 'green', (int) $tot['invoices'] . ' invoice(s)', '/sales/invoices.php') ?>
  <?= kpi('Cost of goods sold', format_money_short($pnl['cogs']), 'calculator', 'amber', 'Manufactured cost of garments sold', '/mfg/costing.php') ?>
  <?= kpi('Gross profit', format_money_short($pnl['gross_profit']), 'percent', $pnl['gross_profit'] >= 0 ? 'green' : 'red', number_format($pnl['gross_margin'], 1) . '% margin') ?>
  <?= kpi('Net profit', format_money_short($pnl['net_profit']), 'scale', $pnl['net_profit'] >= 0 ? 'green' : 'red', 'After factory & office expenses', '/finance/statements.php') ?>
  <?= kpi('Customers owe us', format_money_short($ar), 'wallet', 'amber', format_money_short($arOver) . ' overdue · we owe suppliers ' . format_money_short($ap), '/finance/receivables.php') ?>
</div><?php endif; ?>

<div class="layout-2-1 mb-4">
  <div class="card"><div class="card-head"><div><h3>Daily sewing output</h3><div class="sub">Pieces completed, all lines</div></div><a class="btn-ghost btn-sm" href="<?= e(app_url('/mfg/production.php')) ?>">Sewing &amp; WIP →</a></div><div class="chart-wrap" data-chart='<?= e(json_encode(['title' => 'Daily output', 'labels' => $labels, 'values' => $vals, 'tips' => $tips])) ?>'></div></div>
  <div class="card"><div class="card-head"><h3>Line performance</h3><span class="text-muted text-sm">output vs target</span></div>
    <?php foreach ($perf as $l): $a = $l['target'] > 0 ? round($l['output'] / $l['target'] * 100) : null; ?><div class="hbar-row"><span class="strong"><?= e($l['code']) ?></span><span class="hbar-track"><span class="hbar-fill" style="display:block;width:<?= min(100, (int) $a) ?>%;background:<?= $a !== null && $a < 70 ? 'var(--error)' : 'var(--primary)' ?>"></span></span><span class="hbar-val"><?= $a === null ? '—' : $a . '%' ?></span></div><?php endforeach; ?>
    <?php if (!$perf) echo '<div class="text-muted text-sm">No production lines.</div>'; ?></div>
</div>
<div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3>Orders in production</h3><div class="sub">Closest due dates first</div></div><a class="btn-ghost btn-sm" href="<?= e(app_url('/mfg/orders.php')) ?>">All orders →</a></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Order</th><th>Style / customer</th><th class="num">Qty</th><th style="width:220px">Finished goods</th><th>Due</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($orders as $o): $p = mo_progress((int) $o['id']); ?><tr><td class="strong"><a href="<?= e(app_url('/mfg/order_view.php?id=' . $o['id'])) ?>"><?= e($o['mo_no']) ?></a></td><td><?= e($o['style']) ?><div class="cell-sub"><?= e($o['customer'] ?: 'Stock') ?></div></td><td class="num"><?= number_format($o['qty_planned']) ?></td><td><?= pbar($p['pct'], $p['pct'] >= 100 ? 'good' : '', 'Cut ' . ($p['planned'] ? round($p['cut'] / $p['planned'] * 100) : 0) . '% · ' . $p['pct'] . '%') ?></td><td><?= due_chip($o['due_date']) ?></td><td><?= status_badge($o['status']) ?></td></tr><?php endforeach; ?></tbody></table>
  <?php if (!$orders) echo empty_state('factory', 'No orders in production'); ?></div></div>

<div class="grid grid-3 mb-4">
  <div class="card"><div class="card-head"><h3>Capital in inventory</h3><span class="strong"><?= format_money_short($cap['raw'] + $cap['wip'] + $cap['fg']) ?></span></div>
    <div class="stack-bar"><span class="c-raw" style="width:<?= round($cap['raw'] / $allCap * 100, 1) ?>%"></span><span class="c-wip" style="width:<?= round($cap['wip'] / $allCap * 100, 1) ?>%"></span><span class="c-fg" style="width:<?= round($cap['fg'] / $allCap * 100, 1) ?>%"></span></div>
    <div class="list-rows mt-4"><div><span><i class="c-raw" style="display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:8px"></i>Raw materials</span><strong><?= format_money_short($cap['raw']) ?></strong></div><div><span><i class="c-wip" style="display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:8px"></i>Work-in-progress</span><strong><?= format_money_short($cap['wip']) ?></strong></div><div><span><i class="c-fg" style="display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:8px"></i>Finished goods</span><strong><?= format_money_short($cap['fg']) ?></strong></div></div></div>
  <div class="card"><div class="card-head"><h3>Materials to watch</h3><a class="btn-ghost btn-sm" href="<?= e(app_url('/mfg/mrp.php')) ?>">Plan →</a></div><div class="list-rows">
    <?php foreach (array_slice($short, 0, 4) as $r): ?><a href="<?= e(app_url('/mfg/mrp.php')) ?>"><span><span class="strong"><?= e($r['name']) ?></span><div class="cell-sub">Needed for open orders</div></span><span class="badge badge-error">Short <?= fmt_qty($r['shortage']) ?> <?= e($r['unit']) ?></span></a><?php endforeach; ?>
    <?php foreach (array_slice(array_filter($lowMat, fn($m) => !in_array($m['id'], array_column($short, 'material_id'))), 0, 4 - min(4, count($short))) as $m): ?><a href="<?= e(app_url('/mfg/materials.php?filter=low')) ?>"><span class="strong"><?= e($m['name']) ?></span><span class="badge badge-warning">Reorder</span></a><?php endforeach; ?>
    <?php if (!$short && !$lowMat) echo '<div class="text-muted text-sm">Stores are healthy.</div>'; ?></div></div>
  <div class="card"><div class="card-head"><h3>Top defects</h3><a class="btn-ghost btn-sm" href="<?= e(app_url('/mfg/quality.php')) ?>">Quality →</a></div>
    <?php $mx = max(1, ...array_map(fn($d) => (float) $d['q'], $qs['defects'] ?: [['q' => 1]])); foreach (array_slice($qs['defects'], 0, 5) as $d): ?><div class="hbar-row"><span class="strong" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($d['name']) ?></span><span class="hbar-track"><span class="hbar-fill" style="display:block;width:<?= round($d['q'] / $mx * 100) ?>%"></span></span><span class="hbar-val"><?= fmt_qty($d['q']) ?></span></div><?php endforeach; if (!$qs['defects']) echo '<div class="text-muted text-sm">No defects recorded in this period.</div>'; ?></div>
</div>
<div class="grid grid-3 mb-4">
  <div class="card"><div class="card-head"><h3>Finished goods &amp; dispatch</h3><a class="btn-ghost btn-sm" href="<?= e(app_url('/mfg/fg_stock.php')) ?>">Stock →</a></div><div class="list-rows"><div><span>Pieces in finished goods</span><strong><?= number_format($fgPcs) ?></strong></div><div><span>Ordered, not yet dispatched</span><strong><?= number_format($toDispatch) ?></strong></div><div><span>Orders ready to dispatch</span><strong><?= $awaitDel ?></strong></div></div></div>
  <div class="card"><div class="card-head"><h3>Top customers</h3></div><?php foreach ($topCust as $r): ?><div class="hbar-row"><a class="strong" href="<?= e(app_url('/sales/customer_view.php?id=' . $r['k'])) ?>"><?= e($r['label']) ?></a><span class="hbar-track"><span class="hbar-fill" style="display:block;width:<?= round($r['net'] / $maxC * 100) ?>%"></span></span><span class="hbar-val"><?= format_money_short($r['net']) ?></span></div><?php endforeach; if (!$topCust) echo '<div class="text-muted text-sm">No sales in this period.</div>'; ?></div>
  <div class="card"><div class="card-head"><h3>Quick actions</h3></div><div class="quick-grid">
    <?php foreach ([['/sales/order_form.php', 'New customer order', 'clipboard-plus', 'sales.create'], ['/mfg/order_form.php', 'New manufacturing order', 'factory', 'mo.create'], ['/mfg/production_log.php', 'Record sewing output', 'shirt', 'production.record'], ['/mfg/inspection_form.php', 'New inspection', 'badge-check', 'qc.inspect'], ['/mfg/issue.php', 'Issue materials', 'arrow-right-from-line', 'materials.issue'], ['/hr/attendance.php', 'Mark attendance', 'calendar-check', 'hr.manage']] as [$h, $l, $ic, $pm]) if (can($pm)): ?><a href="<?= e(app_url($h)) ?>"><span class="icon-tile sm"><?= icon($ic, 16) ?></span><?= e($l) ?></a><?php endif; ?></div></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
