<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mo.create');

$pdo = db();
$id = input_int($_GET, 'id'); $mo = null; $existing = [];
if ($id) {
    $mo = mo_get($id);
    if (!$mo || $mo['status'] !== 'draft') { flash('error', 'Only draft manufacturing orders can be edited.'); redirect('/mfg/orders.php'); }
    foreach (mfg_fetch('SELECT product_id, qty FROM mo_lines WHERE mo_id = :m', [':m' => $id]) as $l) $existing[$l['product_id']] = (int) $l['qty'];
}
$styleId = input_int($_GET, 'style', (int) ($mo['product_id'] ?? 0));
$soId = input_int($_GET, 'so_id', (int) ($mo['so_id'] ?? 0));
$errors = [];

if (is_post()) {
    verify_csrf();
    $lines = [];
    foreach ((array) ($_POST['qty'] ?? []) as $pidx => $q) if ((int) $q > 0) $lines[] = ['product_id' => (int) $pidx, 'qty' => (int) $q];
    $d = ['product_id' => input_int($_POST, 'style'), 'bom_id' => input_int($_POST, 'bom_id'), 'so_id' => input_int($_POST, 'so_id') ?: null, 'customer_id' => input_int($_POST, 'customer_id') ?: null,
        'priority' => input($_POST, 'priority', 'normal'), 'start_date' => input_date($_POST, 'start_date'), 'due_date' => input_date($_POST, 'due_date'), 'line_id' => input_int($_POST, 'line_id') ?: null,
        'rm_warehouse_id' => input_int($_POST, 'rm_warehouse_id') ?: null, 'fg_warehouse_id' => input_int($_POST, 'fg_warehouse_id') ?: null, 'notes' => input($_POST, 'notes')];
    try {
        $newId = mo_save($id ?: null, $d, $lines);
        if (input($_POST, 'submit') === 'release' && can('mo.release')) {
            $short = mo_release($newId);
            flash($short ? 'warning' : 'success', $short ? 'Released. Some materials are short: ' . implode('; ', $short) : 'Released to production. All materials are available.');
        } else flash('success', 'Draft saved. Review the material requirement, then release it.');
        redirect('/mfg/order_view.php?id=' . $newId);
    } catch (RuntimeException $e) { $errors[] = $e->getMessage(); $existing = []; foreach ($lines as $l) $existing[$l['product_id']] = $l['qty']; $styleId = $d['product_id']; }
}

$styles = $pdo->query("SELECT id, code, name FROM products WHERE item_type = 'style' AND is_active = 1 ORDER BY name")->fetchAll();
$skus = []; $boms = [];
if ($styleId) {
    $skus = mfg_fetch('SELECT id, code, size, colour FROM products WHERE parent_id = :p AND is_active = 1', [':p' => $styleId]);
    $boms = mfg_fetch("SELECT id, bom_no, version, name FROM boms WHERE product_id = :p AND status = 'active' ORDER BY version DESC", [':p' => $styleId]);
}
$cells = []; $idx = [];
foreach ($skus as $s) { $cells[$s['colour'] ?: '—'][$s['size'] ?: '—'] = (int) ($existing[$s['id']] ?? 0); $idx[($s['colour'] ?: '—') . '|' . ($s['size'] ?: '—')] = (int) $s['id']; }
$customers = $pdo->query('SELECT id, business_name FROM customers WHERE is_active = 1 ORDER BY business_name')->fetchAll();
$salesOrders = $pdo->query("SELECT so.id, so.so_no, c.business_name FROM sales_orders so JOIN customers c ON c.id = so.customer_id WHERE so.status IN ('confirmed','partially_fulfilled') ORDER BY so.id DESC")->fetchAll();
$so = $soId ? mfg_row('SELECT so.*, c.business_name FROM sales_orders so JOIN customers c ON c.id = so.customer_id WHERE so.id = :id', [':id' => $soId]) : null;
$v = fn($k, $d = '') => $mo[$k] ?? ($_POST[$k] ?? $d);
$pageTitle = $mo ? 'Edit ' . $mo['mo_no'] : 'New manufacturing order';
require __DIR__ . '/../includes/header.php';
page_header($pageTitle, 'Choose the style, enter quantities per size and colour, then release. The system calculates the materials from the Bill of Materials.', '<a class="btn btn-secondary" href="' . e(app_url('/mfg/orders.php')) . '">Cancel</a>', [['Manufacturing orders', '/mfg/orders.php'], [$mo ? $mo['mo_no'] : 'New', null]]);
foreach ($errors as $err): ?><div class="alert alert-error"><?= icon('alert-circle', 18) ?><span><?= e($err) ?></span></div><?php endforeach; ?>
<?php if ($so && !$mo): ?><div class="callout info mb-4"><?= icon('info', 16) ?> Planning for customer order <strong><?= e($so['so_no']) ?></strong> · <?= e($so['business_name']) ?>. Tip: the <em>Plan manufacturing</em> button on the order creates these lines automatically.</div><?php endif; ?>
<form method="get" class="card mb-4"><?php if ($id) echo '<input type="hidden" name="id" value="' . $id . '">'; ?>
  <div class="form-row"><div class="form-group" style="flex:2"><label>Step 1 · Style to manufacture</label>
    <select class="form-control" name="style" onchange="this.form.submit()" <?= $mo ? 'disabled' : '' ?>><option value="">Select a style…</option><?php foreach ($styles as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $styleId === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['code'] . ' · ' . $s['name']) ?></option><?php endforeach; ?></select></div>
  <div class="form-group"><label>Customer order <span class="label-opt">(optional)</span></label><select class="form-control" name="so_id" onchange="this.form.submit()"><option value="">Make for stock</option><?php foreach ($salesOrders as $o): ?><option value="<?= (int) $o['id'] ?>" <?= $soId === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['so_no'] . ' · ' . $o['business_name']) ?></option><?php endforeach; ?></select></div></div>
</form>
<?php if ($styleId && !$boms): ?><div class="callout bad mb-4"><?= icon('alert-triangle', 16) ?> This style has no <strong>approved Bill of Materials</strong>. <a class="link" href="<?= e(app_url('/mfg/bom_form.php?product_id=' . $styleId)) ?>">Create one</a> before planning production.</div><?php endif; ?>
<?php if ($styleId && $boms): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="style" value="<?= $styleId ?>"><input type="hidden" name="so_id" value="<?= $soId ?: '' ?>">
  <div class="card mb-4"><div class="card-head"><div><h3>Step 2 · Quantities by size and colour</h3><div class="sub">Pieces to manufacture for each size / colour variant.</div></div></div>
    <?php if ($cells): ?><div class="table-wrap"><table class="data-table size-grid"><thead><tr><th>Colour</th><?php $sizes = array_keys(array_merge(...array_values(array_map(fn($r) => $r, $cells)))); usort($sizes, fn($a, $b) => size_rank((string) $a) <=> size_rank((string) $b)); foreach ($sizes as $s) echo '<th class="num">' . e((string) $s) . '</th>'; ?><th class="num">Total</th></tr></thead><tbody>
      <?php foreach ($cells as $col => $row): ?><tr><td class="strong"><?= e((string) $col) ?></td><?php foreach ($sizes as $s): $pid = $idx[$col . '|' . $s] ?? 0; ?><td class="num"><?php if ($pid): ?><input class="form-control num-input qty-in" type="number" min="0" name="qty[<?= $pid ?>]" value="<?= (int) ($row[$s] ?? 0) ?: '' ?>" placeholder="0"><?php else: ?><span class="text-muted">–</span><?php endif; ?></td><?php endforeach; ?><td class="num strong row-sum">0</td></tr><?php endforeach; ?>
      <tr class="row-total"><td>Total pieces</td><td colspan="<?= count($sizes) ?>"></td><td class="num" id="grandTotal">0</td></tr></tbody></table></div>
    <?php else: echo empty_state('shirt', 'No size / colour variants yet', 'Open the style and generate its variants first.'); endif; ?></div>
  <div class="card mb-4"><div class="card-head"><h3>Step 3 · Production details</h3></div>
    <div class="form-row">
      <div class="form-group"><label>Bill of materials</label><select class="form-control" name="bom_id"><?php foreach ($boms as $b): ?><option value="<?= (int) $b['id'] ?>" <?= (int) $v('bom_id') === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['bom_no'] . ' · v' . $b['version'] . ($b['name'] ? ' · ' . $b['name'] : '')) ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label>Customer</label><select class="form-control" name="customer_id"><option value="">—</option><?php $cu = (int) ($so['customer_id'] ?? $v('customer_id', 0)); foreach ($customers as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $cu === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['business_name']) ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label>Priority</label><select class="form-control" name="priority"><?php foreach (['normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'] as $k => $l): ?><option value="<?= $k ?>" <?= $v('priority', 'normal') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div></div>
    <div class="form-row">
      <div class="form-group"><label>Planned start</label><input class="form-control" type="date" name="start_date" value="<?= e($v('start_date', date('Y-m-d'))) ?>"></div>
      <div class="form-group"><label>Required completion date</label><input class="form-control" type="date" name="due_date" value="<?= e($v('due_date', $so && $so['required_date'] ? date('Y-m-d', strtotime($so['required_date'] . ' -3 days')) : '')) ?>"></div>
      <div class="form-group"><label>Production line</label><select class="form-control" name="line_id"><option value="">Assign in planning</option><?= line_options((int) $v('line_id', 0)) ?></select></div></div>
    <div class="form-row">
      <div class="form-group"><label>Issue materials from</label><select class="form-control" name="rm_warehouse_id"><option value="">Automatic (store holding the material)</option><?= warehouse_options('raw,trims', (int) $v('rm_warehouse_id', 0)) ?></select></div>
      <div class="form-group"><label>Receive finished goods into</label><select class="form-control" name="fg_warehouse_id"><?= warehouse_options('finished', (int) ($v('fg_warehouse_id', 0) ?: ($so['warehouse_id'] ?? 0))) ?></select></div></div>
    <div class="form-group mb-0"><label>Notes <span class="label-opt">(optional)</span></label><input class="form-control" type="text" name="notes" maxlength="255" value="<?= e($v('notes')) ?>" placeholder="Special instructions: wash, embroidery, buyer packing rules…"></div></div>
  <div class="action-bar"><span class="text-muted text-sm">Releasing locks the material requirement and makes the order visible to stores, cutting and sewing.</span>
    <div class="flex gap-2"><button class="btn btn-secondary" type="submit" name="submit" value="draft" data-no-busy>Save draft</button><?php if (can('mo.release')): ?><button class="btn btn-primary btn-lg" type="submit" name="submit" value="release" data-no-busy><?= icon('rocket', 16) ?> Save &amp; release</button><?php endif; ?></div></div>
</form>
<script>(function(){const f=()=>{let g=0;document.querySelectorAll('.size-grid tbody tr').forEach(tr=>{const ins=tr.querySelectorAll('.qty-in');if(!ins.length)return;let s=0;ins.forEach(i=>s+=parseInt(i.value)||0);tr.querySelector('.row-sum').textContent=s.toLocaleString();g+=s;});document.getElementById('grandTotal').textContent=g.toLocaleString();};document.addEventListener('input',e=>{if(e.target.classList.contains('qty-in'))f();});f();})();</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
