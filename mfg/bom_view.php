<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$id = input_int($_GET, 'id');
$bom = $id ? mfg_row('SELECT b.*, p.name AS style, p.code AS style_code, p.default_price, p.sizes_offered, p.colours_offered FROM boms b JOIN products p ON p.id = b.product_id WHERE b.id = :id', [':id' => $id]) : null;
if (!$bom) redirect('/mfg/boms.php');
if (is_post()) {
    verify_csrf();
    try { if (input($_POST, 'action') === 'approve' && can('bom.approve')) { bom_activate($id); flash('success', 'BOM approved and now active.'); } }
    catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/mfg/bom_view.php?id=' . $id);
}
$items = bom_items_for($id);
$versions = mfg_fetch('SELECT id, bom_no, version, status FROM boms WHERE product_id = :p ORDER BY version DESC', [':p' => $bom['product_id']]);
$used = mfg_fetch('SELECT id, mo_no, status, qty_planned FROM manufacturing_orders WHERE bom_id = :b ORDER BY id DESC LIMIT 8', [':b' => $id]);
$hist = mfg_fetch("SELECT a.*, u.full_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.entity_type = 'bom' AND a.entity_id IN (" . implode(',', array_map('intval', array_column($versions, 'id'))) . ') ORDER BY a.id DESC LIMIT 15');
$mat = bom_unit_material_cost($id); $std = $mat + (float) $bom['std_labour'] + (float) $bom['std_overhead'];
$sizes = array_values(array_filter(array_map('trim', explode(',', (string) $bom['sizes_offered']))));
$colours = array_values(array_filter(array_map('trim', explode(',', (string) $bom['colours_offered']))));
$pageTitle = $bom['bom_no'];
$acts = '';
if (can('bom.manage') && $bom['status'] !== 'archived') $acts .= '<a class="btn btn-secondary" href="' . e(app_url('/mfg/bom_form.php?id=' . $id)) . '">' . icon('pencil', 15) . ' Edit</a>';
if (can('bom.approve') && $bom['status'] === 'draft') $acts .= action_btn('approve', 'Approve BOM', 'btn btn-primary', [], '', 'check');
require __DIR__ . '/../includes/header.php';
page_header($bom['bom_no'] . ' · v' . $bom['version'], e($bom['style']) . ' · ' . status_badge($bom['status']), $acts, [['Bills of materials', '/mfg/boms.php'], [$bom['bom_no'], null]]);
?>
<div class="hero-strip"><div><div class="hl">Materials</div><div class="hv"><?= count($items) ?></div><div class="hs">lines</div></div><div><div class="hl">Avg. material cost / pc</div><div class="hv"><?= can('products.view_cost') ? format_money($mat) : '—' ?></div></div>
  <div><div class="hl">Labour + overhead</div><div class="hv"><?= can('products.view_cost') ? format_money((float) $bom['std_labour'] + (float) $bom['std_overhead']) : '—' ?></div><div class="hs">SAM <?= (float) $bom['sam_minutes'] ?> min</div></div>
  <div><div class="hl">Standard cost / pc</div><div class="hv"><?= can('products.view_cost') ? format_money($std) : '—' ?></div></div><div><div class="hl">Selling price</div><div class="hv"><?= format_money($bom['default_price']) ?></div><div class="hs"><?= (float) $bom['default_price'] > 0 && can('products.view_cost') ? round(($bom['default_price'] - $std) / $bom['default_price'] * 100, 1) . '% margin' : '' ?></div></div></div>
<div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3>Materials per piece</h3><div class="sub">Quantity needed to make one piece</div></div></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Material</th><th>Group</th><th class="num">Qty / piece</th><th class="num">Wastage</th><th class="num">Qty incl. wastage</th><th>Size</th><th>Colour</th><th class="num">Cost / pc</th></tr></thead><tbody>
<?php foreach ($items as $i): $q = (float) $i['qty_per_unit'] * (1 + (float) $i['wastage_pct'] / 100); ?><tr><td><?= sku_cell($i) ?></td><td class="text-secondary"><?= e(ucfirst((string) $i['material_group'])) ?></td><td class="num"><?= rtrim(rtrim(number_format((float) $i['qty_per_unit'], 4), '0'), '.') ?> <?= e($i['base_unit']) ?></td><td class="num"><?= (float) $i['wastage_pct'] ?>%</td><td class="num strong"><?= rtrim(rtrim(number_format($q, 4), '0'), '.') ?></td><td><?= $i['size'] ? '<span class="tag">' . e($i['size']) . '</span>' : '<span class="text-muted">All</span>' ?></td><td><?= $i['colour'] ? '<span class="tag batch">' . e($i['colour']) . '</span>' : '<span class="text-muted">All</span>' ?></td><td class="num"><?= can('products.view_cost') ? format_money($q * (float) $i['avg_cost']) : '—' ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php if ($sizes && $colours): ?><div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3>Main fabric per piece by size &amp; colour</h3><div class="sub">Shows how consumption varies across the size range</div></div></div>
<?php $cells = []; foreach ($colours as $c) foreach ($sizes as $s) { $sum = 0.0; foreach ($items as $i) if ($i['material_group'] === 'fabric' && bom_applies($i, $s, $c)) $sum += (float) $i['qty_per_unit'] * (1 + (float) $i['wastage_pct'] / 100); $cells[$c][$s] = $sum ?: null; }
echo size_grid($cells, fn($v) => $v === null ? '–' : number_format($v, 3) . ' m', false); ?></div><?php endif; ?>
<div class="grid grid-3"><div class="card"><div class="card-head"><h3>Versions</h3></div><div class="list-rows"><?php foreach ($versions as $v): ?><a href="<?= e(app_url('/mfg/bom_view.php?id=' . $v['id'])) ?>"><span class="strong"><?= e($v['bom_no']) ?> · v<?= (int) $v['version'] ?></span><?= status_badge($v['status']) ?></a><?php endforeach; ?></div></div>
  <div class="card"><div class="card-head"><h3>Used by orders</h3></div><div class="list-rows"><?php foreach ($used as $u): ?><a href="<?= e(app_url('/mfg/order_view.php?id=' . $u['id'])) ?>"><span class="strong"><?= e($u['mo_no']) ?></span><span><?= number_format($u['qty_planned']) ?> pcs · <?= status_badge($u['status']) ?></span></a><?php endforeach; if (!$used) echo '<div class="text-muted text-sm">Not used yet.</div>'; ?></div></div>
  <div class="card"><div class="card-head"><h3>Change history</h3></div><div class="list-rows"><?php foreach ($hist as $h): ?><div style="display:block"><div class="text-sm"><?= e($h['details']) ?></div><div class="cell-sub"><?= e(fmt_datetime($h['created_at'])) ?> · <?= e($h['full_name']) ?></div></div><?php endforeach; if (!$hist) echo '<div class="text-muted text-sm">No changes recorded.</div>'; ?></div></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
