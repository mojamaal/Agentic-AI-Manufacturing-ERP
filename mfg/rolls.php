<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$errors = [];
if (is_post() && can('rolls.manage')) {
    verify_csrf();
    try {
        $n = 0;
        if (input($_POST, 'action') === 'bulk') {
            $mid = input_int($_POST, 'material_id'); $count = max(1, min(200, input_int($_POST, 'count', 1))); $len = input_float($_POST, 'length_m');
            $grn = input_int($_POST, 'grn_id') ?: null;
            for ($i = 0; $i < $count; $i++) { roll_register(['material_id' => $mid, 'grn_id' => $grn, 'supplier_id' => input_int($_POST, 'supplier_id') ?: null, 'lot_no' => input($_POST, 'lot_no'), 'shade' => input($_POST, 'shade'), 'width_cm' => input_float($_POST, 'width_cm') ?: null, 'length_m' => $len, 'warehouse_id' => input_int($_POST, 'warehouse_id') ?: null, 'roll_no' => '']); $n++; }
            flash('success', "$n roll(s) registered.");
        }
    } catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
    if (!$errors) redirect('/mfg/rolls.php');
}
$mat = input_int($_GET, 'material'); $st = input($_GET, 'status', 'available'); $q = input($_GET, 'q');
$w = '1=1'; $par = [];
if ($mat) { $w .= ' AND fr.material_id = :m'; $par[':m'] = $mat; }
if (in_array($st, ['available', 'quarantine', 'consumed'], true)) { $w .= ' AND fr.status = :s'; $par[':s'] = $st; }
if ($q !== '') { $w .= ' AND (fr.roll_no LIKE :q1 OR fr.lot_no LIKE :q2)'; $par += [':q1' => "%$q%", ':q2' => "%$q%"]; }
$rolls = mfg_fetch("SELECT fr.*, p.name, p.code, s.name AS supplier, g.grn_no, (SELECT GROUP_CONCAT(DISTINCT mo.mo_no) FROM cutting_rolls cr JOIN cutting_orders co ON co.id = cr.cutting_id JOIN manufacturing_orders mo ON mo.id = co.mo_id WHERE cr.roll_id = fr.id) AS used_in
    FROM fabric_rolls fr JOIN products p ON p.id = fr.material_id LEFT JOIN suppliers s ON s.id = fr.supplier_id LEFT JOIN goods_receipts g ON g.id = fr.grn_id WHERE $w ORDER BY p.name, fr.id LIMIT 300", $par);
$fabrics = mfg_fetch("SELECT p.id, p.name, p.code, COALESCE((SELECT SUM(remaining_m) FROM fabric_rolls WHERE material_id = p.id AND status = 'available'),0) AS rolls_m, COALESCE((SELECT COUNT(*) FROM fabric_rolls WHERE material_id = p.id AND status = 'available' AND remaining_m > 0),0) AS n,
    COALESCE((SELECT SUM(on_hand) FROM stock WHERE product_id = p.id),0) AS stock_m FROM products p WHERE p.material_group = 'fabric' AND p.is_active = 1 ORDER BY p.name");
$suppliers = db()->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();
$grns = mfg_fetch("SELECT g.id, g.grn_no, s.name FROM goods_receipts g JOIN suppliers s ON s.id = g.supplier_id ORDER BY g.id DESC LIMIT 30");
$pageTitle = 'Fabric rolls';
require __DIR__ . '/../includes/header.php';
page_header('Fabric rolls', 'Each roll is tracked by lot, shade and length so you can see which rolls went into which order, and reconcile fabric against stock.', can('rolls.manage') ? '<button class="btn btn-primary" data-modal-open="#rollModal">' . icon('plus', 16) . ' Register rolls</button>' : '');
nav_stores();
foreach ($errors as $err): ?><div class="alert alert-error"><?= icon('alert-circle', 18) ?><span><?= e($err) ?></span></div><?php endforeach; ?>
<div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3>Roll reconciliation</h3><div class="sub">Rolls on hand should equal fabric stock. A gap means rolls still need to be registered after a goods receipt.</div></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Fabric</th><th class="num">Rolls</th><th class="num">Roll metres</th><th class="num">Stock (system)</th><th class="num">Difference</th><th></th></tr></thead><tbody>
<?php foreach ($fabrics as $f): $d = round((float) $f['stock_m'] - (float) $f['rolls_m'], 2); ?><tr><td class="strong"><a href="<?= e(app_url('/mfg/rolls.php?material=' . $f['id'])) ?>"><?= e($f['name']) ?></a></td><td class="num"><?= (int) $f['n'] ?></td><td class="num"><?= fmt_qty($f['rolls_m']) ?> m</td><td class="num"><?= fmt_qty($f['stock_m']) ?> m</td><td class="num"><?= abs($d) < 0.5 ? '<span class="badge badge-success">Reconciled</span>' : '<span class="badge badge-warning">' . ($d > 0 ? '+' : '') . fmt_qty($d) . ' m unregistered</span>' ?></td><td class="actions"><a class="btn btn-ghost btn-sm" href="<?= e(app_url('/mfg/rolls.php?material=' . $f['id'])) ?>">Rolls</a></td></tr><?php endforeach; ?></tbody></table></div></div>
<div class="card flush"><div style="padding:16px 16px 0"><div class="filter-bar"><div class="chip-group"><?php foreach (['available' => 'Available', 'quarantine' => 'Quarantine', 'consumed' => 'Consumed', '' => 'All'] as $k => $l): ?><a class="chip <?= $st === $k ? 'active' : '' ?>" href="<?= e(query_with(['status' => $k === '' ? 'all' : $k])) ?>"><?= $l ?></a><?php endforeach; ?></div><form method="get" class="flex gap-2"><?php if ($mat) echo '<input type="hidden" name="material" value="' . $mat . '">'; ?><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Roll or lot number"></div></form></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Roll</th><th>Fabric</th><th>Lot / shade</th><th class="num">Width</th><th class="num">Length</th><th style="width:150px">Remaining</th><th>Received</th><th>Used in</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rolls as $r): ?><tr><td class="strong mono-sm"><?= e($r['roll_no']) ?></td><td><?= e($r['name']) ?></td><td class="text-secondary"><?= e($r['lot_no']) ?><div class="cell-sub"><?= e($r['shade']) ?></div></td><td class="num"><?= $r['width_cm'] ? (float) $r['width_cm'] . ' cm' : '—' ?></td><td class="num"><?= fmt_qty($r['length_m']) ?> m</td><td><?= pbar($r['length_m'] > 0 ? $r['remaining_m'] / $r['length_m'] * 100 : 0, '', fmt_qty($r['remaining_m']) . ' m') ?></td>
  <td class="text-secondary"><?= $r['grn_no'] ? e($r['grn_no']) : '—' ?><div class="cell-sub"><?= e($r['supplier']) ?></div></td><td class="text-secondary"><?= e($r['used_in'] ?: '—') ?></td><td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rolls) echo empty_state('scroll', 'No rolls found', 'Register rolls after receiving fabric.'); ?></div></div>
<?php if (can('rolls.manage')): ?><div class="modal-overlay" id="rollModal" hidden><div class="modal"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="bulk"><div class="modal-header"><h3>Register fabric rolls</h3><button class="modal-close" type="button" data-modal-close>&times;</button></div>
  <div style="padding:18px"><div class="form-group"><label>Fabric</label><select class="form-control" name="material_id" required><?php foreach ($fabrics as $f): ?><option value="<?= (int) $f['id'] ?>"><?= e($f['name']) ?></option><?php endforeach; ?></select></div>
  <div class="form-row"><div class="form-group"><label>Number of rolls</label><input class="form-control" type="number" name="count" value="1" min="1" max="200"></div><div class="form-group"><label>Length each (m)</label><input class="form-control" type="number" step="0.1" name="length_m" required></div><div class="form-group"><label>Width (cm)</label><input class="form-control" type="number" step="0.1" name="width_cm"></div></div>
  <div class="form-row"><div class="form-group"><label>Lot no.</label><input class="form-control" name="lot_no"></div><div class="form-group"><label>Shade</label><input class="form-control" name="shade"></div></div>
  <div class="form-row"><div class="form-group"><label>Goods receipt</label><select class="form-control" name="grn_id"><option value="">—</option><?php foreach ($grns as $g): ?><option value="<?= (int) $g['id'] ?>"><?= e($g['grn_no'] . ' · ' . $g['name']) ?></option><?php endforeach; ?></select></div><div class="form-group"><label>Supplier</label><select class="form-control" name="supplier_id"><option value="">—</option><?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div></div>
  <div class="form-group mb-0"><label>Store</label><select class="form-control" name="warehouse_id"><?= warehouse_options('raw') ?></select></div></div>
  <div class="modal-footer"><button class="btn btn-secondary" type="button" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Register</button></div></form></div></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
