<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
register_page([
    'title' => 'Operator skills', 'subtitle' => 'Which operator can run which operation, and how efficiently.', 'nav' => 'nav_people',
    'table' => 'employee_skills', 'view' => 'hr.view', 'manage' => 'hr.manage',
    'fields' => ['employee_id' => ['Employee', 'select', OPT_EMPLOYEES, true], 'operation' => ['Operation', 'text', null, true], 'level' => ['Level (1-5)', 'number', null, true], 'efficiency_pct' => ['Efficiency %', 'number']],
    'list' => "SELECT k.*, CONCAT(e.emp_no, ' · ', e.full_name) AS employee, pl.code AS line FROM employee_skills k JOIN employees e ON e.id = k.employee_id LEFT JOIN production_lines pl ON pl.id = e.line_id ORDER BY k.operation, k.efficiency_pct DESC",
    'columns' => ['operation' => 'Operation', 'employee' => 'Employee', 'line' => 'Line', 'level' => 'Level', 'efficiency_pct' => 'Efficiency %'],
]);
