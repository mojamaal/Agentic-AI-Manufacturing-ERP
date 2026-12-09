<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$id = input_int($_GET, 'id');
$co = $id ? mfg_row('SELECT co.*, mo.mo_no, mo.bom_id, p.name AS style FROM cutting_orders co JOIN manufacturing_orders mo ON mo.id = co.mo_id JOIN products p ON p.id = mo.product_id WHERE co.id = :id', [':id' => $id]) : null;
if (!$co) { flash('error', 'Cutting order not found.'); redirect('/mfg/cutting.php'); }
if (is_post()) {
    verify_csrf(); if (!can('cutting.manage')) deny_access();
    try {
        switch (input($_POST, 'action')) {
            case 'issue':
                $r = []; foreach ((array) ($_POST['roll'] ?? []) as $rid => $m) if (isset($_POST['sel'][$rid]) && (float) $m > 0) $r[(int) $rid] = (float) $m;
                cutting_issue_fabric($id, $r); flash('success', 'Fabric issued to the cutting table.'); break;
            case 'record':
                cutting_record($id, array_map('intval', (array) ($_POST['size'] ?? [])), array_map('floatval', (array) ($_POST['used'] ?? [])), input_int($_POST, 'workers'), input_float($_POST, 'hours'), input_int($_POST, 'bundle', 50), input_date($_POST, 'cut_date', app_today()));
                flash('success', 'Cutting recorded. Unused fabric was returned to stores.'); break;
            case 'transfer': cutting_transfer($id); flash('success', 'Bundles transferred to the sewing department.'); break;
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/mfg/cutting_view.php?id=' . $id);
}
$sizes = mfg_fetch('SELECT cs.*, p.size, p.colour, p.code FROM cutting_sizes cs JOIN mo_lines ml ON ml.id = cs.mo_line_id JOIN products p ON p.id = ml.product_id WHERE cs.cutting_id = :c', [':c' => $id]);
usort($sizes, fn($a, $b) => [$a['colour'], size_rank($a['size'])] <=> [$b['colour'], size_rank($b['size'])]);
$crolls = mfg_fetch('SELECT cr.*, fr.roll_no, fr.lot_no, fr.shade, p.name FROM cutting_rolls cr JOIN fabric_rolls fr ON fr.id = cr.roll_id JOIN products p ON p.id = fr.material_id WHERE cr.cutting_id = :c ORDER BY cr.id', [':c' => $id]);
$bundles = mfg_fetch('SELECT b.*, p.size, p.colour FROM bundles b JOIN mo_lines ml ON ml.id = b.mo_line_id JOIN products p ON p.id = ml.product_id WHERE b.cutting_id = :c ORDER BY b.id', [':c' => $id]);
$fabs = fabric_materials((int) $co['mo_id']);
$stepKeys = ['open' => 'Issue fabric', 'fabric_issued' => 'Record cutting', 'cut' => 'Transfer to sewing', 'transferred' => 'At sewing'];
$var = (float) $co['consumed_fabric'] - (float) $co['planned_fabric'];
$pageTitle = $co['co_no'];
require __DIR__ . '/../includes/header.php';
page_header($co['co_no'], '<a class="link" href="' . e(app_url('/mfg/order_view.php?id=' . $co['mo_id'])) . '">' . e($co['mo_no']) . '</a> · ' . e($co['style']) . ' · table ' . e($co['table_no'] ?: '—') . ' · ' . status_badge($co['status']), '', [['Cutting', '/mfg/cutting.php'], [$co['co_no'], null]]);
echo workflow_steps($stepKeys, $co['status']);
?>
<div class="hero-strip"><div><div class="hl">Planned fabric</div><div class="hv"><?= fmt_qty($co['planned_fabric']) ?> m</div><div class="hs">from the BOM incl. wastage</div></div><div><div class="hl">Issued</div><div class="hv"><?= fmt_qty($co['issued_fabric']) ?> m</div></div>
  <div><div class="hl">Used</div><div class="hv"><?= $co['consumed_fabric'] > 0 ? fmt_qty($co['consumed_fabric']) . ' m' : '—' ?></div></div><div><div class="hl">Returned to stores</div><div class="hv"><?= $co['status'] === 'open' || $co['status'] === 'fabric_issued' ? '—' : fmt_qty($co['returned_fabric']) . ' m' ?></div></div>
  <div><div class="hl">Variance</div><div class="hv <?= $var > 0 ? 'tone-neg' : 'tone-pos' ?>"><?= $co['consumed_fabric'] > 0 ? ($var > 0 ? '+' : '') . fmt_qty($var) . ' m' : '—' ?></div><div class="hs"><?= $co['consumed_fabric'] > 0 && $co['planned_fabric'] > 0 ? round($var / (float) $co['planned_fabric'] * 100, 1) . '% vs plan' : '' ?></div></div></div>

<?php if ($co['status'] === 'open' && can('cutting.manage')): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="issue">
<?php foreach ($fabs as $f): $rolls = rolls_available((int) $f['material_id']); $left = (float) $f['qty_required'] - ((float) $f['qty_issued'] - (float) $f['qty_returned']); ?>
  <div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3><?= e($f['name']) ?></h3><div class="sub">Required for the order <?= fmt_qty($f['qty_required']) ?> m · still to issue <strong><?= fmt_qty(max(0, $left)) ?> m</strong>. Tick the rolls and the metres to issue.</div></div></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th style="width:34px"></th><th>Roll</th><th>Lot / shade</th><th class="num">Available</th><th style="width:150px">Issue (m)</th></tr></thead><tbody>
  <?php foreach ($rolls as $r): ?><tr><td><input type="checkbox" name="sel[<?= (int) $r['id'] ?>]" class="rsel" data-m="<?= (float) $r['remaining_m'] ?>"></td><td class="strong mono-sm"><?= e($r['roll_no']) ?></td><td class="text-secondary"><?= e($r['lot_no']) ?> <?= e($r['shade']) ?></td><td class="num"><?= fmt_qty($r['remaining_m']) ?> m</td><td><input class="form-control num-input rm" type="number" step="0.01" min="0" max="<?= (float) $r['remaining_m'] ?>" name="roll[<?= (int) $r['id'] ?>]" value="<?= (float) $r['remaining_m'] ?>"></td></tr><?php endforeach; ?></tbody></table>
  <?php if (!$rolls) echo empty_state('scroll', 'No rolls registered for this fabric', 'Register the received rolls first.', '<a class="btn btn-secondary btn-sm" href="' . e(app_url('/mfg/rolls.php')) . '">Fabric rolls</a>'); ?></div></div>
<?php endforeach; ?>
<div class="action-bar"><span class="text-muted text-sm">Issued: <strong id="issuedTotal">0</strong> m selected. Issued fabric moves into work-in-progress for this order.</span><button class="btn btn-primary btn-lg" type="submit"><?= icon('arrow-right-from-line', 16) ?> Issue selected rolls</button></div></form>
<script>(function(){const upd=()=>{let t=0;document.querySelectorAll('.rsel:checked').forEach(c=>t+=parseFloat(c.closest('tr').querySelector('.rm').value)||0);document.getElementById('issuedTotal').textContent=t.toLocaleString(undefined,{maximumFractionDigits:1});};document.addEventListener('change',e=>{if(e.target.classList.contains('rsel')||e.target.classList.contains('rm'))upd();});})();</script>

<?php elseif ($co['status'] === 'fabric_issued' && can('cutting.manage')): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="record">
  <div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3>1 · Pieces cut per size</h3><div class="sub">Count after cutting and checking the pieces</div></div></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Colour</th><th>Size</th><th class="num">Required</th><th style="width:150px">Cut quantity</th></tr></thead><tbody>
  <?php foreach ($sizes as $s): ?><tr><td><?= e($s['colour']) ?></td><td class="strong"><?= e($s['size']) ?></td><td class="num"><?= number_format($s['qty_required']) ?></td><td><input class="form-control num-input" type="number" min="0" name="size[<?= (int) $s['id'] ?>]" value="<?= (int) $s['qty_required'] ?>"></td></tr><?php endforeach; ?></tbody></table></div></div>
  <div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3>2 · Fabric actually used per roll</h3><div class="sub">Whatever was not used goes back to the stores automatically (end-bits stay on the roll).</div></div></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Roll</th><th>Fabric</th><th class="num">Issued</th><th style="width:170px">Used (m)</th></tr></thead><tbody>
  <?php foreach ($crolls as $r): ?><tr><td class="strong mono-sm"><?= e($r['roll_no']) ?></td><td><?= e($r['name']) ?></td><td class="num"><?= fmt_qty($r['issued_m']) ?> m</td><td><input class="form-control num-input" type="number" step="0.01" min="0" max="<?= (float) $r['issued_m'] ?>" name="used[<?= (int) $r['id'] ?>]" value="<?= (float) $r['issued_m'] ?>"></td></tr><?php endforeach; ?></tbody></table></div></div>
  <div class="card mb-4"><h3>3 · Crew &amp; bundles</h3><div class="form-row mt-2"><div class="form-group"><label>Cutting date</label><input class="form-control" type="date" name="cut_date" value="<?= e(date('Y-m-d')) ?>"></div><div class="form-group"><label>Workers</label><input class="form-control" type="number" name="workers" value="<?= (int) (mfg_val("SELECT workers_planned FROM production_lines WHERE kind = 'cutting' LIMIT 1") ?: 8) ?>"></div><div class="form-group"><label>Hours worked</label><input class="form-control" type="number" step="0.5" name="hours" value="8"></div><div class="form-group"><label>Pieces per bundle</label><input class="form-control" type="number" name="bundle" value="50"></div></div></div>
  <div class="action-bar"><span class="text-muted text-sm">Creates numbered bundles and records fabric wastage against the plan.</span><button class="btn btn-primary btn-lg" type="submit"><?= icon('scissors', 16) ?> Save cutting result</button></div></form>

<?php else: ?>
<div class="grid grid-2 mb-4"><div class="card flush"><div class="card-head" style="padding:16px 16px 0"><h3>Fabric rolls used</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Roll</th><th class="num">Issued</th><th class="num">Used</th><th class="num">Returned</th></tr></thead><tbody><?php foreach ($crolls as $r): ?><tr><td class="mono-sm strong"><?= e($r['roll_no']) ?></td><td class="num"><?= fmt_qty($r['issued_m']) ?></td><td class="num"><?= fmt_qty($r['used_m']) ?></td><td class="num"><?= (float) $r['returned_m'] > 0 ? fmt_qty($r['returned_m']) : '—' ?></td></tr><?php endforeach; ?></tbody></table></div></div>
  <div class="card flush"><div class="card-head" style="padding:16px 16px 0"><h3>Cut quantity by size</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Colour</th><th>Size</th><th class="num">Required</th><th class="num">Cut</th></tr></thead><tbody><?php foreach ($sizes as $s): ?><tr><td><?= e($s['colour']) ?></td><td class="strong"><?= e($s['size']) ?></td><td class="num"><?= number_format($s['qty_required']) ?></td><td class="num strong"><?= number_format($s['qty_cut']) ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<?php if ($co['status'] === 'cut' && can('cutting.manage')) echo next_step('arrow-right', 'Hand the bundles to sewing', count($bundles) . ' bundles (' . number_format(array_sum(array_column($bundles, 'qty'))) . ' pcs) are ready at the cutting table.', action_btn('transfer', 'Transfer to sewing', 'btn btn-primary', [], '', 'arrow-right'), 'info'); ?>
<div class="card flush"><div class="card-head" style="padding:16px 16px 0"><h3>Bundles</h3><span class="text-muted text-sm"><?= count($bundles) ?> bundles</span></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Bundle</th><th>Colour</th><th>Size</th><th class="num">Pieces</th><th>Status</th></tr></thead><tbody><?php foreach (array_slice($bundles, 0, 120) as $b): ?><tr><td class="mono-sm strong"><?= e($b['bundle_no']) ?></td><td><?= e($b['colour']) ?></td><td><?= e($b['size']) ?></td><td class="num"><?= (int) $b['qty'] ?></td><td><?= status_badge($b['status']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
