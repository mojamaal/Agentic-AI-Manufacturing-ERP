<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

if (is_post()) {
    verify_csrf(); if (!can('planning.manage')) deny_access();
    try {
        switch (input($_POST, 'action')) {
            case 'add': schedule_add(input_int($_POST, 'mo_id'), input_int($_POST, 'line_id'), input_int($_POST, 'qty'), input_date($_POST, 'start', app_today()), input_date($_POST, 'end', app_today()), input($_POST, 'note')); flash('success', 'Order scheduled on the line.'); break;
            case 'reassign': schedule_reassign(input_int($_POST, 'sched_id'), input_int($_POST, 'line_id'), input_date($_POST, 'start'), input_date($_POST, 'end')); flash('success', 'Unfinished quantity moved to the new line.'); break;
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/mfg/planning.php');
}
$slots = schedule_overview(); $cap = line_capacity(14);
$moFocus = input_int($_GET, 'mo_id');
$unsched = mfg_fetch("SELECT mo.id, mo.mo_no, mo.qty_planned, mo.due_date, mo.status, mo.priority, p.name, c.business_name AS customer, mo.qty_planned - COALESCE((SELECT SUM(qty) FROM mo_schedule s WHERE s.mo_id = mo.id AND s.status IN ('planned','active')),0) AS left_qty
    FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id LEFT JOIN customers c ON c.id = mo.customer_id WHERE mo.status IN ('draft','released','in_progress') HAVING left_qty > 0 ORDER BY mo.due_date");
$min = app_today(); $max = date('Y-m-d', strtotime(app_today() . ' +21 days'));
foreach ($slots as $s) { $min = min($min, $s['start_date']); $max = max($max, $s['end_date']); }
$min = max($min, date('Y-m-d', strtotime(app_today() . ' -45 days'))); $min = date('Y-m-d', strtotime($min . ' -2 days')); $max = date('Y-m-d', strtotime($max . ' +2 days'));
$span = max(1, (strtotime($max) - strtotime($min)) / 86400);
$behind = count(array_filter($slots, fn($s) => $s['behind'] || $s['overdue'])); $risk = count(array_filter($slots, fn($s) => $s['due_risk']));
$pageTitle = 'Production planning';
require __DIR__ . '/../includes/header.php';
page_header('Production planning', 'Decide which order runs on which line and when. Bars fill as sewing output is recorded; red means the line is behind plan.', can('planning.manage') ? '<button class="btn btn-primary" data-modal-open="#schedModal">' . icon('plus', 16) . ' Schedule an order</button>' : '');
nav_planning();
?>
<div class="grid grid-4 mb-4"><?= kpi('Scheduled slots', (string) count($slots), 'calendar-range', 'blue', 'Orders on lines') ?><?= kpi('Behind schedule', (string) $behind, 'alarm-clock', $behind ? 'red' : 'green', 'Output below plan to date') ?><?= kpi('Finish after due date', (string) $risk, 'alert-triangle', $risk ? 'amber' : 'green', 'Schedule ends later than the order due date') ?><?= kpi('Not yet scheduled', (string) count($unsched), 'inbox', $unsched ? 'amber' : 'green', 'Orders with unallocated pieces') ?></div>
<div class="card mb-4"><div class="card-head"><div><h3>Line capacity — next 14 days</h3><div class="sub">Scheduled work against available line capacity (illustrative daily targets)</div></div></div>
  <div class="grid grid-5"><?php foreach ($cap as $c): $tone = $c['util'] > 100 ? 'bad' : ($c['util'] >= 85 ? 'warn' : ''); ?><div><div class="flex justify-between"><strong><?= e($c['code']) ?></strong><span class="text-sm <?= $c['util'] > 100 ? 'text-error' : 'text-secondary' ?>"><?= $c['util'] ?>%</span></div><?= pbar(min(100, $c['util']), $tone) ?><div class="cell-sub mt-1"><?= number_format($c['daily_target']) ?>/day · <?= number_format($c['free']) ?> pcs free</div></div><?php endforeach; ?></div></div>
<div class="card mb-4"><div class="card-head"><div><h3>Schedule</h3><div class="sub"><?= e(fmt_date($min)) ?> – <?= e(fmt_date($max)) ?></div></div><div class="legend" style="margin:0"><span><i style="background:var(--info)"></i>On track</span><span><i style="background:#E0A526"></i>Ends after due</span><span><i style="background:var(--error)"></i>Behind</span></div></div>
<?php if (!$slots): echo empty_state('calendar-range', 'Nothing scheduled', 'Schedule a manufacturing order onto a sewing line.'); else: ?>
<div class="gantt"><div class="gantt-head"><div>Order</div><div class="gantt-scale"><?php for ($d = 0; $d <= $span; $d += 7): ?><span style="left:<?= round($d / $span * 100, 2) ?>%"><?= e(date('j M', strtotime($min . " +$d days"))) ?></span><?php endfor; ?></div></div>
<?php $cur = null; foreach ($slots as $s): if ($cur !== $s['line_id']): $cur = $s['line_id']; ?><div style="padding:10px 0 2px;font-weight:800;font-size:12px;letter-spacing:.05em;text-transform:uppercase;color:var(--primary)"><?= e($s['line_code']) ?> · <?= e($s['line_name']) ?></div><?php endif;
  $tone = ($s['behind'] || $s['overdue']) ? 'bad' : ($s['due_risk'] ? 'warn' : ''); ?>
  <div class="gantt-row"><div class="gantt-label"><div class="gl-t"><a href="<?= e(app_url('/mfg/order_view.php?id=' . $s['mo_id'])) ?>"><?= e($s['mo_no']) ?></a> · <?= e($s['style']) ?></div><div class="gl-s"><?= number_format($s['produced']) ?> / <?= number_format($s['qty']) ?> pcs · <?= (int) $s['daily_target'] ?>/day<?= $s['behind'] ? ' · <span class="text-error">behind by ' . number_format($s['gap']) . '</span>' : '' ?></div></div>
    <div class="gantt-lane"><?= gantt_bar($s['start_date'], $s['end_date'], $min, $max, $s['pct'], $tone) ?><?= gantt_today($min, $max) ?></div></div>
  <?php if (can('planning.manage') && ($s['behind'] || $s['overdue'])): ?><div class="text-sm" style="padding:0 0 8px 242px"><button class="link-btn" data-modal-open="#reassign<?= (int) $s['id'] ?>">Move unfinished pieces to another line →</button></div>
  <div class="modal-overlay" id="reassign<?= (int) $s['id'] ?>" hidden><div class="modal sm"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reassign"><input type="hidden" name="sched_id" value="<?= (int) $s['id'] ?>"><div class="modal-header"><h3>Reassign <?= e($s['mo_no']) ?></h3><button class="modal-close" type="button" data-modal-close>&times;</button></div>
    <div style="padding:18px"><p class="text-secondary text-sm">Pieces already produced on <?= e($s['line_code']) ?> stay there; the remaining <?= number_format(max(0, $s['qty'] - $s['produced'])) ?> pcs move to the line you choose.</p><div class="form-group"><label>New line</label><select class="form-control" name="line_id"><?= line_options(null) ?></select></div><div class="form-row"><div class="form-group"><label>Start</label><input class="form-control" type="date" name="start" value="<?= e(app_today()) ?>"></div><div class="form-group"><label>Finish</label><input class="form-control" type="date" name="end" value="<?= e(max($s['end_date'], date('Y-m-d', strtotime(app_today() . ' +5 days')))) ?>"></div></div></div>
    <div class="modal-footer"><button class="btn btn-secondary" type="button" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Move</button></div></form></div></div><?php endif; ?>
<?php endforeach; ?></div><?php endif; ?></div>
<?php if ($unsched): ?><div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><h3>Orders waiting to be scheduled</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Order</th><th>Style / customer</th><th class="num">Unscheduled</th><th>Due</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($unsched as $u): ?><tr><td class="strong"><a href="<?= e(app_url('/mfg/order_view.php?id=' . $u['id'])) ?>"><?= e($u['mo_no']) ?></a> <?= priority_badge($u['priority']) ?></td><td><?= e($u['name']) ?><div class="cell-sub"><?= e($u['customer'] ?: 'Stock') ?></div></td><td class="num strong"><?= number_format($u['left_qty']) ?></td><td><?= due_chip($u['due_date']) ?></td><td><?= status_badge($u['status']) ?></td><td class="actions"><?php if (can('planning.manage')): ?><button class="btn btn-secondary btn-sm" data-modal-open="#schedModal" onclick="document.getElementById('sMo').value=<?= (int) $u['id'] ?>;document.getElementById('sQty').value=<?= (int) $u['left_qty'] ?>">Schedule</button><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php if (can('planning.manage')): ?><div class="modal-overlay" id="schedModal" hidden><div class="modal"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add"><div class="modal-header"><h3>Schedule an order on a line</h3><button class="modal-close" type="button" data-modal-close>&times;</button></div><div style="padding:18px">
  <div class="form-group"><label>Manufacturing order</label><select class="form-control" name="mo_id" id="sMo" required><?php foreach ($unsched as $u): ?><option value="<?= (int) $u['id'] ?>" <?= $moFocus === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['mo_no'] . ' · ' . $u['name'] . ' · ' . number_format($u['left_qty']) . ' left') ?></option><?php endforeach; ?></select></div>
  <div class="form-row"><div class="form-group"><label>Line</label><select class="form-control" name="line_id"><?= line_options(null) ?></select></div><div class="form-group"><label>Pieces</label><input class="form-control" type="number" name="qty" id="sQty" min="1" required></div></div>
  <div class="form-row"><div class="form-group"><label>Start</label><input class="form-control" type="date" name="start" value="<?= e(app_today()) ?>"></div><div class="form-group"><label>Finish</label><input class="form-control" type="date" name="end" value="<?= e(date('Y-m-d', strtotime(app_today() . ' +7 days'))) ?>"></div></div>
  <div class="form-group mb-0"><label>Note</label><input class="form-control" name="note"></div></div><div class="modal-footer"><button class="btn btn-secondary" type="button" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Schedule</button></div></form></div></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
