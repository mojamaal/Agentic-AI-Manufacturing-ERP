<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
register_page([
    'title' => 'Tech packs', 'subtitle' => 'Versioned construction, measurement and finishing specifications. Add a new version instead of editing an approved one.', 'nav' => 'nav_merch',
    'table' => 'tech_packs', 'view' => 'catalog.view', 'manage' => 'catalog.manage',
    'fields' => ['style_id' => ['Style', 'select', OPT_STYLES, true], 'version' => ['Version', 'number', null, true], 'fabric_spec' => ['Fabric specification', 'textarea'], 'construction' => ['Construction', 'textarea'],
        'stitching' => ['Stitching', 'textarea'], 'measurements' => ['Measurement chart and tolerances', 'textarea'], 'labels_trims' => ['Labels and trims', 'textarea'], 'washing_finishing' => ['Washing and finishing', 'textarea'], 'packaging' => ['Packaging', 'textarea']],
    'insert' => ['created_by' => (int) (current_user()['id'] ?? 0)],
    'list' => "SELECT t.*, CONCAT(p.code, ' · ', p.name) AS style, CONCAT('v', t.version) AS ver FROM tech_packs t JOIN products p ON p.id = t.style_id ORDER BY p.code, t.version DESC",
    'columns' => ['style' => 'Style', 'ver' => 'Version', 'status' => 'Status', 'fabric_spec' => 'Fabric', 'construction' => 'Construction'],
    'steps' => [['Approve', ['draft'], 'approved', 'catalog.manage'], ['Supersede', ['approved'], 'superseded', 'catalog.manage']],
]);
