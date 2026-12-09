<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('tna.view');

if (is_post() && can('tna.manage')) {
    verify_csrf();
    try { $n = tna_generate(input_int($_POST, 'so_id')); flash('success', "Time & action plan created with $n milestones."); redirect('/mfg/tna_view.php?so_id=' . input_int($_POST, 'so_id')); }
    catch (RuntimeException $e) { flash('error', $e->getMessage()); redirect('/mfg/tna.php'); }
}
$sos = mfg_fetch("SELECT so.id, so.so_no, so.status, so.order_date, so.required_date, c.business_name, (SELECT COUNT(*) FROM tna_tasks WHERE so_id = so.id) AS tasks FROM sales_orders so JOIN customers c ON c.id = so.customer_id WHERE so.status NOT IN ('draft','pending_approval','rejected','cancelled') ORDER BY so.required_date");
$plans = []; $noPlan = [];
foreach ($sos as $s) {
    if ($s['tasks'] > 0) { tna_autosync((int) $s['id']); $s['r'] = tna_order_risk((int) $s['id']); if ($s['status'] === 'completed' && $s['r']['risk'] === 'done') $s['archived'] = true; $plans[] = $s; }
    elseif ($s['status'] !== 'completed' && $s['required_date']) $noPlan[] = $s;
}
$risk = input($_GET, 'risk');
$active = array_filter($plans, fn($p) => empty($p['archived']));
$show = $risk ? array_filter($plans, fn($p) => $p['r']['risk'] === $risk) : $active;
$cc = array_count_values(array_map(fn($p) => $p['r']['risk'], $active));
$min = date('Y-m-d', strtotime(app_today() . ' -40 days')); $max = date('Y-m-d', strtotime(app_today() . ' +40 days'));
$pageTitle = 'Time & action';
require __DIR__ . '/../includes/header.php';
page_header('Time & action (TNA)', 'For every customer order: the milestones that must happen before delivery, who owns them, and whether the delivery date is still safe.', '');
nav_planning();
?>
<div class="grid grid-4 mb-4"><?= kpi('Delayed', (string) ($cc['delayed'] ?? 0), 'alarm-clock', ($cc['delayed'] ?? 0) ? 'red' : 'green', 'Orders with overdue milestones', '/mfg/tna.php?risk=delayed') ?><?= kpi('At risk', (string) ($cc['at_risk'] ?? 0), 'alert-triangle', ($cc['at_risk'] ?? 0) ? 'amber' : 'green', 'Several milestones due within 3 days', '/mfg/tna.php?risk=at_risk') ?><?= kpi('On track', (string) ($cc['on_track'] ?? 0), 'check-circle-2', 'green', 'Everything on schedule', '/mfg/tna.php?risk=on_track') ?><?= kpi('No plan yet', (string) count($noPlan), 'file-question', $noPlan ? 'amber' : 'gray', 'Confirmed orders without a TNA') ?></div>
<div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div class="chip-group"><a class="chip <?= $risk === '' ? 'active' : '' ?>" href="<?= e(query_with(['risk' => null])) ?>">Active orders</a><?php foreach (['delayed' => 'Delayed', 'at_risk' => 'At risk', 'on_track' => 'On track', 'done' => 'Completed'] as $k => $l): ?><a class="chip <?= $risk === $k ? 'active' : '' ?>" href="<?= e(query_with(['risk' => $k])) ?>"><?= $l ?></a><?php endforeach; ?></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Customer order</th><th>Delivery date</th><th style="width:210px">Milestones</th><th>Next milestone</th><th>Delivery risk</th><th></th></tr></thead><tbody>
<?php foreach ($show as $p): $r = $p['r']; $tone = ['delayed' => 'error', 'at_risk' => 'warning', 'on_track' => 'success', 'done' => 'neutral'][$r['risk']] ?? 'neutral'; ?><tr><td class="strong"><a href="<?= e(app_url('/mfg/tna_view.php?so_id=' . $p['id'])) ?>"><?= e($p['so_no']) ?></a><div class="cell-sub"><?= e($p['business_name']) ?></div></td><td><?= due_chip($p['required_date'], $p['status'] === 'completed') ?></td><td><?= pbar($r['total'] ? $r['done'] / $r['total'] * 100 : 0, $r['delayed'] ? 'bad' : '', $r['done'] . '/' . $r['total']) ?></td>
<td class="text-secondary"><?php if ($r['next']): ?><?= e($r['next']['name']) ?><div class="cell-sub"><?= e(fmt_date($r['next']['planned_end'])) ?> · <span class="text-<?= $r['next']['state']['tone'] === 'error' ? 'error' : 'secondary' ?>"><?= e($r['next']['state']['label']) ?></span></div><?php else: ?>All done<?php endif; ?></td><td><span class="badge badge-<?= $tone ?>"><?= ['delayed' => 'Delayed', 'at_risk' => 'At risk', 'on_track' => 'On track', 'done' => 'Completed'][$r['risk']] ?? '' ?></span><?= $r['delayed'] ? '<div class="cell-sub">' . $r['delayed'] . ' milestone(s) late</div>' : '' ?></td><td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(app_url('/mfg/tna_view.php?so_id=' . $p['id'])) ?>">Open</a></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$show) echo empty_state('timer', 'No orders in this view'); ?></div></div>
<?php if ($noPlan && can('tna.manage')): ?><div class="card flush"><div class="card-head" style="padding:16px 16px 0"><div><h3>Orders without a time &amp; action plan</h3><div class="sub">One click creates the standard milestones, back-planned from the delivery date.</div></div></div><div class="table-wrap"><table class="data-table"><tbody><?php foreach ($noPlan as $n): ?><tr><td class="strong"><?= e($n['so_no']) ?><div class="cell-sub"><?= e($n['business_name']) ?></div></td><td><?= due_chip($n['required_date']) ?></td><td class="actions"><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="so_id" value="<?= (int) $n['id'] ?>"><button class="btn btn-primary btn-sm" type="submit">Create TNA</button></form></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
