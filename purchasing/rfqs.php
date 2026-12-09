<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
require_permission('purchase.view');

// Awarding a quote raises a draft purchase order for that supplier.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && input($_POST, 'action') === 'award') {
    verify_csrf();
    require_permission('purchase.create');
    try {
        $q = mfg_row("SELECT q.*, r.rfq_no, r.qty, r.material_id FROM rfq_quotes q JOIN rfqs r ON r.id = q.rfq_id WHERE q.id = :i AND r.status = 'open'", [':i' => input_int($_POST, 'id')]);
        if (!$q) throw new RuntimeException('That request is no longer open.');
        // Claim the request first so it cannot be awarded twice (po_save manages its own transaction).
        $claim = db()->prepare("UPDATE rfqs SET status = 'awarded' WHERE id = ? AND status = 'open'");
        $claim->execute([$q['rfq_id']]);
        if (!$claim->rowCount()) throw new RuntimeException('That request is no longer open.');
        try {
            $m = mfg_row('SELECT * FROM products WHERE id = :i', [':i' => $q['material_id']]);
            $wh = (int) mfg_val("SELECT id FROM warehouses WHERE type = 'raw' AND is_active = 1 ORDER BY id LIMIT 1");
            $po = po_save(null, ['supplier_id' => (int) $q['supplier_id'], 'warehouse_id' => $wh, 'order_date' => app_today(), 'expected_date' => date('Y-m-d', strtotime(app_today() . ' +' . max(1, (int) $q['lead_days']) . ' days')), 'notes' => "Awarded from {$q['rfq_no']}"],
                [['product_id' => (int) $q['material_id'], 'pack_name' => $m['base_unit'], 'pack_factor' => 1, 'pack_qty' => (float) $q['qty'], 'unit_cost' => (float) $q['unit_price']]]);
        } catch (Throwable $e) {
            db()->prepare("UPDATE rfqs SET status = 'open' WHERE id = ?")->execute([$q['rfq_id']]);
            throw $e;
        }
        db()->prepare('UPDATE rfq_quotes SET awarded = 1 WHERE id = ?')->execute([$q['id']]);
        db()->prepare('UPDATE rfqs SET po_id = ? WHERE id = ?')->execute([$po, $q['rfq_id']]);
        flash('success', 'Quote awarded and draft purchase order created.');
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/purchasing/rfqs.php');
}

if (input_int($_GET, 'rfq')) {
    $r = mfg_row('SELECT r.*, p.name AS material, p.base_unit FROM rfqs r JOIN products p ON p.id = r.material_id WHERE r.id = :i', [':i' => input_int($_GET, 'rfq')]);
    if (!$r) redirect('/purchasing/rfqs.php');
    $rid = (int) $r['id'];
    $best = (float) mfg_val('SELECT MIN(unit_price) FROM rfq_quotes WHERE rfq_id = :i', [':i' => $rid]);
    register_page([
        'title' => "Quotes for {$r['rfq_no']}", 'subtitle' => fmt_qty((float) $r['qty']) . " {$r['base_unit']} of {$r['material']}. Compare price, lead time and supplier record before awarding.", 'nav' => 'nav_purchasing',
        'table' => 'rfq_quotes', 'view' => 'purchase.view', 'manage' => $r['status'] === 'open' ? 'purchase.create' : 'closed.record',
        'fields' => ['supplier_id' => ['Supplier', 'select', 'SELECT id, name FROM suppliers WHERE is_active = 1 ORDER BY name', true], 'unit_price' => ['Unit price', 'number', null, true], 'lead_days' => ['Lead time (days)', 'number', null, true], 'notes' => ['Notes', 'text']],
        'insert' => ['rfq_id' => $rid],
        'list' => "SELECT q.*, s.name AS supplier, (SELECT ROUND(100 * AVG(g.received_date <= po.expected_date)) FROM goods_receipts g JOIN purchase_orders po ON po.id = g.po_id WHERE g.supplier_id = q.supplier_id) AS on_time FROM rfq_quotes q JOIN suppliers s ON s.id = q.supplier_id WHERE q.rfq_id = $rid ORDER BY q.unit_price",
        'columns' => ['supplier' => 'Supplier', 'unit_price' => 'Unit price', 'lead_days' => 'Lead days', 'on_time' => 'On-time %', 'notes' => 'Notes', 'awarded' => 'Result'],
        'format' => ['unit_price' => fn($v) => e(format_money((float) $v)) . ((float) $v === $best ? ' <span class="badge badge-success">Lowest</span>' : ''),
            'awarded' => fn($v) => $v ? '<span class="badge badge-success">Awarded</span>' : '<span class="text-muted">—</span>'],
        'links' => fn($q) => $r['status'] === 'open' && can('purchase.create') ? '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="award"><input type="hidden" name="id" value="' . (int) $q['id'] . '"><button class="btn btn-primary btn-sm">Award</button></form>' : '',
    ]);
    exit;
}

register_page([
    'title' => 'Requests for quotation', 'subtitle' => 'Collect supplier prices and compare them.', 'nav' => 'nav_purchasing',
    'table' => 'rfqs', 'view' => 'purchase.view', 'manage' => 'purchase.create',
    'fields' => ['material_id' => ['Material', 'select', OPT_MATERIALS, true], 'qty' => ['Quantity', 'number', null, true], 'needed_by' => ['Needed by', 'date'], 'notes' => ['Notes', 'text']],
    'number' => ['rfq_no', 'rfq', 'RFQ'],
    'insert' => ['created_by' => (int) current_user()['id']],
    'list' => "SELECT r.*, p.name AS material, (SELECT COUNT(*) FROM rfq_quotes q WHERE q.rfq_id = r.id) AS quotes FROM rfqs r JOIN products p ON p.id = r.material_id ORDER BY r.status = 'open' DESC, r.id DESC",
    'columns' => ['rfq_no' => 'RFQ', 'material' => 'Material', 'qty' => 'Qty', 'needed_by' => 'Needed by', 'quotes' => 'Quotes', 'status' => 'Status'],
    'steps' => [['Cancel', ['open'], 'cancelled', 'purchase.create']],
    'links' => fn($r) => '<a class="btn btn-secondary btn-sm" href="' . e(app_url('/purchasing/rfqs.php?rfq=' . $r['id'])) . '">Compare quotes</a>',
]);
