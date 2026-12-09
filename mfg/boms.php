<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$rows = mfg_fetch("SELECT b.*, p.name AS style, p.code AS style_code, p.default_price, (SELECT COUNT(*) FROM bom_items WHERE bom_id = b.id) AS items, (SELECT COUNT(*) FROM manufacturing_orders WHERE bom_id = b.id) AS used
    FROM boms b JOIN products p ON p.id = b.product_id ORDER BY p.name, b.version DESC");
$noBom = mfg_fetch("SELECT p.id, p.code, p.name FROM products p WHERE p.item_type = 'style' AND p.is_active = 1 AND NOT EXISTS (SELECT 1 FROM boms b WHERE b.product_id = p.id AND b.status = 'active')");
$pageTitle = 'Bills of materials';
require __DIR__ . '/../includes/header.php';
page_header('Bills of materials', 'The recipe for each style: which materials, how much per piece, and the wastage allowance. Production orders and material planning are calculated from it.',
    can('bom.manage') ? '<a class="btn btn-primary" href="' . e(app_url('/mfg/bom_form.php')) . '">' . icon('plus', 16) . ' New BOM</a>' : '');
nav_catalog();
foreach ($noBom as $n): ?><div class="callout warn mb-4"><?= icon('alert-triangle', 16) ?> <strong><?= e($n['name']) ?></strong> has no approved BOM — it cannot be put into production. <?php if (can('bom.manage')): ?><a class="link" href="<?= e(app_url('/mfg/bom_form.php?product_id=' . $n['id'])) ?>">Create BOM</a><?php endif; ?></div><?php endforeach; ?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>BOM</th><th>Style</th><th class="num">Materials</th><th class="num">Material cost / pc</th><th class="num">Std. labour + overhead</th><th class="num">Std. cost / pc</th><th class="num">Selling price</th><th class="num">Margin</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $b): $mat = bom_unit_material_cost((int) $b['id']); $std = $mat + (float) $b['std_labour'] + (float) $b['std_overhead']; $m = (float) $b['default_price'] > 0 ? ((float) $b['default_price'] - $std) / (float) $b['default_price'] * 100 : 0; ?>
  <tr class="<?= $b['status'] === 'archived' ? 'row-muted' : '' ?>"><td class="strong"><a href="<?= e(app_url('/mfg/bom_view.php?id=' . $b['id'])) ?>"><?= e($b['bom_no']) ?></a> <span class="text-muted">v<?= (int) $b['version'] ?></span><div class="cell-sub"><?= e($b['name']) ?></div></td>
  <td><div class="strong"><?= e($b['style']) ?></div><div class="cell-sub mono"><?= e($b['style_code']) ?></div></td><td class="num"><?= (int) $b['items'] ?></td>
  <td class="num"><?= can('products.view_cost') ? format_money($mat) : '—' ?></td><td class="num"><?= can('products.view_cost') ? format_money((float) $b['std_labour'] + (float) $b['std_overhead']) : '—' ?></td><td class="num strong"><?= can('products.view_cost') ? format_money($std) : '—' ?></td>
  <td class="num"><?= format_money($b['default_price']) ?></td><td class="num"><?= can('products.view_cost') ? '<span class="badge badge-' . ($m >= 20 ? 'success' : ($m >= 10 ? 'warning' : 'error')) . '">' . round($m, 1) . '%</span>' : '—' ?></td><td><?= status_badge($b['status']) ?></td>
  <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(app_url('/mfg/bom_view.php?id=' . $b['id'])) ?>">View</a></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('list-tree', 'No bills of materials', 'Create a BOM for each style you manufacture.'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
