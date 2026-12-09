<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mrp.view');

$moSel = array_values(array_filter(array_map('intval', (array) ($_GET['mo'] ?? ($_GET['mo'] ?? [])))));
if (!is_array($_GET['mo'] ?? null) && input_int($_GET, 'mo')) $moSel = [input_int($_GET, 'mo')];
$drafts = input($_GET, 'drafts', '1') === '1';

if (is_post() && can('purchase.create')) {
    verify_csrf();
    try {
        $pick = [];
        foreach ((array) ($_POST['buy'] ?? []) as $mid => $q) if ((float) $q > 0) $pick[(int) $mid] = (float) $q;
        $ids = mrp_create_pos($pick);
        flash('success', count($ids) . ' draft purchase order(s) created. Review prices, then submit them.');
        redirect(count($ids) === 1 ? '/purchasing/order_view.php?id=' . $ids[0] : '/purchasing/orders.php?status=draft');
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); redirect('/mfg/mrp.php' . ($moSel ? '?mo=' . implode(',', $moSel) : '')); }
}
$rows = mrp_calculate($moSel, $drafts);
$mos = mfg_fetch("SELECT mo.id, mo.mo_no, mo.status, mo.qty_planned, p.name, mo.due_date FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id WHERE mo.status IN ('draft','released','in_progress') ORDER BY mo.due_date");
$short = array_filter($rows, fn($r) => $r['shortage'] > 0);
$value = array_sum(array_column($short, 'value'));
$sup = []; foreach (db()->query('SELECT id, name FROM suppliers')->fetchAll() as $s) $sup[$s['id']] = $s['name'];
$pageTitle = 'Material requirements';
require __DIR__ . '/../includes/header.php';
page_header('Material requirement planning', 'Compares what open manufacturing orders need with stock and purchases already on the way — and tells procurement exactly what to buy.', '');
nav_planning();
?>
<form method="get" class="card mb-4"><div class="flex items-center gap-2 flex-wrap"><strong>Include:</strong>
  <div class="chip-group"><a class="chip <?= !$moSel ? 'active' : '' ?>" href="<?= e(query_with(['mo' => null])) ?>">All open orders</a></div>
  <select class="form-control" name="mo" style="max-width:300px" onchange="this.form.submit()"><option value="">One order only…</option><?php foreach ($mos as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $moSel === [(int) $m['id']] ? 'selected' : '' ?>><?= e($m['mo_no'] . ' · ' . $m['name'] . ' · ' . number_format($m['qty_planned']) . ' pcs') ?></option><?php endforeach; ?></select>
  <label class="check"><input type="checkbox" name="drafts" value="1" <?= $drafts ? 'checked' : '' ?> onchange="this.form.submit()"> include draft orders</label></div></form>
<div class="grid grid-4 mb-4"><?= kpi('Materials needed', (string) count($rows), 'boxes', 'blue', 'For the selected orders') ?><?= kpi('Short', (string) count($short), 'alert-triangle', $short ? 'red' : 'green', $short ? 'Need purchasing' : 'Everything is covered') ?><?= kpi('Purchase value', format_money_short($value), 'banknote', 'amber', 'Estimated at average cost') ?><?= kpi('Open orders', (string) count($mos), 'clipboard-list', 'gray', 'Draft, released and in production') ?></div>
<form method="post"><?= csrf_field() ?>
<div class="card flush"><div class="card-head" style="padding:16px 16px 0"><div><h3>Requirement vs availability</h3><div class="sub">Shortage = required − available stock − incoming purchase orders</div></div><?php if ($short && can('purchase.create')): ?><button class="btn btn-primary" type="submit"><?= icon('file-plus', 15) ?> Create purchase orders for selected</button><?php endif; ?></div>
<div class="table-wrap"><table class="data-table"><thead><tr><?php if ($short && can('purchase.create')): ?><th style="width:34px"><input type="checkbox" id="all" checked></th><?php endif; ?><th>Material</th><th class="num">Required</th><th class="num">Available</th><th class="num">On order</th><th class="num">Shortage</th><th>Supplier</th><th>Needed by</th><th>For orders</th></tr></thead><tbody>
<?php foreach ($rows as $r): $isShort = $r['shortage'] > 0; ?><tr class="<?= $isShort ? 'row-warn' : '' ?>">
  <?php if ($short && can('purchase.create')): ?><td><?php if ($isShort): ?><input type="checkbox" class="pick" checked onchange="this.closest('tr').querySelector('.qty').disabled=!this.checked"><?php endif; ?></td><?php endif; ?>
  <td><div class="strong"><?= e($r['name']) ?></div><div class="cell-sub mono"><?= e($r['code']) ?></div></td><td class="num"><?= fmt_qty($r['required']) ?> <?= e($r['unit']) ?></td><td class="num"><?= fmt_qty($r['available']) ?></td><td class="num"><?= $r['on_order'] > 0 ? fmt_qty($r['on_order']) : '—' ?></td>
  <td class="num" style="width:150px"><?php if ($isShort && can('purchase.create')): ?><input class="form-control num-input qty" type="number" step="any" min="0" name="buy[<?= (int) $r['material_id'] ?>]" value="<?= $r['shortage'] ?>"><?php elseif ($isShort): ?><strong class="text-error"><?= fmt_qty($r['shortage']) ?></strong><?php else: ?><span class="badge badge-success">Covered</span><?php endif; ?></td>
  <td class="text-secondary"><?= $r['supplier_id'] ? e($sup[$r['supplier_id']] ?? '') : '<span class="text-error">None set</span>' ?><?php if ($r['lead_time']): ?><div class="cell-sub">Lead time <?= (int) $r['lead_time'] ?> days</div><?php endif; ?></td><td><?= $r['needed_by'] ? due_chip($r['needed_by']) : '—' ?></td><td class="text-secondary text-sm" style="max-width:240px"><?= e(implode(', ', array_slice($r['orders'], 0, 3))) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('calculator', 'Nothing to plan', 'Create or release manufacturing orders to see their material needs.'); ?></div></div></form>
<script>document.getElementById('all')?.addEventListener('change',e=>document.querySelectorAll('.pick').forEach(c=>{c.checked=e.target.checked;c.dispatchEvent(new Event('change'));}));</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
