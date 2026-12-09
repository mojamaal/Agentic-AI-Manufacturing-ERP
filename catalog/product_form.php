<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('catalog.manage');

$id = input_int($_GET, 'id'); $p = $id ? mfg_row('SELECT * FROM products WHERE id = :id', [':id' => $id]) : null;
$type = $p['item_type'] ?? input($_GET, 'type', input($_POST, 'item_type', 'style'));
if (!in_array($type, ['style', 'finished', 'material'], true)) $type = 'style';
$errors = [];
if (is_post()) {
    verify_csrf();
    $d = ['code' => strtoupper(input($_POST, 'code')), 'name' => input($_POST, 'name'), 'category_id' => input_int($_POST, 'category_id') ?: null, 'base_unit' => input($_POST, 'base_unit', $type === 'material' ? 'm' : 'pcs'), 'tax_rate' => input_float($_POST, 'tax_rate'),
        'default_price' => input_float($_POST, 'default_price'), 'reorder_level' => input_float($_POST, 'reorder_level'), 'material_group' => $type === 'material' ? input($_POST, 'material_group', 'fabric') : null, 'composition' => input($_POST, 'composition') ?: null,
        'width_cm' => input_float($_POST, 'width_cm') ?: null, 'gsm' => input_int($_POST, 'gsm') ?: null, 'colour' => input($_POST, 'colour') ?: null, 'fabric_desc' => input($_POST, 'fabric_desc') ?: null, 'preferred_supplier_id' => input_int($_POST, 'preferred_supplier_id') ?: null,
        'lead_time_days' => input_int($_POST, 'lead_time_days'), 'description' => input($_POST, 'description') ?: null, 'sizes_offered' => input($_POST, 'sizes_offered') ?: null, 'colours_offered' => input($_POST, 'colours_offered') ?: null];
    try {
        if ($d['code'] === '' || $d['name'] === '') throw new RuntimeException('Enter the code and name.');
        if (mfg_val('SELECT COUNT(*) FROM products WHERE code = :c AND id <> :i', [':c' => $d['code'], ':i' => (int) $id])) throw new RuntimeException('That code is already used.');
        if ($p) {
            if ((float) $p['default_price'] != $d['default_price']) log_change('price_change', 'Selling price', $p['default_price'], $d['default_price'], 'product', $id, $p['code']);
            $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($d)));
            db()->prepare("UPDATE products SET $set WHERE id = " . $id)->execute($d);
            log_activity('product_edit', "{$d['code']} {$d['name']} updated", 'product', $id);
        } else {
            $cols = implode(', ', array_keys($d)) . ', item_type, created_by'; $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($d))) . ', :item_type, :cb';
            db()->prepare("INSERT INTO products ($cols) VALUES ($vals)")->execute($d + ['item_type' => $type, 'cb' => current_user()['id']]);
            $id = (int) db()->lastInsertId(); log_activity('product_create', "{$d['code']} {$d['name']} created as $type", 'product', $id);
        }
        flash('success', ($type === 'style' ? 'Style saved. Now generate its size / colour variants.' : 'Saved.'));
        redirect('/catalog/product_view.php?id=' . $id);
    } catch (RuntimeException $e) { $errors[] = $e->getMessage(); $p = array_merge($p ?? [], $d); }
}
$v = fn($k, $d = '') => $p[$k] ?? $d;
$cats = db()->query('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll(); $sups = db()->query('SELECT id, name FROM suppliers WHERE is_active = 1 ORDER BY name')->fetchAll();
$label = ['style' => 'style', 'finished' => 'finished product', 'material' => 'raw material'][$type];
$pageTitle = ($id ? 'Edit ' : 'New ') . $label;
require __DIR__ . '/../includes/header.php';
page_header($pageTitle, $type === 'style' ? 'A style is a garment design. Sizes and colours become sellable variants (SKUs) that share one Bill of Materials.' : ($type === 'material' ? 'Raw materials are bought from suppliers and issued to production.' : 'Finished product.'), '<a class="btn btn-secondary" href="' . e(app_url('/catalog/products.php?type=' . $type)) . '">Cancel</a>');
foreach ($errors as $err): ?><div class="alert alert-error"><?= icon('alert-circle', 18) ?><span><?= e($err) ?></span></div><?php endforeach; ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="item_type" value="<?= e($type) ?>">
<div class="form-row"><div class="form-group"><label>Code</label><input class="form-control" name="code" value="<?= e($v('code')) ?>" placeholder="<?= $type === 'material' ? 'FAB-COT-BLK' : 'TSH-001' ?>" required></div><div class="form-group" style="flex:3"><label>Name</label><input class="form-control" name="name" value="<?= e($v('name')) ?>" required></div><div class="form-group"><label>Category</label><select class="form-control" name="category_id"><option value="">—</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $v('category_id') === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div></div>
<?php if ($type === 'material'): ?>
<div class="form-row"><div class="form-group"><label>Material group</label><select class="form-control" name="material_group"><?php foreach (['fabric', 'thread', 'label', 'button', 'zipper', 'trim', 'packaging'] as $g): ?><option <?= $v('material_group', 'fabric') === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?></select></div><div class="form-group"><label>Unit</label><select class="form-control" name="base_unit"><?php foreach (['m', 'kg', 'pcs', 'cone', 'roll', 'yd', 'set'] as $u): ?><option <?= $v('base_unit', 'm') === $u ? 'selected' : '' ?>><?= $u ?></option><?php endforeach; ?></select></div><div class="form-group"><label>Colour</label><input class="form-control" name="colour" value="<?= e($v('colour')) ?>"></div></div>
<div class="form-row"><div class="form-group" style="flex:2"><label>Composition</label><input class="form-control" name="composition" value="<?= e($v('composition')) ?>" placeholder="100% Cotton"></div><div class="form-group"><label>Width (cm)</label><input class="form-control num-input" type="number" step="0.1" name="width_cm" value="<?= e($v('width_cm')) ?>"></div><div class="form-group"><label>GSM</label><input class="form-control num-input" type="number" name="gsm" value="<?= e($v('gsm')) ?>"></div></div>
<div class="form-row"><div class="form-group"><label>Preferred supplier</label><select class="form-control" name="preferred_supplier_id"><option value="">—</option><?php foreach ($sups as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $v('preferred_supplier_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div><div class="form-group"><label>Lead time (days)</label><input class="form-control num-input" type="number" name="lead_time_days" value="<?= e($v('lead_time_days', 0)) ?>"></div><div class="form-group"><label>Reorder level</label><input class="form-control num-input" type="number" step="any" name="reorder_level" value="<?= e($v('reorder_level', 0)) ?>"></div></div>
<input type="hidden" name="default_price" value="0"><input type="hidden" name="tax_rate" value="<?= e($v('tax_rate', 0)) ?>">
<?php else: ?>
<div class="form-row"><div class="form-group" style="flex:2"><label>Fabric / description</label><input class="form-control" name="fabric_desc" value="<?= e($v('fabric_desc')) ?>" placeholder="100% Cotton single jersey 180 GSM"></div><div class="form-group"><label>Composition</label><input class="form-control" name="composition" value="<?= e($v('composition')) ?>"></div></div>
<?php if ($type === 'style'): ?><div class="form-row"><div class="form-group"><label>Sizes offered</label><input class="form-control" name="sizes_offered" value="<?= e($v('sizes_offered', 'S, M, L, XL')) ?>" placeholder="S, M, L, XL"></div><div class="form-group"><label>Colours offered</label><input class="form-control" name="colours_offered" value="<?= e($v('colours_offered')) ?>" placeholder="Black, White, Navy"></div></div><?php endif; ?>
<div class="form-row"><div class="form-group"><label>Default selling price (per piece)</label><input class="form-control num-input" type="number" step="0.01" min="0" name="default_price" value="<?= e($v('default_price', 0)) ?>"></div><div class="form-group"><label>Tax %</label><input class="form-control num-input" type="number" step="0.01" min="0" name="tax_rate" value="<?= e($v('tax_rate', 0)) ?>"></div><input type="hidden" name="base_unit" value="pcs"><input type="hidden" name="reorder_level" value="<?= e($v('reorder_level', 0)) ?>"></div>
<?php endif; ?>
<div class="form-group"><label>Notes</label><input class="form-control" name="description" value="<?= e($v('description')) ?>" maxlength="500"></div>
<div class="form-actions"><button class="btn btn-primary" type="submit">Save</button></div></form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
