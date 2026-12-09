<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('reports.view');

$period = resolve_report_period('this_month');
$from = $period['from']; $to = $period['to'];
$prod = mfg_row('SELECT COALESCE(SUM(qty_output),0) o, COALESCE(SUM(target_qty),0) t FROM production_logs WHERE log_date BETWEEN :f AND :t', [':f' => $from, ':t' => $to]);
$fgRecv = (int) mfg_val('SELECT COALESCE(SUM(qty_total),0) FROM fg_receipts WHERE rec_date BETWEEN :f AND :t', [':f' => $from, ':t' => $to]);
$perf = line_performance($from, $to); usort($perf, fn($a, $b) => ($b['target'] ? $b['output'] / $b['target'] : 0) <=> ($a['target'] ? $a['output'] / $a['target'] : 0));
$best = $perf[0] ?? null;
$cuts = mfg_row("SELECT COALESCE(SUM(consumed_fabric),0) u, COALESCE(SUM(planned_fabric),0) p, COUNT(*) n FROM cutting_orders WHERE status IN ('cut','transferred') AND cut_date BETWEEN :f AND :t", [':f' => $from, ':t' => $to]);
$wasteM = (float) $cuts['u'] - (float) $cuts['p']; $fabCost = $wasteM > 0 ? $wasteM * (float) mfg_val("SELECT AVG(avg_cost) FROM products WHERE material_group = 'fabric' AND avg_cost > 0") : 0;
$qs = quality_summary($from, $to);
$mos = mfg_fetch("SELECT mo.id, mo.mo_no, mo.status, p.name FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id WHERE mo.status IN ('in_progress','completed','closed') AND (mo.created_at <= :t) ORDER BY mo.id DESC LIMIT 8", [':t' => $to . ' 23:59:59']);
$can = can('costing.view');
$pnl = can('reports.finance') ? gl_pnl($from, $to) : null; $cap = can('reports.finance') ? inventory_capital() : null;
$sales = sales_totals([], $from, $to);
$pageTitle = 'Owner summary';
require __DIR__ . '/../includes/header.php';
page_header('Owner summary', 'One page that answers the questions an owner asks every month — without anyone combining data from different departments.', '');
nav_reports();
render_period_filter($period);
?>
<div class="card mt-4 mb-4" style="background:var(--primary-soft);border-color:#B9DDE3"><div class="strong" style="font-size:15px">“How many garments did we manufacture <?= $period['preset'] ? e(strtolower($period['label'])) : 'between ' . e(fmt_date($from)) . ' and ' . e(fmt_date($to)) ?>, which line performed best, how much fabric did we use and waste, how many failed inspection, and what did each order cost us?”</div></div>
<div class="grid grid-3 mb-4">
  <div class="card"><div class="kpi-label">Garments manufactured</div><div class="kpi-value hero"><?= number_format($prod['o']) ?></div><div class="kpi-desc">sewn in the period · <?= number_format($fgRecv) ?> received into finished goods<?= $prod['t'] ? ' · ' . round($prod['o'] / $prod['t'] * 100) . '% of target' : '' ?></div></div>
  <div class="card"><div class="kpi-label">Best performing line</div><div class="kpi-value hero" style="font-size:26px"><?= $best && $best['target'] ? e($best['code']) : '—' ?></div><div class="kpi-desc"><?= $best && $best['target'] ? round($best['output'] / $best['target'] * 100) . '% of target · ' . number_format($best['output']) . ' pcs' : 'No production recorded' ?></div></div>
  <div class="card"><div class="kpi-label">Fabric used vs planned</div><div class="kpi-value hero" style="font-size:26px"><?= number_format($cuts['u']) ?> m</div><div class="kpi-desc">planned <?= number_format($cuts['p']) ?> m · <span class="<?= $wasteM > 0 ? 'text-error' : 'text-success' ?>"><?= $wasteM > 0 ? 'wasted ' : 'saved ' ?><?= number_format(abs($wasteM)) ?> m<?= $fabCost > 0 ? ' (≈ ' . format_money_short($fabCost) . ')' : '' ?></span></div></div>
  <div class="card"><div class="kpi-label">Failed inspection</div><div class="kpi-value hero"><?= number_format($qs['fail']) ?></div><div class="kpi-desc">of <?= number_format($qs['insp']) ?> inspected · pass rate <?= $qs['pass_rate'] ?>%</div></div>
  <div class="card"><div class="kpi-label">Sales invoiced</div><div class="kpi-value hero"><?= format_money_short($sales['net']) ?></div><div class="kpi-desc"><?= (int) $sales['invoices'] ?> invoice(s)</div></div>
  <?php if ($pnl): ?><div class="card"><div class="kpi-label">Net profit</div><div class="kpi-value hero <?= $pnl['net_profit'] >= 0 ? 'tone-pos' : 'tone-neg' ?>"><?= format_money_short($pnl['net_profit']) ?></div><div class="kpi-desc">Gross margin <?= number_format($pnl['gross_margin'], 1) ?>%</div></div><?php endif; ?>
</div>
<div class="grid grid-2 mb-4">
  <div class="card flush"><div class="card-head" style="padding:16px 16px 0"><h3>Line league table</h3><a class="btn-ghost btn-sm" href="<?= e(app_url('/reports/production.php')) ?>">Production report →</a></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Line</th><th class="num">Output</th><th class="num">Target</th><th style="width:150px">Achieved</th></tr></thead><tbody><?php foreach ($perf as $l): $a = $l['target'] ? round($l['output'] / $l['target'] * 100) : null; ?><tr><td class="strong"><?= e($l['code']) ?></td><td class="num"><?= number_format($l['output']) ?></td><td class="num text-secondary"><?= number_format($l['target']) ?></td><td><?= $a === null ? '—' : pbar($a, $a >= 90 ? 'good' : ($a >= 70 ? 'warn' : 'bad'), $a . '%') ?></td></tr><?php endforeach; ?></tbody></table></div></div>
  <div class="card flush"><div class="card-head" style="padding:16px 16px 0"><h3>What each order cost</h3><?php if ($can): ?><a class="btn-ghost btn-sm" href="<?= e(app_url('/reports/profitability.php')) ?>">Profitability →</a><?php endif; ?></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Order</th><th class="num">Cost / pc</th><th class="num">Planned</th><th class="num">Margin</th></tr></thead><tbody>
  <?php foreach ($mos as $m): if ($can): $c = mo_cost_summary((int) $m['id']); ?><tr><td class="strong"><a href="<?= e(app_url('/mfg/costing_view.php?id=' . $m['id'])) ?>"><?= e($m['mo_no']) ?></a><div class="cell-sub"><?= e($m['name']) ?></div></td><td class="num strong"><?= format_money($c['unit_actual']) ?></td><td class="num text-secondary"><?= format_money($c['unit_planned']) ?></td><td class="num"><?= $c['revenue'] > 0 ? round($c['margin'] / $c['revenue'] * 100, 1) . '%' : '—' ?></td></tr><?php else: ?><tr><td><?= e($m['mo_no']) ?></td><td colspan="3" class="text-muted">Costing is restricted</td></tr><?php endif; endforeach; ?></tbody></table></div></div>
</div>
<?php if ($cap): ?><div class="card mb-4"><div class="card-head"><h3>Capital tied up in inventory</h3></div><div class="grid grid-3"><div><div class="kpi-label">Raw materials</div><div class="kpi-value"><?= format_money_short($cap['raw']) ?></div></div><div><div class="kpi-label">Work-in-progress</div><div class="kpi-value"><?= format_money_short($cap['wip']) ?></div></div><div><div class="kpi-label">Finished goods</div><div class="kpi-value"><?= format_money_short($cap['fg']) ?></div></div></div></div><?php endif; ?>
<div class="grid grid-4"><?php foreach ([['/reports/production.php', 'Production report', 'Output, efficiency, line & order progress', 'factory'], ['/reports/materials.php', 'Materials & wastage', 'Consumption vs plan, fabric wastage', 'boxes'], ['/reports/quality.php', 'Quality report', 'Defects by stage, line, product', 'badge-check'], ['/reports/sales.php', 'Sales report', 'By customer, product, month', 'bar-chart-3']] as [$h, $t, $d, $ic]): ?><a class="card" href="<?= e(app_url($h)) ?>" style="display:block"><span class="icon-tile sm"><?= icon($ic, 16) ?></span><div class="strong mt-2"><?= e($t) ?></div><div class="text-secondary text-sm"><?= e($d) ?></div></a><?php endforeach; ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
