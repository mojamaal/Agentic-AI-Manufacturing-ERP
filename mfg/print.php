<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/print.php';
require_permission('mfg.view');

$id = input_int($_GET, 'id'); $mo = $id ? mo_get($id) : null;
if (!$mo) { http_response_code(404); exit('Not found'); }
$lines = mo_lines_full($id); $mats = mo_material_status($id);
if ($mo['status'] === 'draft') { $mats = []; foreach (bom_explode((int) $mo['bom_id'], mfg_fetch('SELECT product_id, qty FROM mo_lines WHERE mo_id = :m', [':m' => $id])) as $mid => $r) $mats[] = ['code' => $r['material']['code'], 'name' => $r['material']['name'], 'base_unit' => $r['material']['base_unit'], 'qty_required' => $r['qty']]; }
$cells = []; $sizes = [];
foreach ($lines as $l) { $cells[$l['colour']][$l['size']] = (int) $l['qty']; $sizes[$l['size']] = true; }
$sizes = array_keys($sizes); usort($sizes, fn($a, $b) => size_rank((string) $a) <=> size_rank((string) $b));
doc_start('Job card', $mo['mo_no'], 'Production Job Card', ['Status' => mo_status_options()[$mo['status']], 'Due' => fmt_date($mo['due_date'])], '/mfg/order_view.php?id=' . $id);
?>
<div class="doc-meta"><div class="box"><h4>Style</h4><strong><?= e($mo['style_name']) ?></strong> (<?= e($mo['style_code']) ?>)<br>BOM <?= e($mo['bom_no']) ?> v<?= (int) $mo['bom_version'] ?><br>Total <strong><?= number_format($mo['qty_planned']) ?> pcs</strong></div>
  <div class="box"><h4>Customer / schedule</h4><strong><?= e($mo['customer'] ?: 'Make for stock') ?></strong><?= $mo['so_no'] ? ' · ' . e($mo['so_no']) : '' ?><br>Line: <strong><?= e($mo['line_name'] ?: 'Not assigned') ?></strong><br>Start <?= e(fmt_date($mo['start_date'])) ?> · Due <strong><?= e(fmt_date($mo['due_date'])) ?></strong></div></div>
<h4 style="margin:6px 0">Quantities (size × colour)</h4>
<table class="doc-table"><thead><tr><th>Colour</th><?php foreach ($sizes as $s) echo '<th class="r">' . e((string) $s) . '</th>'; ?><th class="r">Total</th></tr></thead><tbody>
<?php foreach ($cells as $c => $row): ?><tr><td><strong><?= e((string) $c) ?></strong></td><?php foreach ($sizes as $s) echo '<td class="r">' . (isset($row[$s]) ? number_format($row[$s]) : '–') . '</td>'; ?><td class="r"><strong><?= number_format(array_sum($row)) ?></strong></td></tr><?php endforeach; ?></tbody></table>
<h4 style="margin:14px 0 6px">Material requirement</h4>
<table class="doc-table compact"><thead><tr><th>Material</th><th class="r">Required</th><th class="r">Issued</th><th>Issued by / date</th></tr></thead><tbody><?php foreach ($mats as $m): ?><tr><td><?= e($m['name']) ?> <span style="color:#8A93A1"><?= e($m['code']) ?></span></td><td class="r"><?= fmt_qty($m['qty_required']) ?> <?= e($m['base_unit']) ?></td><td class="r"><?= isset($m['net_issued']) ? fmt_qty($m['net_issued']) : '' ?></td><td></td></tr><?php endforeach; ?></tbody></table>
<h4 style="margin:14px 0 6px">Departmental sign-off</h4>
<table class="doc-table compact"><thead><tr><th>Stage</th><th>Date</th><th class="r">Qty</th><th>Signed</th></tr></thead><tbody><?php foreach (['Fabric issued to cutting', 'Cutting completed', 'Sewing completed', 'Finishing completed', 'Final QC passed', 'Packed', 'Received into finished goods'] as $st): ?><tr><td><?= $st ?></td><td>&nbsp;</td><td></td><td></td></tr><?php endforeach; ?></tbody></table>
<?php if ($mo['notes']): ?><p style="font-size:12px"><strong>Notes:</strong> <?= e($mo['notes']) ?></p><?php endif; ?>
<?php doc_end(); ?>
