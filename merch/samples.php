<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
$today = app_today();
register_page([
    'title' => 'Samples', 'subtitle' => 'Proto, fit, size set, pre-production and production samples with buyer feedback.', 'nav' => 'nav_merch',
    'table' => 'samples', 'view' => 'tna.view', 'manage' => 'sales.create',
    'fields' => ['style_id' => ['Style', 'select', OPT_STYLES, true], 'customer_id' => ['Buyer', 'select', OPT_CUSTOMERS], 'so_id' => ['Customer order', 'select', OPT_ORDERS],
        'stage' => ['Stage', 'select', ['proto' => 'Proto', 'fit' => 'Fit', 'size_set' => 'Size set', 'pre_production' => 'Pre-production', 'production' => 'Approved production'], true],
        'tech_pack_version' => ['Tech pack version', 'number'], 'due_date' => ['Due date', 'date'], 'buyer_comments' => ['Buyer comments', 'textarea']],
    'number' => ['sample_no', 'sample', 'SMP'],
    'list' => "SELECT s.*, p.name AS style, c.business_name AS buyer FROM samples s JOIN products p ON p.id = s.style_id LEFT JOIN customers c ON c.id = s.customer_id ORDER BY s.status IN ('approved','rejected'), s.due_date, s.id DESC",
    'columns' => ['sample_no' => 'Sample', 'style' => 'Style', 'buyer' => 'Buyer', 'stage' => 'Stage', 'status' => 'Status', 'due_date' => 'Due', 'buyer_comments' => 'Buyer comments'],
    'format' => ['stage' => fn($v) => e(ucfirst(str_replace('_', ' ', (string) $v)))],
    'steps' => [['Start', ['requested', 'revision'], 'in_progress', 'sales.create'], ['Submit to buyer', ['in_progress'], 'submitted', 'sales.create', ['submitted_date' => $today]],
        ['Buyer approved', ['submitted'], 'approved', 'sales.create', ['decided_date' => $today]], ['Revision', ['submitted'], 'revision', 'sales.create'], ['Rejected', ['submitted'], 'rejected', 'sales.create', ['decided_date' => $today]]],
]);
