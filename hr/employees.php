<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('hr.view');

$dept = input_int($_GET, 'dept'); $line = input_int($_GET, 'line'); $q = input($_GET, 'q'); $st = input($_GET, 'status', 'active');
$w = '1=1'; $par = [];
if ($st !== 'all') { $w .= ' AND e.status = :s'; $par[':s'] = $st === 'active' ? 'active' : $st; }
if ($dept) { $w .= ' AND e.department_id = :d'; $par[':d'] = $dept; }
if ($line) { $w .= ' AND e.line_id = :l'; $par[':l'] = $line; }
if ($q !== '') { $w .= ' AND (e.full_name LIKE :q1 OR e.emp_no LIKE :q2 OR e.nic LIKE :q3)'; $par += [':q1' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%"]; }
$rows = mfg_fetch("SELECT e.*, d.name AS dept, pl.code AS line FROM employees e LEFT JOIN departments d ON d.id = e.department_id LEFT JOIN production_lines pl ON pl.id = e.line_id WHERE $w ORDER BY d.name, e.emp_no LIMIT 300", $par);
$depts = mfg_fetch('SELECT d.id, d.name, (SELECT COUNT(*) FROM employees e WHERE e.department_id = d.id AND e.status = \'active\') n FROM departments d ORDER BY d.name');
$today = app_today();
$att = mfg_row("SELECT COALESCE(SUM(status='present'),0) p, COALESCE(SUM(status='absent'),0) a, COALESCE(SUM(status IN ('leave','half_day')),0) l FROM attendance WHERE att_date = :d", [':d' => $today]);
$active = (int) mfg_val("SELECT COUNT(*) FROM employees WHERE status = 'active'"); $payroll = (float) mfg_val("SELECT COALESCE(SUM(basic_salary + allowance),0) FROM employees WHERE status = 'active'");
$pageTitle = 'Employees';
require __DIR__ . '/../includes/header.php';
page_header('Employees', 'Factory and office staff, their departments and production lines. Direct labour cost flows to manufacturing orders.', can('hr.manage') ? '<a class="btn btn-primary" href="' . e(app_url('/hr/employee_form.php')) . '">' . icon('plus', 16) . ' Add employee</a>' : '');
nav_people();
?>
<div class="grid grid-4 mb-4"><?= kpi('Active employees', (string) $active, 'users', 'blue', count($depts) . ' departments') ?><?= kpi('Present today', (string) $att['p'], 'user-check', 'green', $att['a'] . ' absent · ' . $att['l'] . ' on leave / half day', '/hr/attendance.php') ?><?= kpi('Monthly basic + allowance', can('payroll.manage') ? format_money_short($payroll) : '—', 'wallet', 'amber', 'Before overtime and statutory') ?><?= kpi('On production lines', (string) (int) mfg_val("SELECT COUNT(*) FROM employees WHERE status = 'active' AND line_id IS NOT NULL"), 'factory', 'purple', 'Assigned to a line') ?></div>
<div class="card flush"><div style="padding:16px 16px 0"><form method="get" class="filter-bar"><select class="form-control" name="dept" onchange="this.form.submit()"><option value="">All departments</option><?php foreach ($depts as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $dept === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?> (<?= (int) $d['n'] ?>)</option><?php endforeach; ?></select><select class="form-control" name="line" onchange="this.form.submit()"><option value="">All lines</option><?= line_options($line, '') ?></select><select class="form-control" name="status" onchange="this.form.submit()"><?php foreach (['active' => 'Active', 'resigned' => 'Resigned', 'all' => 'All'] as $k => $l): ?><option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Name, number or NIC"></div></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Employee</th><th>Department</th><th>Line</th><th>Designation</th><th>Joined</th><th class="num">Basic salary</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $e): ?><tr><td class="strong"><?= e($e['full_name']) ?><div class="cell-sub mono"><?= e($e['emp_no']) ?><?= $e['phone'] ? ' · ' . e($e['phone']) : '' ?></div></td><td><?= e($e['dept']) ?></td><td><?= e($e['line'] ?: '—') ?></td><td class="text-secondary"><?= e($e['designation']) ?></td><td class="text-secondary"><?= e(fmt_date($e['join_date'])) ?></td><td class="num"><?= can('payroll.manage') || can('hr.manage') ? format_money($e['basic_salary']) : '—' ?></td><td><?= status_badge($e['status']) ?></td><td class="actions"><?php if (can('hr.manage')): ?><a class="btn btn-ghost btn-sm" href="<?= e(app_url('/hr/employee_form.php?id=' . $e['id'])) ?>">Edit</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('users', 'No employees match'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
