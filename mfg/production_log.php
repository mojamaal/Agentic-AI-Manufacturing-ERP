<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('production.record');

$editId = input_int($_GET, 'edit'); $log = $editId ? mfg_row('SELECT * FROM production_logs WHERE id = :id', [':id' => $editId]) : null;
$moId = input_int($_GET, 'mo_id', (int) ($log['mo_id'] ?? 0));
$errors = [];
if (is_post()) {
    verify_csrf();
    $d = ['mo_id' => input_int($_POST, 'mo_id'), 'line_id' => input_int($_POST, 'line_id'), 'log_date' => input_date($_POST, 'log_date', app_today()), 'shift' => input($_POST, 'shift', 'day'), 'hour_from' => input($_POST, 'hour_from') ?: null, 'hour_to' => input($_POST, 'hour_to') ?: null,
        'qty_input' => input_int($_POST, 'qty_input'), 'qty_output' => input_int($_POST, 'qty_output'), 'qty_rework' => input_int($_POST, 'qty_rework'), 'workers' => input_int($_POST, 'workers'), 'hours' => input_float($_POST, 'hours'),
        'target_qty' => input_int($_POST, 'target_qty'), 'downtime_min' => input_int($_POST, 'downtime_min'), 'delay_reason' => input($_POST, 'delay_reason'), 'note' => input($_POST, 'note')];
    try {
        if ($log) production_log_update($editId, $d); else production_log_add($d);
        flash('success', $log ? 'Record corrected — the change is in the audit log.' : 'Production recorded.');
        redirect('/mfg/order_view.php?id=' . $d['mo_id'] . '&tab=production');
    } catch (RuntimeException $e) { $errors[] = $e->getMessage(); $log = array_merge($log ?? [], $d); $moId = $d['mo_id']; }
}
$mos = mfg_fetch("SELECT mo.id, mo.mo_no, mo.line_id, p.name FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id WHERE mo.status IN ('released','in_progress') ORDER BY mo.mo_no");
$mo = $moId ? mo_get($moId) : null; $p = $moId ? mo_progress($moId) : null;
$lineDef = (int) ($log['line_id'] ?? $mo['line_id'] ?? 0);
$v = fn($k, $d = '') => $log[$k] ?? $d;
$pageTitle = $log ? 'Edit production record' : 'Record production';
require __DIR__ . '/../includes/header.php';
page_header($pageTitle, 'Record how many pieces were loaded onto the line and how many were completed. Hourly or full-shift entries both work.', '<a class="btn btn-secondary" href="' . e(app_url('/mfg/production.php')) . '">Cancel</a>', [['Sewing & WIP', '/mfg/production.php'], ['Record output', null]]);
foreach ($errors as $err): ?><div class="alert alert-error"><?= icon('alert-circle', 18) ?><span><?= e($err) ?></span></div><?php endforeach; ?>
<?php if (!$log): ?><form method="get" class="card mb-4"><div class="form-group mb-0"><label>Manufacturing order</label><select class="form-control" name="mo_id" onchange="this.form.submit()"><option value="">Select order…</option><?php foreach ($mos as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $moId === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['mo_no'] . ' · ' . $m['name']) ?></option><?php endforeach; ?></select></div></form><?php endif; ?>
<?php if ($mo): ?>
<div class="hero-strip"><div><div class="hl">Awaiting sewing</div><div class="hv"><?= number_format($p['awaiting_sewing']) ?></div><div class="hs">cut &amp; transferred, not loaded</div></div><div><div class="hl">In sewing</div><div class="hv"><?= number_format($p['in_sewing']) ?></div></div><div><div class="hl">Sewn so far</div><div class="hv"><?= number_format($p['sewn']) ?></div><div class="hs">of <?= number_format($p['planned']) ?></div></div><div><div class="hl">Rework pending</div><div class="hv"><?= number_format($p['rework_pending']) ?></div></div></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="mo_id" value="<?= $moId ?>">
  <div class="card mb-4"><div class="form-row"><div class="form-group"><label>Line</label><select class="form-control" name="line_id" <?= $log ? 'disabled' : '' ?>><?= line_options($lineDef) ?></select><?php if ($log): ?><input type="hidden" name="line_id" value="<?= $lineDef ?>"><?php endif; ?></div>
    <div class="form-group"><label>Date</label><input class="form-control" type="date" name="log_date" value="<?= e($v('log_date', app_today())) ?>" <?= $log ? 'readonly' : '' ?>></div>
    <div class="form-group"><label>Shift</label><select class="form-control" name="shift"><?php foreach (['day', 'evening', 'night'] as $s): ?><option <?= $v('shift', 'day') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label>From <span class="label-opt">optional</span></label><input class="form-control" type="time" name="hour_from" value="<?= e(substr((string) $v('hour_from'), 0, 5)) ?>"></div><div class="form-group"><label>To</label><input class="form-control" type="time" name="hour_to" value="<?= e(substr((string) $v('hour_to'), 0, 5)) ?>"></div></div>
    <div class="form-row"><div class="form-group"><label>Pieces loaded onto line</label><input class="form-control num-input" type="number" min="0" name="qty_input" value="<?= e($v('qty_input', '')) ?>"></div><div class="form-group"><label>Pieces completed (output)</label><input class="form-control num-input" type="number" min="0" name="qty_output" value="<?= e($v('qty_output', '')) ?>" autofocus></div><div class="form-group"><label>Sent for rework</label><input class="form-control num-input" type="number" min="0" name="qty_rework" value="<?= e($v('qty_rework', 0)) ?>"></div><div class="form-group"><label>Target for this period</label><input class="form-control num-input" type="number" min="0" name="target_qty" value="<?= e($v('target_qty', '')) ?>" placeholder="auto"></div></div>
    <div class="form-row"><div class="form-group"><label>Workers on line</label><input class="form-control num-input" type="number" min="0" name="workers" value="<?= e($v('workers', 30)) ?>"></div><div class="form-group"><label>Hours worked</label><input class="form-control num-input" type="number" step="0.5" min="0" name="hours" value="<?= e($v('hours', 8)) ?>"></div><div class="form-group"><label>Downtime (min)</label><input class="form-control num-input" type="number" min="0" name="downtime_min" value="<?= e($v('downtime_min', 0)) ?>"></div><div class="form-group" style="flex:2"><label>Delay reason</label><input class="form-control" name="delay_reason" value="<?= e($v('delay_reason')) ?>" placeholder="Machine breakdown, trims shortage, power cut…"></div></div>
    <div class="form-group mb-0"><label>Notes</label><input class="form-control" name="note" value="<?= e($v('note')) ?>"></div></div>
  <div class="action-bar"><span class="text-muted text-sm">Labour and overhead for the hours worked are added to this order's cost automatically.</span><button class="btn btn-primary btn-lg" type="submit"><?= icon('check', 16) ?> <?= $log ? 'Save correction' : 'Save record' ?></button></div></form>
<?php elseif (!$log): echo empty_state('shirt', 'Pick an order to record output against'); endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
