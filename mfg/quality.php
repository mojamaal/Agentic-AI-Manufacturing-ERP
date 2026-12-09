<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

$period = resolve_report_period('last_30');
$stage = input($_GET, 'stage'); $status = input($_GET, 'status');
$sum = quality_summary($period['from'], $period['to']);
$w = 'i.insp_date BETWEEN :f AND :t'; $par = [':f' => $period['from'], ':t' => $period['to']];
if (isset(qc_stages()[$stage])) { $w .= ' AND i.stage = :s'; $par[':s'] = $stage; }
if (in_array($status, ['submitted', 'approved'], true)) { $w .= ' AND i.status = :st'; $par[':st'] = $status; }
$rows = mfg_fetch("SELECT i.*, mo.mo_no, pl.code AS line, p.name AS style, m.name AS material, u.full_name FROM inspections i LEFT JOIN manufacturing_orders mo ON mo.id = i.mo_id LEFT JOIN products p ON p.id = mo.product_id LEFT JOIN production_lines pl ON pl.id = i.line_id LEFT JOIN products m ON m.id = i.material_id LEFT JOIN users u ON u.id = i.inspector_id
    WHERE $w ORDER BY i.status = 'submitted' DESC, i.id DESC LIMIT 100", $par);
$pending = (int) mfg_val("SELECT COUNT(*) FROM inspections WHERE status = 'submitted'");
$rework = (int) mfg_val("SELECT COALESCE(SUM(qty_rework - qty_reworked),0) FROM inspections WHERE status = 'approved' AND stage IN ('inline','final')");
$pageTitle = 'Quality control';
require __DIR__ . '/../includes/header.php';
page_header('Quality control', 'Inspect at four stages — incoming fabric, cutting, inline sewing and final — record defects and decide: pass, rework or reject.',
    (can('qc.inspect') ? '<a class="btn btn-primary" href="' . e(app_url('/mfg/inspection_form.php')) . '">' . icon('plus', 16) . ' New inspection</a>' : '') . (can('qc.approve') ? '<a class="btn btn-secondary" href="' . e(app_url('/mfg/defects.php')) . '">' . icon('list', 15) . ' Defect types</a>' : ''));
nav_production();
render_period_filter($period, ['stage' => $stage, 'status' => $status]);
?>
<div class="grid grid-5 mb-4 mt-4"><?= kpi('Inspected', number_format($sum['insp']), 'search-check', 'blue', 'Pieces in period') ?><?= kpi('Pass rate', $sum['pass_rate'] . '%', 'badge-check', $sum['pass_rate'] >= 95 ? 'green' : 'amber', number_format($sum['pass']) . ' passed') ?><?= kpi('Failed', number_format($sum['fail']), 'x-circle', $sum['fail'] ? 'red' : 'gray', number_format($sum['rework']) . ' rework · ' . number_format($sum['reject']) . ' rejected') ?>
  <?= kpi('Rework pending', number_format($rework), 'rotate-ccw', $rework ? 'amber' : 'green', 'Failed pieces awaiting repair') ?><?= kpi('Awaiting approval', (string) $pending, 'clock', $pending ? 'amber' : 'green', 'Inspections to approve', '/mfg/quality.php?status=submitted') ?></div>
<div class="grid grid-3 mb-4">
  <div class="card"><div class="card-head"><h3>Top defects</h3></div><?php $mx = max(1, ...array_map(fn($d) => (float) $d['q'], $sum['defects'] ?: [['q' => 1]])); foreach (array_slice($sum['defects'], 0, 7) as $d): ?><div class="hbar-row"><span class="strong" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($d['name']) ?></span><span class="hbar-track"><span class="hbar-fill" style="display:block;width:<?= round($d['q'] / $mx * 100) ?>%"></span></span><span class="hbar-val"><?= fmt_qty($d['q']) ?></span></div><?php endforeach; if (!$sum['defects']) echo '<div class="text-muted text-sm">No defects in this period.</div>'; ?></div>
  <div class="card"><div class="card-head"><h3>Defect rate by line (inline)</h3></div><?php foreach ($sum['by_line'] as $l): $r = $l['insp'] > 0 ? $l['fail'] / $l['insp'] * 100 : 0; ?><div class="hbar-row"><span class="strong"><?= e($l['code']) ?></span><span class="hbar-track"><span class="hbar-fill" style="display:block;width:<?= min(100, round($r * 6)) ?>%;background:<?= $r > 5 ? 'var(--error)' : 'var(--primary)' ?>"></span></span><span class="hbar-val"><?= round($r, 1) ?>%</span></div><?php endforeach; if (!$sum['by_line']) echo '<div class="text-muted text-sm">No inline inspections.</div>'; ?></div>
  <div class="card"><div class="card-head"><h3>Defect rate by order</h3></div><?php foreach ($sum['by_mo'] as $l): $r = $l['insp'] > 0 ? $l['fail'] / $l['insp'] * 100 : 0; ?><div class="hbar-row"><a class="strong" href="<?= e(app_url('/mfg/order_view.php?id=' . $l['id'] . '&tab=quality')) ?>"><?= e($l['mo_no']) ?></a><span class="hbar-track"><span class="hbar-fill" style="display:block;width:<?= min(100, round($r * 6)) ?>%"></span></span><span class="hbar-val"><?= round($r, 1) ?>%</span></div><?php endforeach; if (!$sum['by_mo']) echo '<div class="text-muted text-sm">—</div>'; ?></div></div>
<div class="card flush"><div style="padding:16px 16px 0"><div class="chip-group"><a class="chip <?= $stage === '' ? 'active' : '' ?>" href="<?= e(query_with(['stage' => null])) ?>">All stages</a><?php foreach (qc_stages() as $k => [$l]): ?><a class="chip <?= $stage === $k ? 'active' : '' ?>" href="<?= e(query_with(['stage' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?></div></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Inspection</th><th>Stage</th><th>Subject</th><th>Date</th><th class="num">Inspected</th><th class="num">Passed</th><th class="num">Failed</th><th>Result</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $i): ?><tr><td class="strong"><a href="<?= e(app_url('/mfg/inspection_view.php?id=' . $i['id'])) ?>"><?= e($i['insp_no']) ?></a><div class="cell-sub"><?= e($i['full_name']) ?></div></td><td><?= icon(qc_stages()[$i['stage']][1], 14) ?> <?= e(qc_stages()[$i['stage']][0]) ?></td>
<td><?= $i['mo_no'] ? '<a class="link" href="' . e(app_url('/mfg/order_view.php?id=' . $i['mo_id'])) . '">' . e($i['mo_no']) . '</a><div class="cell-sub">' . e($i['style']) . ($i['line'] ? ' · ' . e($i['line']) : '') . '</div>' : e($i['material'] ?: '—') ?></td><td class="nowrap"><?= e(fmt_date($i['insp_date'])) ?></td><td class="num"><?= fmt_qty($i['qty_inspected']) ?></td><td class="num"><?= fmt_qty($i['qty_passed']) ?></td><td class="num <?= $i['qty_failed'] > 0 ? 'text-error strong' : '' ?>"><?= fmt_qty($i['qty_failed']) ?></td><td><?= status_badge($i['result']) ?></td><td><?= status_badge($i['status']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows) echo empty_state('badge-check', 'No inspections in this period'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
