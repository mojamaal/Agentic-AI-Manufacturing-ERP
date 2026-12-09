<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$moId = input_int($_GET, 'mo_id'); $st = input($_GET, 'status');
if (is_post() && can('cutting.manage')) {
    verify_csrf();
    try { $cid = cutting_create(input_int($_POST, 'mo_id'), input($_POST, 'table'), input($_POST, 'marker'), input($_POST, 'notes')); flash('success', 'Cutting order created.'); redirect('/mfg/cutting_view.php?id=' . $cid); }
    catch (RuntimeException $e) { flash('error', $e->getMessage()); redirect('/mfg/cutting.php'); }
}
$w = '1=1'; $par = [];
if ($moId) { $w .= ' AND co.mo_id = :m'; $par[':m'] = $moId; }
if (in_array($st, ['open', 'fabric_issued', 'cut', 'transferred'], true)) { $w .= ' AND co.status = :s'; $par[':s'] = $st; }
$rows = mfg_fetch("SELECT co.*, mo.mo_no, p.name AS style, (SELECT COALESCE(SUM(qty_cut),0) FROM cutting_sizes WHERE cutting_id = co.id) AS cut_qty, (SELECT COALESCE(SUM(qty_required),0) FROM cutting_sizes WHERE cutting_id = co.id) AS req_qty
    FROM cutting_orders co JOIN manufacturing_orders mo ON mo.id = co.mo_id JOIN products p ON p.id = mo.product_id WHERE $w ORDER BY FIELD(co.status,'open','fabric_issued','cut','transferred'), co.id DESC LIMIT 100", $par);
$cc = []; foreach (db()->query('SELECT status, COUNT(*) n FROM cutting_orders GROUP BY status') as $r) $cc[$r['status']] = (int) $r['n'];
$waste = mfg_row("SELECT COALESCE(SUM(consumed_fabric),0) used, COALESCE(SUM(planned_fabric),0) plan FROM cutting_orders WHERE status IN ('cut','transferred') AND cut_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)");
$cutMos = mfg_fetch("SELECT mo.id, mo.mo_no, p.name FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id WHERE mo.status IN ('released','in_progress') ORDER BY mo.mo_no");
$pageTitle = 'Cutting';
require __DIR__ . '/../includes/header.php';
page_header('Fabric cutting', 'Issue fabric rolls to the cutting table, record size-wise output, measure fabric used against plan and hand bundles to sewing.', can('cutting.manage') ? '<button class="btn btn-primary" data-modal-open="#cutModal">' . icon('plus', 16) . ' New cutting order</button>' : '');
nav_production();
$var = (float) $waste['plan'] > 0 ? ((float) $waste['used'] - (float) $waste['plan']) / (float) $waste['plan'] * 100 : 0;
?>
<div class="grid grid-4 mb-4"><?= kpi('Waiting for fabric', (string) ($cc['open'] ?? 0), 'scroll', 'amber', 'Cutting orders to issue rolls to', '/mfg/cutting.php?status=open') ?><?= kpi('On the table', (string) ($cc['fabric_issued'] ?? 0), 'scissors', 'blue', 'Fabric issued, cut not recorded', '/mfg/cutting.php?status=fabric_issued') ?><?= kpi('To transfer to sewing', (string) ($cc['cut'] ?? 0), 'arrow-right', 'purple', 'Cut done, bundles at cutting', '/mfg/cutting.php?status=cut') ?>
<?= kpi('Fabric use (30 days)', ($var > 0 ? '+' : '') . round($var, 1) . '%', 'percent', $var > (float) setting('fabric_wastage_alert_pct', '3') ? 'red' : 'green', 'Actual vs planned consumption') ?></div>
<div class="card flush"><div style="padding:16px 16px 0"><div class="chip-group"><a class="chip <?= $st === '' ? 'active' : '' ?>" href="<?= e(query_with(['status' => null])) ?>">All</a><?php foreach (['open' => 'To issue', 'fabric_issued' => 'On the table', 'cut' => 'Cut', 'transferred' => 'At sewing'] as $k => $l): ?><a class="chip <?= $st === $k ? 'active' : '' ?>" href="<?= e(query_with(['status' => $k])) ?>"><?= $l ?></a><?php endforeach; ?></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Cutting order</th><th>Manufacturing order</th><th class="num">Pieces cut</th><th class="num">Planned fabric</th><th class="num">Fabric used</th><th>Variance</th><th>Date</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $c): $v = (float) $c['consumed_fabric'] - (float) $c['planned_fabric']; $vp = $c['planned_fabric'] > 0 ? $v / (float) $c['planned_fabric'] * 100 : 0; ?><tr><td class="strong"><a href="<?= e(app_url('/mfg/cutting_view.php?id=' . $c['id'])) ?>"><?= e($c['co_no']) ?></a><div class="cell-sub">Table <?= e($c['table_no'] ?: '—') ?></div></td><td><a class="link" href="<?= e(app_url('/mfg/order_view.php?id=' . $c['mo_id'])) ?>"><?= e($c['mo_no']) ?></a><div class="cell-sub"><?= e($c['style']) ?></div></td>
<td class="num"><?= number_format($c['cut_qty']) ?> <span class="text-muted">/ <?= number_format($c['req_qty']) ?></span></td><td class="num"><?= fmt_qty($c['planned_fabric']) ?> m</td><td class="num"><?= $c['consumed_fabric'] > 0 ? fmt_qty($c['consumed_fabric']) . ' m' : '—' ?></td>
<td><?= $c['consumed_fabric'] > 0 ? '<span class="badge badge-' . ($vp > (float) setting('fabric_wastage_alert_pct', '3') ? 'error' : ($vp > 0 ? 'warning' : 'success')) . '">' . ($v > 0 ? '+' : '') . fmt_qty($v) . ' m (' . round($vp, 1) . '%)</span>' : '—' ?></td><td class="text-secondary"><?= e(fmt_date($c['cut_date'] ?: $c['created_at'])) ?></td><td><?= status_badge($c['status']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('scissors', 'No cutting orders', 'Release a manufacturing order, then create its cutting order.'); ?></div></div>
<?php if (can('cutting.manage')): ?><div class="modal-overlay" id="cutModal" hidden><div class="modal sm"><form method="post"><?= csrf_field() ?><div class="modal-header"><h3>New cutting order</h3><button class="modal-close" type="button" data-modal-close>&times;</button></div><div style="padding:18px">
  <div class="form-group"><label>Manufacturing order</label><select class="form-control" name="mo_id" required><?php foreach ($cutMos as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $moId === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['mo_no'] . ' · ' . $m['name']) ?></option><?php endforeach; ?></select></div>
  <div class="form-row"><div class="form-group"><label>Cutting table</label><input class="form-control" name="table" placeholder="T-1"></div><div class="form-group"><label>Marker ref.</label><input class="form-control" name="marker"></div></div>
  <div class="form-group mb-0"><label>Notes</label><input class="form-control" name="notes"></div></div><div class="modal-footer"><button class="btn btn-secondary" type="button" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Create</button></div></form></div></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
