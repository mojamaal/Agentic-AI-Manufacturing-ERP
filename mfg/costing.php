<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('costing.view');

$status = input($_GET, 'status');
$mos = mfg_fetch("SELECT mo.id, mo.mo_no, mo.status, mo.qty_planned, mo.due_date, p.name style, c.business_name customer FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id LEFT JOIN customers c ON c.id = mo.customer_id WHERE mo.status <> 'cancelled'" . ($status === 'final' ? " AND mo.status IN ('completed','closed')" : ($status === 'open' ? " AND mo.status IN ('released','in_progress')" : '')) . ' ORDER BY mo.id DESC');
$rows = []; $tot = ['planned' => 0, 'actual' => 0, 'wip' => 0];
foreach ($mos as $m) { $c = mo_cost_summary((int) $m['id']); if ($c['actual_total'] <= 0 && $m['status'] === 'draft') continue; $rows[] = $m + ['c' => $c]; if ($m['status'] !== 'draft') { $tot['planned'] += $c['planned']['total']; $tot['actual'] += $c['actual_total']; } $tot['wip'] += $c['wip']; }
$cap = inventory_capital();
$pageTitle = 'Production costing';
require __DIR__ . '/../includes/header.php';
page_header('Production costing', 'What each manufacturing order really costs — materials, labour and overheads — compared with plan, and the margin it earns.', '');
nav_finance();
?>
<div class="grid grid-4 mb-4"><?= kpi('Raw materials', format_money_short($cap['raw']), 'boxes', 'blue', 'Capital in stores') ?><?= kpi('Work-in-progress', format_money_short($cap['wip']), 'factory', 'amber', 'Cost of garments still in production') ?><?= kpi('Finished goods', format_money_short($cap['fg']), 'package', 'green', 'Cost of garments in stock') ?><?php $all = max(1, $cap['raw'] + $cap['wip'] + $cap['fg']); ?>
  <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">Where the capital sits</span></div><div class="stack-bar mt-2"><span class="c-raw" style="width:<?= round($cap['raw'] / $all * 100) ?>%"></span><span class="c-wip" style="width:<?= round($cap['wip'] / $all * 100) ?>%"></span><span class="c-fg" style="width:<?= round($cap['fg'] / $all * 100) ?>%"></span></div><div class="legend"><span><i class="c-raw"></i>Raw</span><span><i class="c-wip"></i>WIP</span><span><i class="c-fg"></i>Finished</span></div></div></div>
<div class="card flush"><div style="padding:16px 16px 0"><div class="chip-group"><a class="chip <?= $status === '' ? 'active' : '' ?>" href="<?= e(query_with(['status' => null])) ?>">All</a><a class="chip <?= $status === 'open' ? 'active' : '' ?>" href="<?= e(query_with(['status' => 'open'])) ?>">In production</a><a class="chip <?= $status === 'final' ? 'active' : '' ?>" href="<?= e(query_with(['status' => 'final'])) ?>">Completed</a></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Order</th><th class="num">Planned cost</th><th class="num">Actual to date</th><th class="num">Materials</th><th class="num">Labour</th><th class="num">Overhead</th><th class="num">Cost / piece</th><th class="num">Variance</th><th class="num">Margin</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $r): $c = $r['c']; ?><tr><td class="strong"><a href="<?= e(app_url('/mfg/costing_view.php?id=' . $r['id'])) ?>"><?= e($r['mo_no']) ?></a><div class="cell-sub"><?= e($r['style']) ?> · <?= number_format($r['qty_planned']) ?> pcs</div></td><td class="num"><?= format_money_short($c['planned']['total']) ?></td><td class="num strong"><?= format_money_short($c['actual_total']) ?></td><td class="num"><?= format_money_short($c['material']) ?></td><td class="num"><?= format_money_short($c['labour']) ?></td><td class="num"><?= format_money_short($c['overhead']) ?></td>
<td class="num"><?= format_money($c['unit_actual']) ?><div class="cell-sub">plan <?= format_money($c['unit_planned']) ?></div></td><td class="num <?= ($c['variance'] ?? 0) > 0 ? 'text-error' : 'text-success' ?>"><?= $c['variance'] === null ? '<span class="text-muted">—</span>' : format_money_short($c['variance']) ?></td><td class="num"><?= format_money_short($c['margin']) ?><div class="cell-sub"><?= $c['is_final'] ? 'actual' : 'projected' ?></div></td><td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('calculator', 'No costed orders yet'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
