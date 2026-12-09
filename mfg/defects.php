<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('qc.approve');

if (is_post()) {
    verify_csrf();
    try {
        $a = input($_POST, 'action');
        if ($a === 'add') { $n = input($_POST, 'name'); if ($n === '') throw new RuntimeException('Enter the defect name.'); db()->prepare('INSERT INTO defect_types (name, stage) VALUES (?,?)')->execute([$n, input($_POST, 'stage', 'all')]); log_activity('defect_type_add', "Defect type '$n' added", 'defect_type'); flash('success', 'Defect type added.'); }
        if ($a === 'toggle') { db()->prepare('UPDATE defect_types SET is_active = 1 - is_active WHERE id = ?')->execute([input_int($_POST, 'id')]); flash('success', 'Updated.'); }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('/mfg/defects.php');
}
$rows = mfg_fetch('SELECT t.*, (SELECT COALESCE(SUM(qty),0) FROM inspection_defects WHERE defect_type_id = t.id) AS used FROM defect_types t ORDER BY t.stage, t.name');
$pageTitle = 'Defect types';
require __DIR__ . '/../includes/header.php';
page_header('Defect types', 'The list inspectors choose from when a piece fails. Keep it short and consistent so defect reports are meaningful.', '<a class="btn btn-secondary" href="' . e(app_url('/mfg/quality.php')) . '">← Quality control</a>');
nav_production();
?>
<div class="layout-2-1"><div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Defect</th><th>Stage</th><th class="num">Times recorded</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr class="<?= $r['is_active'] ? '' : 'row-muted' ?>"><td class="strong"><?= e($r['name']) ?></td><td><?= e(ucfirst($r['stage'])) ?></td><td class="num"><?= fmt_qty($r['used']) ?></td><td><?= $r['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-neutral">Hidden</span>' ?></td><td class="actions"><?= action_btn('toggle', $r['is_active'] ? 'Hide' : 'Show', 'btn btn-ghost btn-sm', ['id' => $r['id']]) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<div class="card"><h3>Add a defect type</h3><form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="action" value="add"><div class="form-group"><label>Name</label><input class="form-control" name="name" required></div><div class="form-group"><label>Applies to</label><select class="form-control" name="stage"><?php foreach (['all' => 'All stages', 'material' => 'Raw material', 'cutting' => 'Cutting', 'inline' => 'Inline', 'final' => 'Final'] as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div><button class="btn btn-primary" type="submit">Add</button></form></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
