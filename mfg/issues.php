<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$kind = input($_GET, 'kind'); $page = max(1, input_int($_GET, 'page', 1)); $perPage = 40;
$w = '1=1'; $par = [];
if (in_array($kind, ['issue', 'return'], true)) { $w .= ' AND h.kind = :k'; $par[':k'] = $kind; }
$total = (int) mfg_val("SELECT COUNT(*) FROM material_issues h WHERE $w", $par);
$rows = mfg_fetch("SELECT h.*, mo.mo_no, p.name AS style, u.full_name, (SELECT GROUP_CONCAT(CONCAT(m.name, ' ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM i.qty))) SEPARATOR ', ') FROM material_issue_items i JOIN products m ON m.id = i.material_id WHERE i.issue_id = h.id) AS items
    FROM material_issues h JOIN manufacturing_orders mo ON mo.id = h.mo_id JOIN products p ON p.id = mo.product_id LEFT JOIN users u ON u.id = h.created_by WHERE $w ORDER BY h.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $par);
$pageTitle = 'Material issues';
require __DIR__ . '/../includes/header.php';
page_header('Material issues', 'Every hand-over of materials from the stores to production, and every return — with who did it and what it cost.', can('materials.issue') ? '<a class="btn btn-primary" href="' . e(app_url('/mfg/issue.php')) . '">' . icon('plus', 16) . ' New issue</a>' : '');
nav_stores();
?>
<div class="card flush"><div style="padding:16px 16px 0"><div class="chip-group"><a class="chip <?= $kind === '' ? 'active' : '' ?>" href="<?= e(query_with(['kind' => null])) ?>">All</a><a class="chip <?= $kind === 'issue' ? 'active' : '' ?>" href="<?= e(query_with(['kind' => 'issue'])) ?>">Issues</a><a class="chip <?= $kind === 'return' ? 'active' : '' ?>" href="<?= e(query_with(['kind' => 'return'])) ?>">Returns</a></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>No.</th><th>Date</th><th>Order</th><th>Type</th><th>Materials</th><th>By</th><th class="num">Value</th></tr></thead><tbody>
<?php foreach ($rows as $h): ?><tr><td class="strong mono-sm"><?= e($h['issue_no']) ?></td><td class="nowrap"><?= e(fmt_date($h['issue_date'])) ?></td><td><a class="link" href="<?= e(app_url('/mfg/order_view.php?id=' . $h['mo_id'] . '&tab=materials')) ?>"><?= e($h['mo_no']) ?></a><div class="cell-sub"><?= e($h['style']) ?></div></td><td><?= $h['kind'] === 'issue' ? '<span class="badge badge-orange">Issued</span>' : '<span class="badge badge-info">Returned</span>' ?></td>
<td class="text-secondary" style="max-width:420px"><?= e(mb_strimwidth((string) $h['items'], 0, 140, '…')) ?></td><td class="text-secondary"><?= e($h['full_name']) ?></td><td class="num"><?= can('products.view_cost') ? format_money($h['total_cost']) : '—' ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('arrow-right-from-line', 'No issues yet'); ?></div><?php render_pagination($page, $perPage, $total); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
