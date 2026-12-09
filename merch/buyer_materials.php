<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
register_page([
    'title' => 'Buyer-owned materials', 'subtitle' => 'CMT fabric and trims supplied by buyers. Kept apart from company stock and never valued as ours.', 'nav' => 'nav_stores',
    'table' => 'buyer_materials', 'view' => 'mfg.view', 'manage' => 'rolls.manage',
    'fields' => ['customer_id' => ['Buyer', 'select', OPT_CUSTOMERS, true], 'so_id' => ['Customer order', 'select', OPT_ORDERS], 'description' => ['Material', 'text', null, true], 'unit' => ['Unit', 'text', null, true],
        'qty_received' => ['Received', 'number', null, true], 'qty_issued' => ['Issued to production', 'number'], 'qty_returned' => ['Returned to buyer', 'number'], 'received_date' => ['Received date', 'date', null, true], 'reference' => ['Buyer reference', 'text']],
    'defaults' => ['received_date' => app_today(), 'unit' => 'm'],
    'list' => 'SELECT b.*, c.business_name AS buyer, b.qty_received - b.qty_issued - b.qty_returned AS balance FROM buyer_materials b JOIN customers c ON c.id = b.customer_id ORDER BY b.received_date DESC, b.id DESC',
    'columns' => ['buyer' => 'Buyer', 'description' => 'Material', 'unit' => 'Unit', 'qty_received' => 'Received', 'qty_issued' => 'Issued', 'qty_returned' => 'Returned', 'balance' => 'Balance', 'received_date' => 'Date', 'reference' => 'Reference'],
]);
