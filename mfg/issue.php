<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('materials.issue');

$moId = input_int($_GET, 'mo_id'); $mode = input($_GET, 'mode') === 'return' ? 'return' : 'issue';
$mo = $moId ? mo_get($moId) : null;
$errors = [];
if ($mo && is_post()) {
    verify_csrf();
    $lines = [];
    foreach ((array) ($_POST['qty'] ?? []) as $mid => $q) if ((float) $q > 0) $lines[] = ['material_id' => (int) $mid, 'qty' => (float) $q];
    try {
        $iid = $mode === 'issue' ? material_issue($moId, $lines, input($_POST, 'note')) : material_return($moId, $lines, input($_POST, 'note'));
        flash('success', ($mode === 'issue' ? 'Materials issued to ' : 'Materials returned from ') . $mo['mo_no'] . '.');
        redirect('/mfg/order_view.php?id=' . $moId . '&tab=materials');
    } catch (RuntimeException $e) { $errors[] = $e->getMessage(); }
}
$open = mfg_fetch("SELECT mo.id, mo.mo_no, p.name FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id WHERE mo.status IN ('released','in_progress') ORDER BY mo.mo_no");
$mats = $mo ? mo_material_status($moId) : [];
$pageTitle = 'Issue materials';
require __DIR__ . '/../includes/header.php';
page_header($mode === 'issue' ? 'Issue materials to production' : 'Return materials to stores', 'Stock leaves the stores and its cost moves into work-in-progress for the order. Fabric is issued by roll through the cutting order.', '', [['Raw materials', '/mfg/materials.php'], ['Issue', null]]);
foreach ($errors as $err): ?><div class="alert alert-error"><?= icon('alert-circle', 18) ?><span><?= e($err) ?></span></div><?php endforeach; ?>
<form method="get" class="card mb-4"><input type="hidden" name="mode" value="<?= e($mode) ?>"><div class="form-row"><div class="form-group" style="flex:2"><label>Manufacturing order</label><select class="form-control" name="mo_id" onchange="this.form.submit()"><option value="">Select an order…</option><?php foreach ($open as $o): ?><option value="<?= (int) $o['id'] ?>" <?= $moId === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['mo_no'] . ' · ' . $o['name']) ?></option><?php endforeach; ?></select></div>
  <div class="form-group"><label>Action</label><div class="segmented"><label><input type="radio" name="m" <?= $mode === 'issue' ? 'checked' : '' ?> onclick="location.href='<?= e(query_with(['mode' => 'issue'])) ?>'"><span>Issue</span></label><label><input type="radio" name="m" <?= $mode === 'return' ? 'checked' : '' ?> onclick="location.href='<?= e(query_with(['mode' => 'return'])) ?>'"><span>Return unused</span></label></div></div></div></form>
<?php if ($mo): ?>
<form method="post"><?= csrf_field() ?>
  <div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3><?= e($mo['mo_no']) ?> · <?= e($mo['style_name']) ?></h3><div class="sub"><?= $mode === 'issue' ? 'Enter the quantity handed over to production. Defaults to what is still to be issued.' : 'Enter the quantity coming back from production.' ?></div></div></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Material</th><th class="num">Required</th><th class="num">Net issued</th><th class="num"><?= $mode === 'issue' ? 'Still to issue' : 'Can return' ?></th><th class="num">In stores</th><th style="width:150px"><?= $mode === 'issue' ? 'Issue now' : 'Return' ?></th></tr></thead><tbody>
  <?php foreach ($mats as $m): $isFab = $m['material_group'] === 'fabric'; $max = $mode === 'issue' ? $m['to_issue'] : $m['net_issued']; ?>
    <tr><td><?= sku_cell($m) ?></td><td class="num"><?= fmt_qty($m['qty_required']) ?></td><td class="num"><?= fmt_qty($m['net_issued']) ?></td><td class="num strong"><?= fmt_qty($max) ?> <?= e($m['base_unit']) ?></td><td class="num <?= $m['on_hand'] < $max ? 'text-error' : '' ?>"><?= fmt_qty($m['on_hand']) ?></td>
    <td><?php if ($isFab && $mode === 'issue'): ?><span class="text-muted text-sm">By roll via <a class="link" href="<?= e(app_url('/mfg/cutting.php?mo_id=' . $moId)) ?>">cutting order</a></span><?php elseif ($max > 0): ?><input class="form-control num-input" type="number" step="any" min="0" max="<?= $max ?>" name="qty[<?= (int) $m['material_id'] ?>]" value="<?= $mode === 'issue' ? min($max, max(0, $m['free'] + $m['qty_issued'] > 0 ? $max : 0)) ?: '' : '' ?>"><?php else: ?><span class="text-muted">—</span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div>
  <div class="card mb-4"><div class="form-group mb-0"><label>Note <span class="label-opt">(optional)</span></label><input class="form-control" name="note" maxlength="255" placeholder="e.g. Trims issued to Line 02"></div></div>
  <div class="action-bar"><span class="text-muted text-sm">This is recorded in the audit log with your name.</span><button class="btn btn-primary btn-lg" type="submit"><?= icon($mode === 'issue' ? 'arrow-right-from-line' : 'undo-2', 16) ?> <?= $mode === 'issue' ? 'Issue materials' : 'Return to stores' ?></button></div>
</form>
<?php else: echo empty_state('arrow-right-from-line', 'Choose a manufacturing order', 'Only released orders can receive materials.'); endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
