<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('payroll.manage');

$s = mfg_row('SELECT s.*, e.full_name, e.emp_no, e.nic, e.epf_no, e.designation, d.name AS dept, r.period, r.run_no, r.status AS run_status FROM payslips s JOIN employees e ON e.id = s.employee_id LEFT JOIN departments d ON d.id = e.department_id JOIN payroll_runs r ON r.id = s.run_id WHERE s.id = :id', [':id' => input_int($_GET, 'id')]);
if (!$s) { http_response_code(404); exit('Payslip not found.'); }
require_once __DIR__ . '/../includes/print.php';
doc_start('Payslip', $s['emp_no'], 'Payslip', ['Month' => date('F Y', strtotime($s['period'] . '-01')), 'Payroll run' => $s['run_no']], '/hr/payroll.php');
?>
<div class="doc-meta"><div class="box"><h4>Employee</h4><strong><?= e($s['full_name']) ?></strong><br><?= e($s['designation']) ?> · <?= e($s['dept']) ?><br>NIC <?= e($s['nic'] ?: '—') ?></div><div class="box"><h4>Statutory</h4>EPF no. <?= e($s['epf_no'] ?: '—') ?><br>Days worked <?= (float) $s['days_worked'] ?> · OT <?= (float) $s['ot_hours'] ?> h</div></div>
<table class="doc-table"><thead><tr><th>Earnings</th><th class="r">Amount</th><th>Deductions</th><th class="r">Amount</th></tr></thead><tbody>
<tr><td>Basic salary</td><td class="r"><?= number_format($s['basic'], 2) ?></td><td>No-pay deduction</td><td class="r"><?= number_format($s['no_pay'], 2) ?></td></tr>
<tr><td>Allowance</td><td class="r"><?= number_format($s['allowance'], 2) ?></td><td>EPF (employee 8%)</td><td class="r"><?= number_format($s['epf_employee'], 2) ?></td></tr>
<tr><td>Overtime</td><td class="r"><?= number_format($s['ot_pay'], 2) ?></td><td>Advance recovery</td><td class="r"><?= number_format($s['other_deduction'], 2) ?></td></tr>
<tr><td></td><td></td><td>APIT</td><td class="r"><?= number_format($s['apit'], 2) ?></td></tr></tbody></table>
<div class="doc-totals"><div><span>Gross earnings</span><span><?= number_format($s['gross'], 2) ?></span></div><div class="grand"><span>Net pay (LKR)</span><span><?= number_format($s['net'], 2) ?></span></div></div>
<p style="font-size:11.5px;color:#5B6472;margin-top:18px">Employer contributions (not deducted from pay): EPF 12% <?= number_format($s['epf_employer'], 2) ?> · ETF 3% <?= number_format($s['etf'], 2) ?></p>
<?php doc_end(); ?>
