<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('catalog.view');

$type = input($_GET, 'type', 'style'); if (!in_array($type, ['style', 'finished', 'material'], true)) $type = 'style';
$q = input($_GET, 'q'); $cat = input_int($_GET, 'cat'); $grp = input($_GET, 'group');
$page = max(1, input_int($_GET, 'page', 1)); $perPage = 40; $showCost = can('products.view_cost');
$where = 'p.is_active = 1 AND p.item_type = :t'; $params = [':t' => $type];
if ($q !== '') { $where .= ' AND (p.name LIKE :q1 OR p.code LIKE :q2 OR p.colour LIKE :q3)'; $params += [':q1' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%"]; }
if ($cat) { $where .= ' AND p.category_id = :cat'; $params[':cat'] = $cat; }
if ($grp !== '') { $where .= ' AND p.material_group = :g'; $params[':g'] = $grp; }
$total = (int) mfg_val("SELECT COUNT(*) FROM products p WHERE $where", $params);
$rows = mfg_fetch("SELECT p.*, c.name AS category, s.name AS supplier,
    (SELECT COUNT(*) FROM products v WHERE v.parent_id = p.id) AS variants,
    (SELECT COALESCE(SUM(st.on_hand),0) FROM stock st WHERE st.product_id = p.id OR st.product_id IN (SELECT id FROM products WHERE parent_id = p.id)) AS on_hand,
    (SELECT b.bom_no FROM boms b WHERE b.product_id = p.id AND b.status = 'active' LIMIT 1) AS bom_no
    FROM products p LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN suppliers s ON s.id = p.preferred_supplier_id WHERE $where ORDER BY p.name LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $params);
$cats = db()->query('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll();
$counts = []; foreach (db()->query("SELECT item_type, COUNT(*) n FROM products WHERE is_active = 1 GROUP BY item_type") as $r) $counts[$r['item_type']] = (int) $r['n'];
$pageTitle = 'Styles & products';
require __DIR__ . '/../includes/header.php';
page_header('Styles, products & materials', 'Styles are what you manufacture (each with size / colour variants). Materials are what you buy to make them.', can('catalog.manage') ? '<a class="btn btn-primary" href="' . e(app_url('/catalog/product_form.php?type=' . ($type === 'finished' ? 'style' : $type))) . '">' . icon('plus', 16) . ' New ' . ($type === 'material' ? 'material' : 'style') . '</a>' : '');
nav_catalog();
?>
<div class="card flush"><div style="padding:16px 16px 0"><div class="tabbar" style="margin-bottom:12px"><?php foreach (['style' => ['Styles', 'shirt'], 'finished' => ['Variants (SKUs)', 'barcode'], 'material' => ['Raw materials', 'boxes']] as $k => [$l, $ic]): ?><a class="<?= $type === $k ? 'active' : '' ?>" href="<?= e(app_url('/catalog/products.php?type=' . $k)) ?>"><?= icon($ic, 15) ?> <?= $l ?><span class="tab-count"><?= $counts[$k] ?? 0 ?></span></a><?php endforeach; ?></div>
  <form method="get" class="filter-bar"><input type="hidden" name="type" value="<?= e($type) ?>"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Name, code or colour"></div>
  <select class="form-control" name="cat" onchange="this.form.submit()"><option value="">All categories</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $cat === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <?php if ($type === 'material'): ?><select class="form-control" name="group" onchange="this.form.submit()"><option value="">All groups</option><?php foreach (['fabric', 'thread', 'label', 'button', 'zipper', 'trim', 'packaging'] as $g): ?><option <?= $grp === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?></select><?php endif; ?></form></div>
<div class="table-wrap"><table class="data-table"><thead><?php if ($type === 'style'): ?><tr><th>Style</th><th>Category</th><th>Sizes</th><th>Colours</th><th class="num">Variants</th><th>BOM</th><th class="num">In stock</th><th class="num">Price</th></tr>
<?php elseif ($type === 'finished'): ?><tr><th>SKU</th><th>Style</th><th>Colour</th><th>Size</th><th class="num">In stock</th><th class="num">Cost</th><th class="num">Price</th></tr>
<?php else: ?><tr><th>Material</th><th>Group</th><th>Specification</th><th>Supplier</th><th class="num">Lead time</th><th class="num">In stores</th><th class="num">Avg cost</th></tr><?php endif; ?></thead><tbody>
<?php $parents = []; foreach (db()->query("SELECT id, name FROM products WHERE item_type = 'style'") as $s) $parents[$s['id']] = $s['name'];
foreach ($rows as $p): ?><tr>
<?php if ($type === 'style'): ?><td><a class="strong" href="<?= e(app_url('/catalog/product_view.php?id=' . $p['id'])) ?>"><?= e($p['name']) ?></a><div class="cell-sub mono"><?= e($p['code']) ?> · <?= e($p['fabric_desc']) ?></div></td><td><?= e($p['category']) ?></td><td class="text-secondary"><?= e($p['sizes_offered']) ?></td><td class="text-secondary"><?= e($p['colours_offered']) ?></td><td class="num"><?= (int) $p['variants'] ?></td><td><?= $p['bom_no'] ? '<span class="badge badge-success">' . e($p['bom_no']) . '</span>' : '<span class="badge badge-warning">No BOM</span>' ?></td><td class="num strong"><?= number_format($p['on_hand']) ?></td><td class="num"><?= format_money($p['default_price']) ?></td>
<?php elseif ($type === 'finished'): ?><td class="mono-sm strong"><a href="<?= e(app_url('/catalog/product_view.php?id=' . $p['id'])) ?>"><?= e($p['code']) ?></a></td><td><?= e($parents[$p['parent_id']] ?? $p['name']) ?></td><td><?= e($p['colour']) ?></td><td class="strong"><?= e($p['size']) ?></td><td class="num strong"><?= number_format($p['on_hand']) ?></td><td class="num"><?= $showCost ? format_money($p['avg_cost']) : '—' ?></td><td class="num"><?= format_money($p['default_price']) ?></td>
<?php else: ?><td><a class="strong" href="<?= e(app_url('/catalog/product_view.php?id=' . $p['id'])) ?>"><?= e($p['name']) ?></a><div class="cell-sub mono"><?= e($p['code']) ?></div></td><td><?= e(ucfirst((string) $p['material_group'])) ?></td><td class="text-secondary"><?= e(implode(' · ', array_filter([$p['composition'], $p['width_cm'] ? (float) $p['width_cm'] . ' cm' : null, $p['gsm'] ? $p['gsm'] . ' GSM' : null, $p['colour']]))) ?></td><td class="text-secondary"><?= e($p['supplier'] ?: '—') ?></td><td class="num"><?= $p['lead_time_days'] ? (int) $p['lead_time_days'] . ' d' : '—' ?></td><td class="num strong"><?= fmt_qty($p['on_hand']) ?> <span class="text-muted"><?= e($p['base_unit']) ?></span></td><td class="num"><?= $showCost ? format_money($p['avg_cost']) : '—' ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('shirt', 'Nothing here yet', 'Add one using the button above.'); ?></div><?php render_pagination($page, $perPage, $total); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
