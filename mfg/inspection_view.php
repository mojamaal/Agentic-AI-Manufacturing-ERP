<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$id = input_int($_GET, 'id');
$i = $id ? mfg_row('SELECT i.*, mo.mo_no, p.name AS style, pl.code AS line, m.name AS material, u.full_name AS inspector, a.full_name AS approver, g.grn_no FROM inspections i LEFT JOIN manufacturing_orders mo ON mo.id = i.mo_id LEFT JOIN products p ON p.id = mo.product_id LEFT JOIN production_lines pl ON pl.id = i.line_id LEFT JOIN products m ON m.id = i.material_id LEFT JOIN users u ON u.id = i.inspector_id LEFT JOIN users a ON a.id = i.approved_by LEFT JOIN goods_receipts g ON g.id = i.grn_id WHERE i.id = :id', [':id' => $id]) : null;
if (!$i) { flash('error', 'Inspection not found.'); redirect('/mfg/quality.php'); }
if (is_post()) {
    verify_csrf();
    try {
        if (input($_POST, 'action') === 'approve') { if (!can('qc.approve')) deny_access(); inspection_approve($id); flash('success', 'Inspection approved.'); }
        if (input($_POST, 'action') === 'rework') { if (!can('qc.inspect')) deny_access(); inspection_rework_done($id, input_float($_POST, 'qty'), array_map('intval', (array) ($_POST['by'] ?? []))); flash('success', 'Rework recorded.'); }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/mfg/inspection_view.php?id=' . $id);
}
$defects = mfg_fetch('SELECT d.*, t.name FROM inspection_defects d JOIN defect_types t ON t.id = d.defect_type_id WHERE d.inspection_id = :i ORDER BY d.qty DESC', [':i' => $id]);
$lines = mfg_fetch('SELECT il.*, p.size, p.colour FROM inspection_lines il JOIN mo_lines ml ON ml.id = il.mo_line_id JOIN products p ON p.id = ml.product_id WHERE il.inspection_id = :i', [':i' => $id]);
$left = (float) $i['qty_rework'] - (float) $i['qty_reworked'];
$rate = (float) $i['qty_inspected'] > 0 ? round((float) $i['qty_passed'] / (float) $i['qty_inspected'] * 100, 1) : 0;
$pageTitle = $i['insp_no'];
require __DIR__ . '/../includes/header.php';
page_header($i['insp_no'] . ' · ' . qc_stages()[$i['stage']][0] . ' inspection', ($i['mo_no'] ? '<a class="link" href="' . e(app_url('/mfg/order_view.php?id=' . $i['mo_id'])) . '">' . e($i['mo_no']) . '</a> · ' . e($i['style']) : e($i['material'] ?: '')) . ' · ' . status_badge($i['status']) . ' ' . status_badge($i['result']), can('qc.approve') && $i['status'] === 'submitted' ? action_btn('approve', 'Approve inspection', 'btn btn-primary', [], '', 'check') : '', [['Quality control', '/mfg/quality.php'], [$i['insp_no'], null]]);
if ($i['status'] === 'submitted') echo next_step('clock', 'Awaiting approval', $i['stage'] === 'final' ? 'Passed garments are released for packing only after a quality manager approves.' : 'A quality manager must approve this inspection.', '', 'warn');
?>
<div class="hero-strip"><div><div class="hl">Inspected</div><div class="hv"><?= fmt_qty($i['qty_inspected']) ?></div></div><div><div class="hl">Passed</div><div class="hv"><?= fmt_qty($i['qty_passed']) ?></div></div><div><div class="hl">Failed</div><div class="hv <?= $i['qty_failed'] > 0 ? 'tone-neg' : '' ?>"><?= fmt_qty($i['qty_failed']) ?></div></div><div><div class="hl">Pass rate</div><div class="hv"><?= $rate ?>%</div></div>
  <div><div class="hl">Rework / reject</div><div class="hv" style="font-size:17px"><?= fmt_qty($i['qty_rework']) ?> / <?= fmt_qty($i['qty_reject']) ?></div><div class="hs"><?= fmt_qty($i['qty_reworked']) ?> reworked</div></div></div>
<div class="grid grid-2 mb-4"><div class="card"><div class="card-head"><h3>Details</h3></div><div class="facts"><?= fact('Date', e(fmt_date($i['insp_date']))) ?><?= fact('Inspector', e($i['inspector'] ?: '—')) ?><?= fact('Approved by', e($i['approver'] ?: '—')) ?><?= $i['line'] ? fact('Line', e($i['line'])) : '' ?><?= $i['grn_no'] ? fact('Goods receipt', e($i['grn_no'])) : '' ?><?= $i['aql_level'] ? fact('AQL', e($i['aql_level']) . ' · sample ' . (int) $i['sample_size'] . ' · accept ≤ ' . (int) $i['accept_no']) : '' ?></div><?php if ($i['notes']): ?><p class="text-secondary mt-4"><?= e($i['notes']) ?></p><?php endif; ?></div>
  <div class="card"><div class="card-head"><h3>Defects</h3></div><?php foreach ($defects as $d): ?><div class="list-rows"><div><span class="strong"><?= e($d['name']) ?></span><span><?= fmt_qty($d['qty']) ?> · <span class="badge badge-<?= $d['disposition'] === 'rework' ? 'warning' : ($d['disposition'] === 'accept' ? 'success' : 'error') ?>"><?= e(str_replace('_', ' ', $d['disposition'])) ?></span></span></div></div><?php endforeach; if (!$defects) echo '<div class="text-muted text-sm">No defects — clean pass.</div>'; ?></div></div>
<?php if ($lines): ?><div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><h3>Size-wise result</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Colour</th><th>Size</th><th class="num">Inspected</th><th class="num">Passed</th><th class="num">Failed</th></tr></thead><tbody><?php foreach ($lines as $l): ?><tr><td><?= e($l['colour']) ?></td><td class="strong"><?= e($l['size']) ?></td><td class="num"><?= $l['qty_inspected'] ?></td><td class="num"><?= $l['qty_passed'] ?></td><td class="num <?= $l['qty_failed'] ? 'text-error' : '' ?>"><?= $l['qty_failed'] ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php if ($i['status'] === 'approved' && $left > 0.0004 && can('qc.inspect')): ?><div class="card"><div class="card-head"><div><h3>Rework completed</h3><div class="sub"><?= fmt_qty($left) ?> piece(s) are still waiting to be repaired and re-checked.</div></div></div>
  <form method="post" class="flex gap-2 flex-wrap items-end"><?= csrf_field() ?><input type="hidden" name="action" value="rework">
  <?php if ($i['stage'] === 'final' && $lines): foreach ($lines as $l): if ($l['qty_failed'] > 0): ?><div class="form-group mb-0"><label><?= e($l['colour'] . ' ' . $l['size']) ?> (failed <?= $l['qty_failed'] ?>)</label><input class="form-control num-input" style="width:110px" type="number" min="0" max="<?= (int) $l['qty_failed'] ?>" name="by[<?= (int) $l['id'] ?>]"></div><?php endif; endforeach; ?><input type="hidden" name="qty" value="<?= $left ?>">
  <?php else: ?><div class="form-group mb-0"><label>Pieces repaired</label><input class="form-control num-input" style="width:140px" type="number" step="any" min="0" max="<?= $left ?>" name="qty" value="<?= $left ?>"></div><?php endif; ?>
  <button class="btn btn-primary" type="submit">Record rework</button></form></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
