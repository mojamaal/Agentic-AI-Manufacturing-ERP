<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
register_page([
    'title' => 'Machine spares', 'subtitle' => 'Spare parts on hand and reorder levels.', 'nav' => 'nav_people',
    'table' => 'machine_spares', 'view' => 'machines.view', 'manage' => 'machines.manage',
    'fields' => ['code' => ['Code', 'text', null, true], 'name' => ['Part', 'text', null, true], 'machine_type' => ['Machine type', 'text'], 'qty_on_hand' => ['On hand', 'number', null, true], 'reorder_level' => ['Reorder level', 'number'], 'unit_cost' => ['Unit cost', 'number']],
    'list' => 'SELECT * FROM machine_spares ORDER BY qty_on_hand <= reorder_level DESC, code',
    'columns' => ['code' => 'Code', 'name' => 'Part', 'machine_type' => 'Machine type', 'qty_on_hand' => 'On hand', 'reorder_level' => 'Reorder at', 'unit_cost' => 'Unit cost'],
    'format' => ['qty_on_hand' => fn($v, $r) => '<span class="' . ($v <= $r['reorder_level'] ? 'text-error strong' : '') . '">' . e(fmt_qty((float) $v)) . '</span>'],
]);
