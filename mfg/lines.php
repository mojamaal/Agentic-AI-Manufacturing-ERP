<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');

if (is_post() && can('planning.manage')) {
    verify_csrf();
    try {
        $code = strtoupper(input($_POST, 'code')); if ($code === '' || input($_POST, 'name') === '') throw new RuntimeException('Enter a code and name.');
        $exists = mfg_val('SELECT id FROM production_lines WHERE code = :c', [':c' => $code]);
        $f = [':c' => $code, ':n' => input($_POST, 'name'), ':k' => input($_POST, 'kind', 'sewing'), ':t' => input_int($_POST, 'daily_target'), ':w' => input_int($_POST, 'workers'), ':h' => input_float($_POST, 'hours', 8)];
        if ($exists) db()->prepare('UPDATE production_lines SET name=:n, kind=:k, daily_target=:t, workers_planned=:w, working_hours=:h WHERE code=:c')->execute($f);
        else db()->prepare('INSERT INTO production_lines (code, name, kind, daily_target, workers_planned, working_hours) VALUES (:c,:n,:k,:t,:w,:h)')->execute($f);
        log_activity('line_save', "Production line $code saved · target " . $f[':t'] . '/day · ' . $f[':w'] . ' workers', 'production_line');
        flash('success', 'Production line saved.');
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/mfg/lines.php');
}
$from = date('Y-m-d', strtotime('-29 days')); $perf = []; foreach (line_performance($from, app_today()) as $r) $perf[$r['id']] = $r;
$lines = mfg_fetch("SELECT pl.*, (SELECT COUNT(*) FROM employees e WHERE e.line_id = pl.id AND e.status = 'active') AS staff, (SELECT COUNT(*) FROM machines m WHERE m.line_id = pl.id AND m.status <> 'retired') AS machines, (SELECT COUNT(*) FROM machines m WHERE m.line_id = pl.id AND m.status IN ('breakdown','under_maintenance')) AS down FROM production_lines pl ORDER BY pl.kind, pl.code");
$pageTitle = 'Production lines';
require __DIR__ . '/../includes/header.php';
page_header('Production lines', 'The factory floor: sewing lines, the cutting section and finishing — with their staff, machines and 30-day performance.', can('planning.manage') ? '<button class="btn btn-primary" data-modal-open="#lineModal">' . icon('plus', 16) . ' Add / edit line</button>' : '');
nav_planning();
?>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Line</th><th>Type</th><th class="num">Daily target</th><th class="num">Staff on roll</th><th class="num">Machines</th><th>30-day efficiency</th><th class="num">Output (30d)</th></tr></thead><tbody>
<?php foreach ($lines as $l): $p = $perf[$l['id']] ?? null; $a = $p && $p['target'] > 0 ? round($p['output'] / $p['target'] * 100) : null; ?><tr><td class="strong"><?= e($l['code']) ?><div class="cell-sub"><?= e($l['name']) ?></div></td><td><?= e(ucfirst($l['kind'])) ?></td><td class="num"><?= $l['daily_target'] ? number_format($l['daily_target']) : '—' ?></td><td class="num"><?= (int) $l['staff'] ?> <span class="text-muted">/ <?= (int) $l['workers_planned'] ?> planned</span></td><td class="num"><?= (int) $l['machines'] ?><?= $l['down'] ? ' <span class="badge badge-error">' . (int) $l['down'] . ' down</span>' : '' ?></td>
<td style="width:200px"><?= $a === null ? '<span class="text-muted">—</span>' : pbar($a, $a >= 90 ? 'good' : ($a >= 70 ? 'warn' : 'bad'), $a . '%') ?></td><td class="num"><?= $p ? number_format($p['output']) : '—' ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php if (can('planning.manage')): ?><div class="modal-overlay" id="lineModal" hidden><div class="modal sm"><form method="post"><?= csrf_field() ?><div class="modal-header"><h3>Production line</h3><button class="modal-close" type="button" data-modal-close>&times;</button></div><div style="padding:18px">
<div class="form-row"><div class="form-group"><label>Code</label><input class="form-control" name="code" placeholder="LINE-06" required></div><div class="form-group"><label>Type</label><select class="form-control" name="kind"><option>sewing</option><option>cutting</option><option>finishing</option></select></div></div>
<div class="form-group"><label>Name</label><input class="form-control" name="name" required></div><div class="form-row"><div class="form-group"><label>Daily target (pcs)</label><input class="form-control" type="number" name="daily_target" value="0"></div><div class="form-group"><label>Workers planned</label><input class="form-control" type="number" name="workers" value="0"></div><div class="form-group"><label>Hours / day</label><input class="form-control" type="number" step="0.5" name="hours" value="8"></div></div>
<p class="text-muted text-sm">Using an existing code updates that line. Targets are planning figures, not guaranteed capacity.</p></div><div class="modal-footer"><button class="btn btn-secondary" type="button" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit">Save</button></div></form></div></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
