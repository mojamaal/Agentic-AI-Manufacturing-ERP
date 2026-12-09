<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
register_page([
    'title' => 'Buyer requirements', 'subtitle' => 'Business model, terms, quality, labels and packaging for each buyer.', 'nav' => 'nav_merch',
    'table' => 'buyer_profiles', 'view' => 'customers.view', 'manage' => 'customers.edit',
    'fields' => ['customer_id' => ['Buyer', 'select', OPT_CUSTOMERS, true], 'business_model' => ['Business model', 'select', OPT_MODELS, true], 'currency' => ['Currency', 'text'], 'incoterm' => ['Incoterm', 'text'],
        'destination_country' => ['Destination country', 'text'], 'aql_level' => ['AQL level', 'text'], 'quality_requirements' => ['Quality requirements', 'textarea'], 'label_requirements' => ['Label requirements', 'textarea'],
        'packaging_requirements' => ['Packaging requirements', 'textarea'], 'delivery_instructions' => ['Delivery instructions', 'textarea']],
    'list' => 'SELECT p.*, c.business_name AS buyer FROM buyer_profiles p JOIN customers c ON c.id = p.customer_id ORDER BY c.business_name',
    'columns' => ['buyer' => 'Buyer', 'business_model' => 'Model', 'currency' => 'Currency', 'incoterm' => 'Incoterm', 'destination_country' => 'Destination', 'aql_level' => 'AQL', 'quality_requirements' => 'Quality requirements'],
    'format' => ['business_model' => fn($v) => e(strtoupper((string) $v))],
]);
