<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
register_page([
    'title' => 'Training records', 'subtitle' => 'Training attended by employees.', 'nav' => 'nav_people',
    'table' => 'training_records', 'view' => 'hr.view', 'manage' => 'hr.manage',
    'fields' => ['employee_id' => ['Employee', 'select', OPT_EMPLOYEES, true], 'topic' => ['Topic', 'text', null, true], 'training_date' => ['Date', 'date', null, true], 'notes' => ['Notes', 'textarea']],
    'defaults' => ['training_date' => app_today()],
    'list' => "SELECT t.*, CONCAT(e.emp_no, ' · ', e.full_name) AS employee FROM training_records t JOIN employees e ON e.id = t.employee_id ORDER BY t.training_date DESC, t.id DESC",
    'columns' => ['training_date' => 'Date', 'employee' => 'Employee', 'topic' => 'Topic', 'notes' => 'Notes'],
]);
