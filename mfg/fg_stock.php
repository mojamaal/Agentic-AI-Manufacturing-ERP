<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$whId = input_int($_GET, 'wh'); $styleF = input_int($_GET, 'style');
$styles = mfg_fetch("SELECT id, code, name FROM products WHERE item_type = 'style' ORDER BY name");
$whs = mfg_fetch("SELECT id, name FROM warehouses WHERE type = 'finished' AND is_active = 1");
$w = "p.item_type = 'finished'" . ($styleF ? ' AND p.parent_id = ' . $styleF : '');
$wq = $whId ? ' AND s.warehouse_id = ' . $whId : '';
$skus = mfg_fetch("SELECT p.id, p.code, p.name, p.size, p.colour, p.parent_id, p.avg_cost, p.default_price, COALESCE((SELECT SUM(s.on_hand) FROM stock s WHERE s.product_id = p.id $wq),0) AS on_hand FROM products p WHERE $w AND p.is_active = 1 ORDER BY p.parent_id, p.colour");
$byStyle = []; $total = 0; $value = 0.0; $reservedTot = 0;
foreach ($skus as $s) {
    $res = min(reserved_qty((int) $s['id'], $whId ?: null), max(0, (float) $s['on_hand']));
    $s['reserved'] = $res; $s['avail'] = (float) $s['on_hand'] - $res; $byStyle[(int) $s['parent_id']][] = $s;
    $total += $s['on_hand']; $value += $s['on_hand'] * (float) $s['avg_cost']; $reservedTot += $res;
}
$styleNames = array_column($styles, 'name', 'id');
uasort($byStyle, fn($a, $b) => array_sum(array_column($b, 'on_hand')) <=> array_sum(array_column($a, 'on_hand')));
$awaiting = (int) mfg_val("SELECT COALESCE(SUM(soi.qty - soi.qty_dispatched - soi.qty_cancelled),0) FROM sales_order_items soi JOIN sales_orders so ON so.id = soi.so_id WHERE so.status IN ('confirmed','partially_fulfilled')");
$pageTitle = 'Finished goods';
require __DIR__ . '/../includes/header.php';
page_header('Finished goods', 'Garments approved and packed, by style, size and colour — with what is already promised to customers.', can('delivery.manage') ? '<a class="btn btn-primary" href="' . e(app_url('/sales/orders.php?status=confirmed')) . '">' . icon('truck', 15) . ' Orders to dispatch</a>' : '');
nav_stores();
?>
<div class="grid grid-4 mb-4"><?= kpi('Pieces in stock', number_format($total), 'package', 'blue', 'Finished garments') ?><?= kpi('Stock value', can('products.view_cost') ? format_money_short($value) : '—', 'banknote', 'green', 'At manufactured cost') ?><?= kpi('Reserved', number_format($reservedTot), 'lock', 'amber', 'Promised to confirmed orders') ?><?= kpi('Awaiting dispatch', number_format($awaiting), 'truck', 'gray', 'Ordered but not yet shipped') ?></div>
<form method="get" class="card tight mb-4"><div class="scope-bar"><label>Filter</label><select class="form-control" name="style" onchange="this.form.submit()"><option value="">All styles</option><?php foreach ($styles as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $styleF === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select><select class="form-control" name="wh" onchange="this.form.submit()"><option value="">All warehouses</option><?php foreach ($whs as $w2): ?><option value="<?= (int) $w2['id'] ?>" <?= $whId === (int) $w2['id'] ? 'selected' : '' ?>><?= e($w2['name']) ?></option><?php endforeach; ?></select></div></form>
<?php foreach ($byStyle as $sid => $list): $cells = []; $tot = 0; foreach ($list as $s) { $cells[$s['colour']][$s['size']] = (int) $s['on_hand']; $tot += $s['on_hand']; } ?>
<div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3><?= e($styleNames[$sid] ?? 'Other') ?></h3><div class="sub"><?= number_format($tot) ?> pieces in stock · size × colour</div></div></div>
<?= size_grid($cells, fn($v) => $v === null ? '<span class="text-muted">–</span>' : ($v <= 0 ? '<span class="text-muted">0</span>' : '<strong>' . number_format($v) . '</strong>')) ?></div>
<?php endforeach; if (!$byStyle) echo empty_state('package', 'No finished goods yet', 'Receive packed garments from a manufacturing order.'); ?>
<?php if ($byStyle): ?><div class="card flush"><div class="card-head" style="padding:16px 16px 0"><h3>SKU detail</h3></div><div class="table-wrap"><table class="data-table"><thead><tr><th>SKU</th><th>Colour</th><th>Size</th><th class="num">In stock</th><th class="num">Reserved</th><th class="num">Available</th><th class="num">Unit cost</th><th class="num">Selling price</th></tr></thead><tbody>
<?php foreach ($byStyle as $list) foreach ($list as $s): if ($s['on_hand'] <= 0 && $s['reserved'] <= 0) continue; ?><tr><td class="mono-sm strong"><a href="<?= e(app_url('/catalog/product_view.php?id=' . $s['id'])) ?>"><?= e($s['code']) ?></a></td><td><?= e($s['colour']) ?></td><td><?= e($s['size']) ?></td><td class="num strong"><?= number_format($s['on_hand']) ?></td><td class="num"><?= $s['reserved'] ?: '—' ?></td><td class="num <?= $s['avail'] < 0 ? 'text-error' : '' ?>"><?= number_format($s['avail']) ?></td><td class="num"><?= can('products.view_cost') ? format_money($s['avg_cost']) : '—' ?></td><td class="num"><?= format_money($s['default_price']) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
