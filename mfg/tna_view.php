<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('tna.view');

$soId = input_int($_GET, 'so_id');
$so = $soId ? mfg_row('SELECT so.*, c.business_name FROM sales_orders so JOIN customers c ON c.id = so.customer_id WHERE so.id = :id', [':id' => $soId]) : null;
if (!$so) redirect('/mfg/tna.php');
if (is_post()) {
    verify_csrf(); if (!can('tna.manage')) deny_access();
    try {
        $a = input($_POST, 'action'); $tid = input_int($_POST, 'task_id');
        if ($a === 'update') { tna_update($tid, input($_POST, 'status'), input_date($_POST, 'actual_start'), input_date($_POST, 'actual_end'), input($_POST, 'remarks')); flash('success', 'Milestone updated.'); }
        if ($a === 'reschedule') { tna_reschedule($tid, input_date($_POST, 'start', app_today()), input_date($_POST, 'end', app_today())); flash('success', 'Milestone rescheduled.'); }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/mfg/tna_view.php?so_id=' . $soId);
}
tna_autosync($soId);
$tasks = mfg_fetch('SELECT * FROM tna_tasks WHERE so_id = :s ORDER BY seq', [':s' => $soId]); $r = tna_order_risk($soId);
$mos = mfg_fetch('SELECT id, mo_no, status FROM manufacturing_orders WHERE so_id = :s', [':s' => $soId]);
$stage = so_production_stage($so);
$min = $tasks ? min(array_column($tasks, 'planned_start')) : app_today(); $max = $tasks ? max($so['required_date'] ?: app_today(), max(array_column($tasks, 'planned_end'))) : app_today();
$pageTitle = 'TNA ' . $so['so_no'];
require __DIR__ . '/../includes/header.php';
page_header('Time & action · ' . $so['so_no'], e($so['business_name']) . ' · delivery ' . e(fmt_date($so['required_date'])), '<a class="btn btn-secondary" href="' . e(app_url('/sales/order_view.php?id=' . $soId)) . '">Customer order</a>', [['Time & action', '/mfg/tna.php'], [$so['so_no'], null]]);
if ($r['risk'] === 'delayed') echo next_step('alarm-clock', $r['delayed'] . ' milestone(s) are late', 'Delivery on ' . e(fmt_date($so['required_date'])) . ' is at risk. Reschedule the plan or take corrective action (extra line, overtime, partial shipment).', '', 'bad');
elseif ($r['risk'] === 'at_risk') echo next_step('alert-triangle', 'Several milestones are due very soon', 'Check that departments are ready.', '', 'warn');
elseif ($r['risk'] === 'done') echo next_step('check-circle-2', 'All milestones complete', '', '', 'good');
?>
<div class="hero-strip"><div><div class="hl">Production status</div><div class="hv" style="font-size:16px"><?= e($stage['label']) ?></div></div><div><div class="hl">Milestones</div><div class="hv"><?= $r['done'] ?> / <?= $r['total'] ?></div></div><div><div class="hl">Delivery</div><div class="hv" style="font-size:16px"><?= e(fmt_date($so['required_date'])) ?></div><div class="hs"><?= $so['status'] === 'completed' ? '' : due_chip($so['required_date'], false, false) ?></div></div><div><div class="hl">Manufacturing orders</div><div class="hv" style="font-size:15px"><?php foreach ($mos as $m) echo '<a class="link" href="' . e(app_url('/mfg/order_view.php?id=' . $m['id'])) . '">' . e($m['mo_no']) . '</a> '; if (!$mos) echo '<span class="text-muted">None yet</span>'; ?></div></div></div>
<div class="card mb-4"><div class="card-head"><div><h3>Timeline</h3><div class="sub"><?= e(fmt_date($min)) ?> – <?= e(fmt_date($max)) ?></div></div></div><div class="gantt"><?php foreach ($tasks as $t): $s = tna_task_state($t); $tone = ['done' => 'good', 'delayed' => 'bad', 'active' => '', 'upcoming' => 'plan'][$s['key']]; ?>
  <div class="gantt-row"><div class="gantt-label"><div class="gl-t"><?= e($t['name']) ?></div><div class="gl-s"><?= e($t['department']) ?> · <?= e(fmt_date($t['planned_start'])) ?> – <?= e(fmt_date($t['planned_end'])) ?></div></div><div class="gantt-lane"><?= gantt_bar($t['planned_start'], $t['planned_end'], $min, $max, $t['status'] === 'completed' ? 100 : ($t['status'] === 'in_progress' ? 50 : 0), $tone) ?><?= gantt_today($min, $max) ?></div></div><?php endforeach; ?></div></div>
<div class="card"><div class="card-head"><div><h3>Milestones</h3><div class="sub">Production milestones update automatically from real activity; others are updated by their owners.</div></div></div><div class="tna-list">
<?php foreach ($tasks as $t): $s = tna_task_state($t); ?><div class="tna-item <?= $s['key'] === 'done' ? 'done' : ($s['key'] === 'delayed' ? 'delayed' : ($s['key'] === 'active' ? 'active' : '')) ?>"><span class="tna-dot"><?= icon($s['key'] === 'done' ? 'check' : ($s['key'] === 'delayed' ? 'alert' : 'circle'), 12) ?></span>
  <div><div class="tn"><?= e($t['name']) ?> <?= $t['auto_key'] ? '<span class="tag">auto</span>' : '' ?></div><div class="td"><?= e($t['department']) ?> · planned <?= e(fmt_date($t['planned_start'])) ?> – <?= e(fmt_date($t['planned_end'])) ?><?= $t['actual_end'] ? ' · done ' . e(fmt_date($t['actual_end'])) : '' ?><?= $t['remarks'] ? ' · ' . e($t['remarks']) : '' ?></div></div>
  <div class="flex items-center gap-2"><span class="badge badge-<?= $s['tone'] ?>"><?= e($s['label']) ?></span><?php if (can('tna.manage')): ?><button class="btn btn-ghost btn-sm" data-modal-open="#t<?= (int) $t['id'] ?>">Update</button><?php endif; ?></div></div>
  <?php if (can('tna.manage')): ?><div class="modal-overlay" id="t<?= (int) $t['id'] ?>" hidden><div class="modal sm"><div class="modal-header"><h3><?= e($t['name']) ?></h3><button class="modal-close" type="button" data-modal-close>&times;</button></div><div style="padding:18px">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="task_id" value="<?= (int) $t['id'] ?>"><div class="form-group"><label>Status</label><select class="form-control" name="status"><?php foreach (['pending' => 'Not started', 'in_progress' => 'In progress', 'completed' => 'Completed'] as $k => $l): ?><option value="<?= $k ?>" <?= $t['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="form-row"><div class="form-group"><label>Actual start</label><input class="form-control" type="date" name="actual_start" value="<?= e($t['actual_start']) ?>"></div><div class="form-group"><label>Actual finish</label><input class="form-control" type="date" name="actual_end" value="<?= e($t['actual_end']) ?>"></div></div><div class="form-group"><label>Remarks</label><input class="form-control" name="remarks" value="<?= e($t['remarks']) ?>"></div><button class="btn btn-primary btn-block" type="submit">Save</button></form>
    <hr style="border:0;border-top:1px solid var(--border);margin:16px 0"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reschedule"><input type="hidden" name="task_id" value="<?= (int) $t['id'] ?>"><div class="strong text-sm mb-1">Reschedule planned dates</div><div class="form-row"><div class="form-group"><input class="form-control" type="date" name="start" value="<?= e($t['planned_start']) ?>"></div><div class="form-group"><input class="form-control" type="date" name="end" value="<?= e($t['planned_end']) ?>"></div></div><button class="btn btn-secondary btn-block" type="submit">Reschedule</button></form></div></div></div><?php endif; ?>
<?php endforeach; ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
