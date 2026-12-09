<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
register_page([
    'title' => 'Salary advances', 'subtitle' => 'Paid in cash now and recovered automatically from the next payroll run.', 'nav' => 'nav_people',
    'table' => 'salary_advances', 'view' => 'payroll.manage', 'manage' => 'payroll.manage', 'editable' => false,
    'fields' => ['employee_id' => ['Employee', 'select', OPT_EMPLOYEES, true], 'amount' => ['Amount', 'number', null, true], 'advance_date' => ['Date', 'date', null, true], 'note' => ['Note', 'text']],
    'defaults' => ['advance_date' => app_today()],
    'after_insert' => function (int $id, array $v) {
        if ((float) $v['amount'] <= 0) throw new RuntimeException('Enter an amount above zero.');
        post_journal(db(), $v['advance_date'], 'Salary advance', 'salary_advance', $id, 'ADV-' . $id, [['1400', (float) $v['amount'], 0], [method_account('cash'), 0, (float) $v['amount']]]);
    },
    'list' => "SELECT a.*, CONCAT(e.emp_no, ' · ', e.full_name) AS employee, r.run_no FROM salary_advances a JOIN employees e ON e.id = a.employee_id LEFT JOIN payroll_runs r ON r.id = a.run_id ORDER BY a.advance_date DESC, a.id DESC",
    'columns' => ['advance_date' => 'Date', 'employee' => 'Employee', 'amount' => 'Amount', 'note' => 'Note', 'run_no' => 'Recovered in'],
    'format' => ['amount' => fn($v) => e(format_money((float) $v))],
]);
