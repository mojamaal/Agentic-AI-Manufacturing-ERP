<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('bom.manage');

$id = input_int($_GET, 'id'); $bom = $id ? mfg_row('SELECT * FROM boms WHERE id = :id', [':id' => $id]) : null;
if ($id && !$bom) redirect('/mfg/boms.php');
if ($bom && $bom['status'] === 'archived') { flash('error', 'Archived BOMs cannot be edited. Open the active version.'); redirect('/mfg/bom_view.php?id=' . $id); }
$productId = input_int($_GET, 'product_id', (int) ($bom['product_id'] ?? 0));
$errors = []; $items = $bom ? bom_items_for($id) : [];

if (is_post()) {
    verify_csrf();
    $items = [];
    foreach ((array) ($_POST['m'] ?? []) as $i => $mid) $items[] = ['material_id' => (int) $mid, 'qty_per_unit' => $_POST['q'][$i] ?? 0, 'wastage_pct' => $_POST['w'][$i] ?? 0, 'size' => $_POST['s'][$i] ?? '', 'colour' => $_POST['c'][$i] ?? ''];
    $d = ['product_id' => input_int($_POST, 'product_id'), 'name' => input($_POST, 'name'), 'sam_minutes' => input_float($_POST, 'sam_minutes'), 'std_labour' => input_float($_POST, 'std_labour'), 'std_overhead' => input_float($_POST, 'std_overhead'), 'notes' => input($_POST, 'notes')];
    try {
        $newId = bom_save($id ?: null, $d, $items);
        if (input($_POST, 'submit') === 'approve' && can('bom.approve')) { bom_activate($newId); flash('success', 'BOM saved and approved — it is now the active recipe for this style.'); }
        else flash('success', 'BOM saved' . (($bom['status'] ?? '') === 'active' && $newId !== $id ? ' as a new version (the running version is unchanged until you approve this one).' : '.'));
        redirect('/mfg/bom_view.php?id=' . $newId);
    } catch (RuntimeException $e) { $errors[] = $e->getMessage(); $productId = $d['product_id']; $bom = array_merge($bom ?? [], $d); }
}
$styles = db()->query("SELECT id, code, name FROM products WHERE item_type IN ('style','finished') AND parent_id IS NULL AND is_active = 1 ORDER BY name")->fetchAll();
$materials = db()->query("SELECT id, code, name, base_unit, material_group, avg_cost FROM products WHERE item_type = 'material' AND is_active = 1 ORDER BY material_group, name")->fetchAll();
$style = $productId ? mfg_row('SELECT * FROM products WHERE id = :id', [':id' => $productId]) : null;
$sizes = $style ? array_values(array_filter(array_map('trim', explode(',', (string) $style['sizes_offered'])))) : [];
$colours = $style ? array_values(array_filter(array_map('trim', explode(',', (string) $style['colours_offered'])))) : [];
$editing = (bool) ($bom && isset($bom['id']));
$pageTitle = $editing ? 'Edit ' . $bom['bom_no'] : 'New BOM';
require __DIR__ . '/../includes/header.php';
page_header($pageTitle, 'List every material needed to make ONE piece. Use the size / colour columns when consumption differs (e.g. larger sizes use more fabric; each colour uses its own fabric and thread).',
    '<a class="btn btn-secondary" href="' . e(app_url($editing ? '/mfg/bom_view.php?id=' . $id : '/mfg/boms.php')) . '">Cancel</a>', [['Bills of materials', '/mfg/boms.php'], [$editing ? $bom['bom_no'] : 'New', null]]);
foreach ($errors as $err): ?><div class="alert alert-error"><?= icon('alert-circle', 18) ?><span><?= e($err) ?></span></div><?php endforeach; ?>
<?php if ($editing && $bom['status'] === 'active' && (int) mfg_val('SELECT COUNT(*) FROM manufacturing_orders WHERE bom_id = :b', [':b' => $id])): ?><div class="callout info mb-4"><?= icon('info', 16) ?> This BOM is already used by manufacturing orders, so saving creates a <strong>new version</strong>. Running orders keep their frozen requirement; every change is written to the audit log.</div><?php endif; ?>
<?php if (!$editing && !$productId): ?>
<form method="get" class="card"><div class="form-group mb-0"><label>Which style is this BOM for?</label><select class="form-control" name="product_id" onchange="this.form.submit()"><option value="">Select style…</option><?php foreach ($styles as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['code'] . ' · ' . $s['name']) ?></option><?php endforeach; ?></select></div></form>
<?php else: ?>
<form method="post" id="bomForm"><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= $productId ?>">
  <div class="card mb-4"><div class="form-row"><div class="form-group" style="flex:2"><label>Style</label><input class="form-control" value="<?= e(($style['code'] ?? '') . ' · ' . ($style['name'] ?? '')) ?>" readonly></div>
    <div class="form-group" style="flex:2"><label>BOM name</label><input class="form-control" name="name" value="<?= e($bom['name'] ?? '') ?>" placeholder="e.g. Standard production BOM"></div></div>
    <div class="form-row"><div class="form-group"><label>SAM (minutes / piece) <span class="label-opt">standard allowed minutes</span></label><input class="form-control num-input" type="number" step="0.01" min="0" name="sam_minutes" value="<?= e($bom['sam_minutes'] ?? 0) ?>"></div>
      <div class="form-group"><label>Standard labour cost / piece</label><input class="form-control num-input" type="number" step="0.01" min="0" name="std_labour" value="<?= e($bom['std_labour'] ?? 0) ?>"></div>
      <div class="form-group"><label>Standard overhead / piece</label><input class="form-control num-input" type="number" step="0.01" min="0" name="std_overhead" value="<?= e($bom['std_overhead'] ?? 0) ?>"></div></div>
    <div class="form-group mb-0"><label>Notes</label><input class="form-control" name="notes" value="<?= e($bom['notes'] ?? '') ?>" maxlength="255"></div></div>
  <div class="card flush mb-4"><div class="card-head" style="padding:16px 16px 0"><div><h3>Materials per piece</h3><div class="sub">Quantity is per ONE finished piece. Wastage % adds an allowance on top.</div></div></div>
    <div class="table-wrap"><table class="data-table editor-table"><thead><tr><th>Material</th><th style="width:130px">Qty / piece</th><th style="width:100px">Wastage %</th><th style="width:130px">Applies to size</th><th style="width:140px">Applies to colour</th><th class="num" style="width:110px">Cost / pc</th><th style="width:44px"></th></tr></thead><tbody id="rows"></tbody>
    <tfoot><tr><td colspan="5" class="strong">Material cost per piece (all-size lines at current average cost)</td><td class="num strong" id="sumCost">—</td><td></td></tr></tfoot></table></div>
    <div style="padding:12px 16px 16px"><button type="button" class="btn-add-row" id="addRow"><?= icon('plus', 14) ?> Add material</button></div></div>
  <div class="action-bar"><span class="text-muted text-sm">A BOM must be approved before manufacturing orders can use it.</span><div class="flex gap-2"><button class="btn btn-secondary" type="submit" name="submit" value="save" data-no-busy>Save</button><?php if (can('bom.approve')): ?><button class="btn btn-primary btn-lg" type="submit" name="submit" value="approve" data-no-busy><?= icon('check', 16) ?> Save &amp; approve</button><?php endif; ?></div></div>
</form>
<script>
(function () {
  const mats = <?= js_json($materials) ?>, sizes = <?= js_json($sizes) ?>, colours = <?= js_json($colours) ?>, rows = <?= js_json(array_map(fn($i) => ['m' => (int) $i['material_id'], 'q' => (float) $i['qty_per_unit'], 'w' => (float) $i['wastage_pct'], 's' => $i['size'], 'c' => $i['colour']], $items)) ?>;
  const body = document.getElementById('rows'), esc = CalitradeUI.esc, byId = Object.fromEntries(mats.map(m => [m.id, m]));
  const opts = (list, cur, all) => '<option value="">' + all + '</option>' + list.map(v => '<option' + (v === cur ? ' selected' : '') + '>' + esc(v) + '</option>').join('');
  function add(r) {
    r = r || { m: 0, q: '', w: 0, s: '', c: '' };
    const tr = document.createElement('tr');
    let g = '', mo = '<option value="">Choose material…</option>';
    mats.forEach(m => { if (m.material_group !== g) { if (g) mo += '</optgroup>'; g = m.material_group; mo += '<optgroup label="' + esc(g || 'other') + '">'; } mo += '<option value="' + m.id + '"' + (m.id == r.m ? ' selected' : '') + '>' + esc(m.name) + ' (' + esc(m.base_unit) + ')</option>'; });
    tr.innerHTML = '<td><select class="form-control" name="m[]">' + mo + '</optgroup></select></td><td><input class="form-control num-input" type="number" step="0.0001" min="0" name="q[]" value="' + (r.q || '') + '"></td><td><input class="form-control num-input" type="number" step="0.1" min="0" max="50" name="w[]" value="' + (r.w || 0) + '"></td>'
      + '<td><select class="form-control" name="s[]">' + opts(sizes, r.s, 'All sizes') + '</select></td><td><select class="form-control" name="c[]">' + opts(colours, r.c, 'All colours') + '</select></td><td class="num text-secondary cost">—</td><td><button type="button" class="btn btn-ghost btn-sm" aria-label="Remove">&times;</button></td>';
    body.appendChild(tr); calc();
  }
  function calc() {
    let sum = 0;
    body.querySelectorAll('tr').forEach(tr => {
      const m = byId[tr.querySelector('[name="m[]"]').value], q = parseFloat(tr.querySelector('[name="q[]"]').value) || 0, w = parseFloat(tr.querySelector('[name="w[]"]').value) || 0;
      const c = m ? q * (1 + w / 100) * m.avg_cost : 0; tr.querySelector('.cost').textContent = m ? CalitradeUI.money(c) : '—';
      if (!tr.querySelector('[name="s[]"]').value && !tr.querySelector('[name="c[]"]').value) sum += c;
    });
    document.getElementById('sumCost').textContent = CalitradeUI.money(sum);
  }
  body.addEventListener('input', calc); body.addEventListener('change', calc);
  body.addEventListener('click', e => { if (e.target.closest('button')) { e.target.closest('tr').remove(); calc(); } });
  document.getElementById('addRow').addEventListener('click', () => add());
  (rows.length ? rows : [null]).forEach(r => add(r || undefined));
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
