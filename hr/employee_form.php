<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('hr.manage');

$id = input_int($_GET, 'id'); $emp = $id ? mfg_row('SELECT * FROM employees WHERE id = :id', [':id' => $id]) : null;
$errors = [];
if (is_post()) {
    verify_csrf();
    $d = ['full_name' => input($_POST, 'full_name'), 'nic' => input($_POST, 'nic') ?: null, 'phone' => input($_POST, 'phone') ?: null, 'address' => input($_POST, 'address') ?: null, 'department_id' => input_int($_POST, 'department_id') ?: null, 'line_id' => input_int($_POST, 'line_id') ?: null,
        'designation' => input($_POST, 'designation') ?: null, 'join_date' => input_date($_POST, 'join_date'), 'basic_salary' => input_float($_POST, 'basic_salary'), 'allowance' => input_float($_POST, 'allowance'), 'epf_no' => input($_POST, 'epf_no') ?: null, 'status' => input($_POST, 'status', 'active')];
    try {
        if ($d['full_name'] === '') throw new RuntimeException('Enter the employee name.');
        if ($d['basic_salary'] < 0) throw new RuntimeException('Salary cannot be negative.');
        if ($emp) {
            $ch = []; foreach (['basic_salary', 'allowance', 'department_id', 'line_id', 'status', 'designation'] as $k) if ((string) $emp[$k] !== (string) $d[$k]) $ch[] = "$k {$emp[$k]} → {$d[$k]}";
            db()->prepare('UPDATE employees SET full_name=:full_name, nic=:nic, phone=:phone, address=:address, department_id=:department_id, line_id=:line_id, designation=:designation, join_date=:join_date, basic_salary=:basic_salary, allowance=:allowance, epf_no=:epf_no, status=:status WHERE id=' . $id)->execute($d);
            log_activity('employee_edit', "{$emp['emp_no']} {$d['full_name']} updated" . ($ch ? ': ' . implode(', ', $ch) : ''), 'employee', $id);
        } else {
            $no = sprintf('E%04d', (int) mfg_val("SELECT COALESCE(MAX(CAST(SUBSTRING(emp_no,2) AS UNSIGNED)),0) + 1 FROM employees"));
            db()->prepare('INSERT INTO employees (emp_no, full_name, nic, phone, address, department_id, line_id, designation, join_date, basic_salary, allowance, epf_no, status) VALUES (:no,:full_name,:nic,:phone,:address,:department_id,:line_id,:designation,:join_date,:basic_salary,:allowance,:epf_no,:status)')->execute($d + [':no' => $no]);
            $id = (int) db()->lastInsertId(); log_activity('employee_add', "$no {$d['full_name']} added", 'employee', $id);
        }
        flash('success', 'Employee saved.'); redirect('/hr/employees.php');
    } catch (RuntimeException $e) { $errors[] = $e->getMessage(); $emp = array_merge($emp ?? [], $d); }
}
$v = fn($k, $d = '') => $emp[$k] ?? $d;
$pageTitle = $emp ? 'Edit employee' : 'Add employee';
require __DIR__ . '/../includes/header.php';
page_header($pageTitle, 'Employees assigned to a production line are used to work out the standard labour rate for costing.', '<a class="btn btn-secondary" href="' . e(app_url('/hr/employees.php')) . '">Cancel</a>');
foreach ($errors as $err): ?><div class="alert alert-error"><?= icon('alert-circle', 18) ?><span><?= e($err) ?></span></div><?php endforeach; ?>
<form method="post" class="card"><?= csrf_field() ?>
<div class="form-row"><div class="form-group" style="flex:2"><label>Full name</label><input class="form-control" name="full_name" value="<?= e($v('full_name')) ?>" required></div><div class="form-group"><label>NIC</label><input class="form-control" name="nic" value="<?= e($v('nic')) ?>"></div><div class="form-group"><label>Phone</label><input class="form-control" name="phone" value="<?= e($v('phone')) ?>"></div></div>
<div class="form-group"><label>Address</label><input class="form-control" name="address" value="<?= e($v('address')) ?>"></div>
<div class="form-row"><div class="form-group"><label>Department</label><select class="form-control" name="department_id"><option value="">—</option><?php foreach (db()->query('SELECT id, name FROM departments ORDER BY name') as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) $v('department_id') === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div><div class="form-group"><label>Production line</label><select class="form-control" name="line_id"><option value="">None</option><?= line_options((int) $v('line_id'), '') ?></select></div><div class="form-group"><label>Designation</label><input class="form-control" name="designation" value="<?= e($v('designation')) ?>"></div></div>
<div class="form-row"><div class="form-group"><label>Joined</label><input class="form-control" type="date" name="join_date" value="<?= e($v('join_date')) ?>"></div><div class="form-group"><label>Basic salary (monthly)</label><input class="form-control num-input" type="number" step="0.01" min="0" name="basic_salary" value="<?= e($v('basic_salary', 0)) ?>"></div><div class="form-group"><label>Fixed allowance</label><input class="form-control num-input" type="number" step="0.01" min="0" name="allowance" value="<?= e($v('allowance', 0)) ?>"></div><div class="form-group"><label>EPF number</label><input class="form-control" name="epf_no" value="<?= e($v('epf_no')) ?>"></div><div class="form-group"><label>Status</label><select class="form-control" name="status"><?php foreach (['active', 'resigned', 'terminated'] as $s): ?><option <?= $v('status', 'active') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div></div>
<div class="form-actions"><button class="btn btn-primary" type="submit">Save employee</button></div></form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
