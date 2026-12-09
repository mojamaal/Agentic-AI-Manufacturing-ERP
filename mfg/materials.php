<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$grp = input($_GET, 'group'); $q = input($_GET, 'q'); $flt = input($_GET, 'filter');
$w = "p.item_type = 'material' AND p.is_active = 1"; $par = [];
if ($grp !== '') { $w .= ' AND p.material_group = :g'; $par[':g'] = $grp; }
if ($q !== '') { $w .= ' AND (p.name LIKE :q1 OR p.code LIKE :q2 OR p.colour LIKE :q3)'; $par += [':q1' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%"]; }
$mats = mfg_fetch("SELECT p.*, s.name AS supplier FROM products p LEFT JOIN suppliers s ON s.id = p.preferred_supplier_id WHERE $w ORDER BY p.material_group, p.name", $par);
$totalVal = 0.0; $low = 0; $rows = [];
foreach ($mats as $m) {
    $mid = (int) $m['id'];
    $on = material_on_hand($mid); $quar = (float) mfg_val('SELECT COALESCE(SUM(quarantine),0) FROM stock WHERE product_id = :p', [':p' => $mid]);
    $alloc = material_allocated($mid); $ord = material_on_order($mid); $free = $on - $alloc;
    $m += ['on' => $on, 'quar' => $quar, 'alloc' => $alloc, 'ord' => $ord, 'free' => $free, 'value' => ($on + $quar) * (float) $m['avg_cost']];
    $m['state'] = $free < 0 ? 'short' : ($on <= (float) $m['reorder_level'] ? 'low' : 'ok');
    $totalVal += $m['value']; if ($m['state'] !== 'ok') $low++;
    if ($flt === 'low' && $m['state'] === 'ok') continue;
    $rows[] = $m;
}
$groups = mfg_fetch("SELECT material_group g, COUNT(*) n FROM products WHERE item_type = 'material' AND is_active = 1 GROUP BY material_group ORDER BY g");
$fabricM = (float) mfg_val("SELECT COALESCE(SUM(s.on_hand),0) FROM stock s JOIN products p ON p.id = s.product_id WHERE p.material_group = 'fabric'");
$pageTitle = 'Raw materials';
require __DIR__ . '/../includes/header.php';
page_header('Raw materials', 'Everything the factory buys to make garments: what is in the stores, what is promised to open orders and what is on the way.',
    (can('purchase.create') ? '<a class="btn btn-secondary" href="' . e(app_url('/purchasing/order_form.php')) . '">' . icon('file-text', 15) . ' New purchase order</a>' : '') . (can('materials.issue') ? '<a class="btn btn-primary" href="' . e(app_url('/mfg/issue.php')) . '">' . icon('arrow-right-from-line', 15) . ' Issue to production</a>' : ''));
nav_stores();
?>
<div class="grid grid-4 mb-4"><?= kpi('Raw material value', format_money_short($totalVal), 'boxes', 'blue', 'At average cost', '/mfg/materials.php') ?><?= kpi('Needs attention', (string) $low, 'alert-triangle', $low ? 'amber' : 'green', 'Below reorder level or over-committed', '/mfg/materials.php?filter=low') ?>
  <?= kpi('Fabric in stores', number_format($fabricM) . ' m', 'scroll', 'purple', 'Across all fabric lines', '/mfg/rolls.php') ?><?= kpi('Open material plan', 'MRP', 'calculator', 'gray', 'See what to buy for open orders', '/mfg/mrp.php') ?></div>
<div class="card flush"><div style="padding:16px 16px 0"><div class="filter-bar"><div class="chip-group"><a class="chip <?= $grp === '' && $flt === '' ? 'active' : '' ?>" href="<?= e(query_with(['group' => null, 'filter' => null])) ?>">All</a><?php foreach ($groups as $g): ?><a class="chip <?= $grp === $g['g'] ? 'active' : '' ?>" href="<?= e(query_with(['group' => $g['g'], 'filter' => null])) ?>"><?= e(ucfirst((string) $g['g'])) ?> <span class="chip-count"><?= $g['n'] ?></span></a><?php endforeach; ?></div>
  <form method="get" class="flex gap-2"><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Search material or colour"></div></form></div></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Material</th><th class="num">In stores</th><th class="num">Quarantine</th><th class="num">Promised to orders</th><th class="num">Free</th><th class="num">On order</th><th class="num">Reorder at</th><th class="num">Value</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($rows as $m): ?><tr><td><a class="strong" href="<?= e(app_url('/catalog/product_view.php?id=' . $m['id'])) ?>"><?= e($m['name']) ?></a><div class="cell-sub"><span class="mono"><?= e($m['code']) ?></span> · <?= e($m['supplier'] ?: 'No preferred supplier') ?><?= $m['width_cm'] ? ' · ' . (float) $m['width_cm'] . ' cm' : '' ?></div></td>
    <td class="num strong"><?= fmt_qty($m['on']) ?> <span class="text-muted"><?= e($m['base_unit']) ?></span></td><td class="num <?= $m['quar'] > 0 ? 'text-warning' : 'text-muted' ?>"><?= $m['quar'] > 0 ? fmt_qty($m['quar']) : '—' ?></td><td class="num"><?= $m['alloc'] > 0 ? fmt_qty($m['alloc']) : '—' ?></td>
    <td class="num <?= $m['free'] < 0 ? 'text-error fw-700' : '' ?>"><?= fmt_qty($m['free']) ?></td><td class="num"><?= $m['ord'] > 0 ? fmt_qty($m['ord']) : '—' ?></td><td class="num text-secondary"><?= fmt_qty($m['reorder_level']) ?></td><td class="num"><?= can('products.view_cost') ? format_money_short($m['value']) : '—' ?></td>
    <td><?= $m['state'] === 'short' ? '<span class="badge badge-error">Over-committed</span>' : ($m['state'] === 'low' ? '<span class="badge badge-warning">Reorder</span>' : '<span class="badge badge-success">OK</span>') ?></td></tr><?php endforeach; ?></tbody></table>
  <?php if (!$rows) echo empty_state('boxes', 'No materials match', 'Add materials in Styles & products.'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
