<?php
/** Work study: operation breakdown with SMV and piece rate, and line balancing for a style. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
require_permission('mfg.view');

$styles = db()->query(OPT_STYLES)->fetchAll(PDO::FETCH_KEY_PAIR);
$style = input_int($_GET, 'style') ?: (int) (mfg_val('SELECT style_id FROM style_operations ORDER BY style_id LIMIT 1') ?: array_key_first($styles));
if (!isset($styles[$style])) $style = (int) array_key_first($styles);
$operators = min(200, max(1, input_int($_GET, 'operators', 30)));
$efficiency = min(120, max(10, input_int($_GET, 'efficiency', 65)));

$ops = mfg_fetch('SELECT * FROM style_operations WHERE style_id = :s ORDER BY seq', [':s' => $style]);
$total = (float) array_sum(array_column($ops, 'smv'));
$takt = $total > 0 ? $total / $operators : 0;
$people = array_map(fn($o) => max(1, (int) round($takt > 0 ? $o['smv'] / $takt : 1)), $ops);
$perHour = array_map(fn($o, $p) => $o['smv'] > 0 ? $p * 60 * ($efficiency / 100) / $o['smv'] : 0, $ops, $people);
$bottleneck = $perHour ? min($perHour) : 0;

ob_start(); ?>
<div class="card mb-4">
  <form method="get" class="form-row">
    <div class="form-group"><label>Style</label><select class="form-control" name="style"><?php foreach ($styles as $id => $label): ?><option value="<?= (int) $id ?>" <?= (int) $id === $style ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label>Operators on the line</label><input class="form-control" type="number" name="operators" value="<?= $operators ?>" min="1" max="200"></div>
    <div class="form-group"><label>Efficiency %</label><input class="form-control" type="number" name="efficiency" value="<?= $efficiency ?>" min="10" max="120"></div>
    <div class="form-group" style="flex:0"><label>&nbsp;</label><button class="btn btn-primary">Balance line</button></div>
  </form>
  <?php if ($ops): ?>
    <p class="text-secondary">Total SMV <b><?= round($total, 2) ?></b> · theoretical output <b><?= number_format($operators * 480 * ($efficiency / 100) / $total) ?></b> pcs/day · balanced output limited by the slowest operation to <b><?= number_format($bottleneck * 8) ?></b> pcs/day.</p>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>#</th><th>Operation</th><th>Machine</th><th class="num">SMV</th><th class="num">Operators</th><th class="num">Pcs / hour</th><th class="num">Piece rate</th></tr></thead><tbody>
    <?php foreach ($ops as $i => $o): $slow = $perHour[$i] <= $bottleneck + 0.001; ?>
      <tr><td><?= (int) $o['seq'] ?></td><td><?= e($o['name']) ?><?= $slow ? ' <span class="badge badge-error">Bottleneck</span>' : '' ?></td><td><?= e($o['machine_type']) ?></td><td class="num"><?= e($o['smv']) ?></td><td class="num"><?= $people[$i] ?></td><td class="num"><?= number_format($perHour[$i]) ?></td><td class="num"><?= e(format_money((float) $o['piece_rate'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php if (array_sum($people) !== $operators): ?><p class="text-muted text-sm">Rounding to whole people uses <?= array_sum($people) ?> operators rather than <?= $operators ?>.</p><?php endif; ?>
  <?php else: ?><p class="text-muted">No operations recorded for this style. Add them below.</p><?php endif; ?>
</div>
<?php $intro = ob_get_clean();

register_page([
    'title' => 'Work study & line balancing', 'subtitle' => 'Operation breakdown, standard minutes and piece rates.', 'nav' => 'nav_planning', 'intro' => $intro,
    'table' => 'style_operations', 'view' => 'mfg.view', 'manage' => 'bom.manage',
    'fields' => ['style_id' => ['Style', 'select', OPT_STYLES, true], 'seq' => ['Sequence', 'number', null, true], 'name' => ['Operation', 'text', null, true], 'machine_type' => ['Machine type', 'text'], 'smv' => ['SMV (minutes)', 'number', null, true], 'piece_rate' => ['Piece rate', 'number']],
    'defaults' => ['style_id' => $style, 'seq' => count($ops) + 1],
    'list' => "SELECT * FROM style_operations WHERE style_id = $style ORDER BY seq",
    'columns' => ['seq' => '#', 'name' => 'Operation', 'machine_type' => 'Machine', 'smv' => 'SMV', 'piece_rate' => 'Piece rate'],
]);
