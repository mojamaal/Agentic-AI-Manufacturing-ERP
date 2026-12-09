<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('hr.view');

$date = input_date($_GET, 'date', app_today()); $deptF = input_int($_GET, 'dept');
if (is_post() && can('hr.manage')) {
    verify_csrf();
    $rows = [];
    foreach ((array) ($_POST['st'] ?? []) as $eid => $s) $rows[(int) $eid] = ['status' => $s, 'leave_type' => $_POST['lt'][$eid] ?? 'annual', 'in' => $_POST['in'][$eid] ?? '', 'out' => $_POST['out'][$eid] ?? '', 'ot' => $_POST['ot'][$eid] ?? 0, 'note' => $_POST['note'][$eid] ?? ''];
    $n = attendance_save(input_date($_POST, 'date', $date), $rows); flash('success', "Attendance saved for $n employee(s)."); redirect('/hr/attendance.php?date=' . input_date($_POST, 'date', $date) . ($deptF ? '&dept=' . $deptF : ''));
}
$emps = mfg_fetch("SELECT e.id, e.emp_no, e.full_name, d.name AS dept, pl.code AS line, a.status, a.leave_type, a.in_time, a.out_time, a.ot_hours FROM employees e LEFT JOIN departments d ON d.id = e.department_id LEFT JOIN production_lines pl ON pl.id = e.line_id LEFT JOIN attendance a ON a.employee_id = e.id AND a.att_date = :d WHERE e.status = 'active'" . ($deptF ? ' AND e.department_id = ' . $deptF : '') . ' ORDER BY d.name, e.emp_no', [':d' => $date]);
$sum = mfg_row("SELECT COALESCE(SUM(status='present'),0) p, COALESCE(SUM(status='absent'),0) a, COALESCE(SUM(status='leave'),0) l, COALESCE(SUM(status='half_day'),0) h, COALESCE(SUM(ot_hours),0) ot, COUNT(*) n FROM attendance WHERE att_date = :d", [':d' => $date]);
$depts = mfg_fetch('SELECT id, name FROM departments ORDER BY name');
$recorded = (int) $sum['n'];
$pageTitle = 'Attendance';
require __DIR__ . '/../includes/header.php';
page_header('Attendance', 'Mark who attended, who was absent or on leave, and overtime hours. Biometric imports can be loaded into the same records.', '');
nav_people();
?>
<form method="get" class="card tight mb-4"><div class="scope-bar"><label>Date</label><input class="form-control" type="date" name="date" value="<?= e($date) ?>" onchange="this.form.submit()"><select class="form-control" name="dept" onchange="this.form.submit()"><option value="">All departments</option><?php foreach ($depts as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $deptF === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select><a class="btn btn-ghost btn-sm" href="<?= e(app_url('/hr/attendance.php?date=' . date('Y-m-d', strtotime($date . ' -1 day')))) ?>">← Previous</a><a class="btn btn-ghost btn-sm" href="<?= e(app_url('/hr/attendance.php?date=' . date('Y-m-d', strtotime($date . ' +1 day')))) ?>">Next →</a></div></form>
<div class="grid grid-5 mb-4"><?= kpi('Present', (string) $sum['p'], 'user-check', 'green', 'Recorded for ' . fmt_date($date)) ?><?= kpi('Absent', (string) $sum['a'], 'user-x', $sum['a'] ? 'red' : 'gray', '') ?><?= kpi('On leave', (string) $sum['l'], 'plane', 'blue', '') ?><?= kpi('Half day', (string) $sum['h'], 'sun', 'amber', '') ?><?= kpi('Overtime', (float) $sum['ot'] . ' h', 'clock', 'purple', 'Approved hours') ?></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>">
<div class="card flush"><div class="card-head" style="padding:16px 16px 0"><div><h3>Mark attendance · <?= e(fmt_date($date)) ?></h3><div class="sub"><?= $recorded ?> of <?= count($emps) ?> recorded. <?= $recorded ? '' : 'Defaults to Present — change exceptions only.' ?></div></div><?php if (can('hr.manage')): ?><div class="flex gap-2"><button type="button" class="btn btn-ghost btn-sm" onclick="document.querySelectorAll('.stsel').forEach(s=>s.value='present')">All present</button><button class="btn btn-primary" type="submit"><?= icon('check', 15) ?> Save</button></div><?php endif; ?></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Employee</th><th>Dept / line</th><th style="width:150px">Status</th><th style="width:120px">In</th><th style="width:120px">Out</th><th style="width:90px">OT hrs</th></tr></thead><tbody>
<?php foreach ($emps as $e): $s = $e['status'] ?: 'present'; ?><tr><td class="strong"><?= e($e['full_name']) ?><div class="cell-sub mono"><?= e($e['emp_no']) ?></div></td><td class="text-secondary"><?= e($e['dept']) ?><?= $e['line'] ? ' · ' . e($e['line']) : '' ?></td>
<td><select class="form-control stsel" name="st[<?= (int) $e['id'] ?>]" <?= can('hr.manage') ? '' : 'disabled' ?>><?php foreach (['present' => 'Present', 'absent' => 'Absent', 'leave' => 'Leave', 'half_day' => 'Half day', 'holiday' => 'Holiday'] as $k => $l): ?><option value="<?= $k ?>" <?= $s === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></td>
<td><input class="form-control" type="time" name="in[<?= (int) $e['id'] ?>]" value="<?= e(substr((string) $e['in_time'], 0, 5)) ?>" <?= can('hr.manage') ? '' : 'disabled' ?>></td><td><input class="form-control" type="time" name="out[<?= (int) $e['id'] ?>]" value="<?= e(substr((string) $e['out_time'], 0, 5)) ?>" <?= can('hr.manage') ? '' : 'disabled' ?>></td><td><input class="form-control num-input" type="number" step="0.5" min="0" max="8" name="ot[<?= (int) $e['id'] ?>]" value="<?= (float) $e['ot_hours'] ?: '' ?>" <?= can('hr.manage') ? '' : 'disabled' ?>></td></tr><?php endforeach; ?></tbody></table></div></div></form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
