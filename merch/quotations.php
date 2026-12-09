<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
$cost = fn(array $r) => array_sum(array_map(fn($k) => (float) $r[$k], ['fabric', 'trims', 'cutting', 'sewing', 'finishing', 'packaging', 'outsourced', 'freight', 'overhead']));
$n = fn(string $label) => [$label, 'number'];
register_page([
    'title' => 'Quotations', 'subtitle' => 'Per-piece cost sheets with price approval. For CMT leave fabric at zero. Raise the version instead of overwriting a sent price.', 'nav' => 'nav_merch',
    'table' => 'quotations', 'view' => 'costing.view', 'manage' => 'sales.create',
    'fields' => ['customer_id' => ['Buyer', 'select', OPT_CUSTOMERS, true], 'style_id' => ['Style', 'select', OPT_STYLES, true], 'version' => ['Version', 'number', null, true], 'business_model' => ['Business model', 'select', OPT_MODELS, true],
        'qty' => ['Quantity', 'number', null, true], 'currency' => ['Quote currency', 'text'], 'fx_rate' => ['Exchange rate to LKR', 'number'], 'smv' => $n('SMV'), 'efficiency_pct' => $n('Efficiency %'),
        'fabric' => $n('Fabric / pc'), 'trims' => $n('Trims / pc'), 'cutting' => $n('Cutting / pc'), 'sewing' => $n('Sewing labour / pc'), 'finishing' => $n('Finishing / pc'), 'packaging' => $n('Packaging / pc'),
        'outsourced' => $n('Outsourced (print, wash, embroidery) / pc'), 'freight' => $n('Freight / pc'), 'overhead' => $n('Overhead / pc'), 'unit_price' => ['Quoted price / pc (LKR)', 'number', null, true], 'notes' => ['Notes', 'textarea']],
    'defaults' => ['version' => 1, 'currency' => 'LKR', 'fx_rate' => 1],
    'number' => ['quote_no', 'quotation', 'QT'],
    'insert' => ['created_by' => (int) (current_user()['id'] ?? 0)],
    'list' => 'SELECT q.*, c.business_name AS buyer, p.name AS style FROM quotations q JOIN customers c ON c.id = q.customer_id JOIN products p ON p.id = q.style_id ORDER BY q.id DESC',
    'columns' => ['quote_no' => 'Quote', 'version' => 'Ver', 'buyer' => 'Buyer', 'style' => 'Style', 'qty' => 'Qty', 'cost' => 'Cost / pc', 'unit_price' => 'Price / pc', 'margin' => 'Margin', 'status' => 'Status'],
    'format' => [
        'cost' => fn($v, $r) => e(format_money($cost($r))),
        'unit_price' => fn($v) => e(format_money((float) $v)),
        'margin' => function ($v, $r) use ($cost) {
            $m = $r['unit_price'] > 0 ? ($r['unit_price'] - $cost($r)) / $r['unit_price'] * 100 : 0;
            return '<span class="' . ($m < (float) setting('min_order_margin_pct', '20') ? 'text-error' : 'text-secondary') . ' strong">' . round($m, 1) . '%</span>';
        },
    ],
    'steps' => [['Send for approval', ['draft', 'rejected'], 'pending_approval', 'sales.create'], ['Approve price', ['pending_approval'], 'approved', 'sales.approve', ['approved_by' => (int) (current_user()['id'] ?? 0)]],
        ['Reject', ['pending_approval'], 'rejected', 'sales.approve'], ['Won', ['approved'], 'won', 'sales.create'], ['Lost', ['approved'], 'lost', 'sales.create']],
    // A price that has left draft is fixed: copy it into a new version instead.
    'editable' => !input_int($_GET, 'edit') || in_array(mfg_val('SELECT status FROM quotations WHERE id = :i', [':i' => input_int($_GET, 'edit')]), ['draft', 'rejected'], true),
]);
