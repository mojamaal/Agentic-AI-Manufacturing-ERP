<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$pdo = db();
$status = input($_GET, 'status'); $filter = input($_GET, 'filter'); $q = input($_GET, 'q');
$page = max(1, input_int($_GET, 'page', 1)); $perPage = 30;
$where = '1=1'; $params = [];
if ($status === 'open') $where .= " AND mo.status IN ('released','in_progress')";
elseif ($status !== '' && isset(mo_status_options()[$status])) { $where .= ' AND mo.status = :st'; $params[':st'] = $status; }
if ($filter === 'late') $where .= " AND mo.status IN ('released','in_progress') AND mo.due_date < CURDATE()";
if ($q !== '') { $where .= ' AND (mo.mo_no LIKE :q1 OR p.name LIKE :q2 OR c.business_name LIKE :q3 OR so.so_no LIKE :q4)'; $params += [':q1' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%", ':q4' => "%$q%"]; }
$from = "FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id LEFT JOIN customers c ON c.id = mo.customer_id LEFT JOIN sales_orders so ON so.id = mo.so_id LEFT JOIN production_lines pl ON pl.id = mo.line_id WHERE $where";
$cnt = $pdo->prepare("SELECT COUNT(*) $from"); $cnt->execute($params); $total = (int) $cnt->fetchColumn();
$st = $pdo->prepare("SELECT mo.*, p.name AS style, p.code AS style_code, c.business_name AS customer, so.so_no, pl.code AS line_code, (SELECT COALESCE(SUM(qty_fg),0) FROM mo_lines WHERE mo_id = mo.id) AS fg, (SELECT COALESCE(SUM(qty_cut),0) FROM mo_lines WHERE mo_id = mo.id) AS cut
    $from ORDER BY FIELD(mo.status,'in_progress','released','draft','completed','closed','cancelled'), mo.due_date IS NULL, mo.due_date, mo.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$st->execute($params); $rows = $st->fetchAll();
$counts = []; foreach ($pdo->query('SELECT status, COUNT(*) n FROM manufacturing_orders GROUP BY status') as $r) $counts[$r['status']] = (int) $r['n'];
$late = (int) $pdo->query("SELECT COUNT(*) FROM manufacturing_orders WHERE status IN ('released','in_progress') AND due_date < CURDATE()")->fetchColumn();
$wipQty = (int) $pdo->query("SELECT COALESCE(SUM(ml.qty_cut - ml.qty_fg - ml.qty_rejected),0) FROM mo_lines ml JOIN manufacturing_orders mo ON mo.id = ml.mo_id WHERE mo.status IN ('released','in_progress')")->fetchColumn();
$unplanned = count(array_filter(db()->query("SELECT so.id FROM sales_orders so WHERE so.status IN ('confirmed','partially_fulfilled')")->fetchAll(), fn($r) => so_uncovered_by_style((int) $r['id'])));

$pageTitle = 'Manufacturing orders';
require __DIR__ . '/../includes/header.php';
page_header('Manufacturing orders', 'The factory\'s work instructions. Each order links a customer order to materials, production, quality and cost.',
    can('mo.create') ? '<a class="btn btn-primary" href="' . e(app_url('/mfg/order_form.php')) . '">' . icon('plus', 16) . ' New manufacturing order</a>' : '');
nav_production();
?>
<div class="grid grid-4 mb-4">
  <?= kpi('To release', (string) ($counts['draft'] ?? 0), 'file-clock', ($counts['draft'] ?? 0) ? 'amber' : 'gray', 'Draft orders waiting for the planner', '/mfg/orders.php?status=draft') ?>
  <?= kpi('In production', (string) (($counts['released'] ?? 0) + ($counts['in_progress'] ?? 0)), 'factory', 'blue', number_format($wipQty) . ' pcs work-in-progress', '/mfg/orders.php?status=open') ?>
  <?= kpi('Past due date', (string) $late, 'alarm-clock', $late ? 'red' : 'gray', 'Released orders running late', '/mfg/orders.php?filter=late') ?>
  <?= kpi('Customer orders to plan', (string) $unplanned, 'clipboard-check', $unplanned ? 'amber' : 'gray', 'Confirmed, no manufacturing order yet', '/sales/orders.php?status=confirmed') ?>
</div>
<div class="card flush">
  <div style="padding:16px 16px 0;"><div class="filter-bar"><div class="chip-group">
    <a class="chip <?= $status === '' && $filter === '' ? 'active' : '' ?>" href="<?= e(query_with(['status' => null, 'filter' => null, 'page' => null])) ?>">All</a>
    <a class="chip <?= $status === 'open' ? 'active' : '' ?>" href="<?= e(query_with(['status' => 'open', 'filter' => null, 'page' => null])) ?>">Open</a>
    <?php foreach (['draft', 'released', 'in_progress', 'completed', 'closed', 'cancelled'] as $k): ?><a class="chip <?= $status === $k ? 'active' : '' ?>" href="<?= e(query_with(['status' => $k, 'filter' => null, 'page' => null])) ?>"><?= e(mo_status_options()[$k]) ?> <span class="chip-count"><?= $counts[$k] ?? 0 ?></span></a><?php endforeach; ?></div></div>
    <form method="get" class="filter-bar"><?php if ($status) echo '<input type="hidden" name="status" value="' . e($status) . '">'; ?><div class="search-input"><?= icon('search', 15) ?><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Order no., style, customer or sales order"></div></form></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Order</th><th>Style / customer</th><th class="num">Qty</th><th style="width:190px;">Progress (finished goods)</th><th>Line</th><th>Due</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $m): $done = in_array($m['status'], ['completed', 'closed', 'cancelled'], true); ?>
    <tr><td class="strong"><a href="<?= e(app_url('/mfg/order_view.php?id=' . $m['id'])) ?>"><?= e($m['mo_no']) ?></a> <?= priority_badge($m['priority']) ?><div class="cell-sub"><?= $m['so_no'] ? e($m['so_no']) : 'No sales order' ?></div></td>
      <td><div class="strong"><?= e($m['style']) ?></div><div class="cell-sub"><?= e($m['customer'] ?: 'Make for stock') ?></div></td>
      <td class="num strong"><?= number_format($m['qty_planned']) ?></td>
      <td><?= qty_progress((int) $m['fg'], (int) $m['qty_planned'], 'pcs') ?><?php if (!$done && $m['cut']): ?><div class="cell-sub">Cut <?= number_format($m['cut']) ?></div><?php endif; ?></td>
      <td class="text-secondary"><?= e($m['line_code'] ?: '—') ?></td><td><?= due_chip($m['due_date'], $done) ?></td><td><?= status_badge($m['status']) ?></td>
      <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(app_url('/mfg/order_view.php?id=' . $m['id'])) ?>">Open</a></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php if (!$rows) echo empty_state('clipboard-list', 'No manufacturing orders', 'Create one from a confirmed customer order, or for stock.'); ?></div><?php render_pagination($page, $perPage, $total); ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
