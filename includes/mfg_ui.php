<?php
/** UI building blocks used across the manufacturing screens. */

/** Progress bar with an optional label. Tone: '' (brand) | warn | bad | good. */
function pbar(float $pct, string $tone = '', string $label = ''): string
{
    $pct = max(0, min(100, $pct));
    return '<div class="pbar-wrap"><div class="meter ' . e($tone) . '"><span style="width:' . round($pct, 1) . '%"></span></div>' . ($label !== '' ? '<span class="pbar-label">' . $label . '</span>' : '') . '</div>';
}

/** Production pipeline: Cut → Sewn → Finished → QC passed → Packed → Finished goods, as proportional bars. */
function stage_bars(array $p): string
{
    $planned = max(1, (int) $p['planned']);
    $stages = [['Cut', $p['cut'], 'scissors'], ['Sewn', $p['sewn'], 'shirt'], ['Finished', $p['finished'], 'sparkles'], ['QC passed', $p['qc'], 'badge-check'], ['Packed', $p['packed'], 'package'], ['In stock', $p['fg'], 'warehouse']];
    $h = '<div class="stage-bars">';
    foreach ($stages as [$l, $q, $ic]) {
        $pct = min(100, round($q / $planned * 100));
        $h .= '<div class="stage-bar"><div class="sb-head"><span>' . icon($ic, 14) . e($l) . '</span><strong>' . number_format($q) . '</strong></div><div class="meter ' . ($pct >= 100 ? '' : '') . '"><span style="width:' . $pct . '%"></span></div><div class="sb-pct">' . $pct . '%</div></div>';
    }
    return $h . '</div>';
}

/** Quantity cell: "n / total" with a mini bar. */
function qty_progress(int|float $done, int|float $total, string $unit = ''): string
{
    $pct = $total > 0 ? min(100, $done / $total * 100) : 0;
    return '<div class="text-sm">' . fmt_qty($done) . ' <span class="text-muted">/ ' . fmt_qty($total) . ($unit ? ' ' . e($unit) : '') . '</span></div>' . pbar($pct, $pct >= 100 ? 'good' : '');
}

/** Delivery-date chip: "in 5 days" / "3 days late". */
function due_chip(?string $due, bool $done = false, bool $withDate = true): string
{
    if (!$due) return '<span class="text-muted">—</span>';
    if ($done) return '<span class="text-secondary">' . e(fmt_date($due)) . '</span>';
    $d = (int) floor((strtotime($due) - strtotime(app_today())) / 86400);
    $cls = $d < 0 ? 'text-error' : ($d <= 3 ? 'text-warning' : 'text-secondary');
    $rel = $d < 0 ? abs($d) . ' day(s) late' : ($d === 0 ? 'due today' : 'in ' . $d . ' day(s)');
    if (!$withDate) return '<span class="' . $cls . '">' . $rel . '</span>';
    return '<span class="' . $cls . ' nowrap">' . e(fmt_date($due)) . '<div class="cell-sub ' . $cls . '">' . $rel . '</div></span>';
}

function priority_badge(string $p): string
{
    return $p === 'normal' ? '' : '<span class="badge badge-' . ($p === 'urgent' ? 'error' : 'warning') . '">' . ucfirst($p) . '</span>';
}

/**
 * Size × colour grid. $cells: [colour => [size => value]]. $fmt: callable(value, colour, size): string.
 */
function size_grid(array $cells, ?callable $fmt = null, bool $totals = true): string
{
    $sizes = []; foreach ($cells as $row) foreach (array_keys($row) as $s) $sizes[$s] = true;
    $sizes = array_keys($sizes); usort($sizes, fn($a, $b) => size_rank((string) $a) <=> size_rank((string) $b));
    if (!$sizes) return '';
    $fmt ??= fn($v) => $v === null ? '<span class="text-muted">–</span>' : number_format((float) $v);
    $h = '<div class="table-wrap"><table class="data-table size-grid"><thead><tr><th>Colour</th>';
    foreach ($sizes as $s) $h .= '<th class="num">' . e((string) $s) . '</th>';
    $h .= $totals ? '<th class="num">Total</th>' : '';
    $h .= '</tr></thead><tbody>';
    $colTot = array_fill_keys($sizes, 0); $grand = 0;
    foreach ($cells as $colour => $row) {
        $h .= '<tr><td class="strong">' . e((string) $colour) . '</td>'; $rt = 0;
        foreach ($sizes as $s) { $v = $row[$s] ?? null; $h .= '<td class="num">' . $fmt($v, $colour, $s) . '</td>'; if (is_numeric($v)) { $rt += $v; $colTot[$s] += $v; } }
        $h .= ($totals ? '<td class="num strong">' . number_format($rt) . '</td>' : '') . '</tr>'; $grand += $rt;
    }
    if ($totals && count($cells) > 1) { $h .= '<tr class="row-total"><td class="strong">Total</td>'; foreach ($sizes as $s) $h .= '<td class="num strong">' . number_format($colTot[$s]) . '</td>'; $h .= '<td class="num strong">' . number_format($grand) . '</td></tr>'; }
    return $h . '</tbody></table></div>';
}

/** Hidden form + button that POSTs one action (with CSRF). */
function action_btn(string $action, string $label, string $cls = 'btn btn-secondary btn-sm', array $fields = [], string $confirm = '', string $iconName = ''): string
{
    $h = '<form method="post" class="inline-form"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field() . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
    return $h . '<button class="' . e($cls) . '" type="submit">' . ($iconName ? icon($iconName, 14) . ' ' : '') . e($label) . '</button></form>';
}

/** Order / style cell. */
function sku_cell(array $r): string
{
    return '<div class="strong">' . e($r['name'] ?? '') . '</div><div class="cell-sub mono">' . e($r['code'] ?? '') . '</div>';
}

/** Standard list of finished-goods warehouses / raw stores for selects. */
function warehouse_options(string $type = '', ?int $sel = null): string
{
    $w = $type ? " AND type IN ('" . implode("','", array_map(fn($t) => preg_replace('/\W/', '', $t), explode(',', $type))) . "')" : '';
    $h = '';
    foreach (db()->query("SELECT id, name FROM warehouses WHERE is_active = 1 $w ORDER BY id")->fetchAll() as $r) $h .= '<option value="' . (int) $r['id'] . '"' . ((int) $sel === (int) $r['id'] ? ' selected' : '') . '>' . e($r['name']) . '</option>';
    return $h;
}

function line_options(?int $sel = null, string $kind = 'sewing'): string
{
    $h = '';
    foreach (db()->query("SELECT id, code, name FROM production_lines WHERE is_active = 1" . ($kind ? " AND kind = '" . preg_replace('/\W/', '', $kind) . "'" : '') . " ORDER BY code")->fetchAll() as $r) $h .= '<option value="' . (int) $r['id'] . '"' . ((int) $sel === (int) $r['id'] ? ' selected' : '') . '>' . e($r['code'] . ' · ' . $r['name']) . '</option>';
    return $h;
}

/** Small key/value block. */
function fact(string $label, string $valueHtml, bool $big = false): string
{
    return '<div class="fact"><div class="fl">' . e($label) . '</div><div class="fv' . ($big ? ' big' : '') . '">' . $valueHtml . '</div></div>';
}

/** Gantt-style timeline row: bar from $start to $end within [$min,$max], filled to $pct, with today marker. */
function gantt_bar(string $start, string $end, string $min, string $max, float $pct, string $tone = ''): string
{
    $span = max(1, (strtotime($max) - strtotime($min)) / 86400);
    $l = max(0, (strtotime($start) - strtotime($min)) / 86400 / $span * 100);
    $w = max(1.2, (strtotime($end) - strtotime($start)) / 86400 / $span * 100 + 100 / $span);
    if ($l + $w > 100) $w = 100 - $l;
    return '<div class="gantt-track"><div class="gantt-bar ' . e($tone) . '" style="left:' . round($l, 2) . '%;width:' . round($w, 2) . '%"><span class="gantt-fill" style="width:' . round(max(0, min(100, $pct)), 1) . '%"></span></div></div>';
}

function gantt_today(string $min, string $max): string
{
    $span = max(1, (strtotime($max) - strtotime($min)) / 86400);
    $x = (strtotime(app_today()) - strtotime($min)) / 86400 / $span * 100;
    return $x >= 0 && $x <= 100 ? '<div class="gantt-today" style="left:' . round($x, 2) . '%"><span>Today</span></div>' : '';
}
