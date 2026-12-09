<?php
/** Bundle tracking: scan a bundle barcode (a USB scanner types the number and presses Enter). */
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('mfg.view');
$flow = ['cut' => 'at_sewing', 'at_sewing' => 'sewing_done', 'sewing_done' => 'finished'];
$labels = ['at_sewing' => 'Send to sewing', 'sewing_done' => 'Mark sewing done', 'finished' => 'Mark finished'];
$no = strtoupper(input($_REQUEST, 'bundle'));
$find = fn() => mfg_row('SELECT b.*, mo.mo_no, mo.line_id AS mo_line, p.name AS sku, pl.code AS line FROM bundles b JOIN manufacturing_orders mo ON mo.id = b.mo_id JOIN mo_lines ml ON ml.id = b.mo_line_id JOIN products p ON p.id = ml.product_id LEFT JOIN production_lines pl ON pl.id = b.line_id WHERE b.bundle_no = :n', [':n' => $no]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_permission('production.record');
    $b = $find();
    $to = $flow[$b['status'] ?? ''] ?? null;
    if ($b && $to && $to === input($_POST, 'to')) {
        db()->prepare('UPDATE bundles SET status = ?, line_id = COALESCE(line_id, ?) WHERE id = ? AND status = ?')->execute([$to, $b['mo_line'], $b['id'], $b['status']]);
        log_activity('bundle_scan', "$no → $to", 'bundle', (int) $b['id']);
        flash('success', "$no moved to " . str_replace('_', ' ', $to) . '.');
    } else flash('error', 'That bundle cannot take this step.');
    redirect('/mfg/scan.php?bundle=' . urlencode($no));
}

$bundle = $no !== '' ? $find() : null;
$recent = mfg_fetch("SELECT b.bundle_no, b.qty, b.status, mo.mo_no FROM bundles b JOIN manufacturing_orders mo ON mo.id = b.mo_id WHERE b.status <> 'finished' ORDER BY b.id DESC LIMIT 25");
$pageTitle = 'Bundle scanning';
require __DIR__ . '/../includes/header.php';
page_header('Bundle scanning', 'Scan or type a bundle number to see where it is and move it to the next stage.');
nav_production();
?>
<div class="card mb-4">
  <form method="get" class="form-row">
    <input class="form-control" name="bundle" value="<?= e($no) ?>" placeholder="Scan bundle barcode…" autofocus autocomplete="off">
    <div style="flex:0"><button class="btn btn-primary">Find</button></div>
  </form>
  <?php if ($no !== '' && !$bundle): ?><p class="text-error">No bundle numbered <?= e($no) ?>.</p><?php endif; ?>
  <?php if ($bundle): $to = $flow[$bundle['status']] ?? null; ?>
    <h3 class="mt-2"><?= e($bundle['bundle_no']) ?> <?= status_badge($bundle['status']) ?></h3>
    <p><?= e($bundle['mo_no']) ?> · <?= e($bundle['sku']) ?> · <?= (int) $bundle['qty'] ?> pcs · line <?= e($bundle['line'] ?: 'not set') ?></p>
    <?php if ($to && can('production.record')): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="bundle" value="<?= e($bundle['bundle_no']) ?>"><input type="hidden" name="to" value="<?= e($to) ?>"><button class="btn btn-primary"><?= e($labels[$to]) ?></button></form>
    <?php endif; ?>
  <?php endif; ?>
</div>
<div class="card flush"><div class="table-wrap"><table class="data-table"><thead><tr><th>Open bundle</th><th>MO</th><th class="num">Pieces</th><th>Stage</th></tr></thead><tbody>
<?php foreach ($recent as $r): ?><tr><td><a class="link" href="<?= e(app_url('/mfg/scan.php?bundle=' . urlencode($r['bundle_no']))) ?>"><?= e($r['bundle_no']) ?></a></td><td><?= e($r['mo_no']) ?></td><td class="num"><?= (int) $r['qty'] ?></td><td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?>
</tbody></table><?php if (!$recent) echo empty_state('scan-line', 'No open bundles'); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
