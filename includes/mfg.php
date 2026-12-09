<?php
/**
 * Manufacturing engine: BOM, manufacturing orders, MRP, material issue, fabric cutting,
 * production / WIP, quality inspection, finishing & packing, finished-goods receipt and costing.
 *
 * Inventory flow in the general ledger:
 *   Goods received          Dr 1200 Raw materials      Cr 2100 GRNI
 *   Material issued to MO   Dr 1210 Work-in-progress   Cr 1200 Raw materials
 *   Labour / overhead       Dr 1210 Work-in-progress   Cr 5390 / 5490 (applied)
 *   Finished goods received Dr 1220 Finished goods     Cr 1210 Work-in-progress
 *   Goods dispatched        Dr 5000 Cost of goods sold Cr 1220 Finished goods
 * Every state-changing function writes the audit trail via log_activity().
 */

const SIZE_ORDER = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL'];

function size_rank(?string $size): int
{
    $i = array_search(strtoupper((string) $size), SIZE_ORDER, true);
    return $i === false ? (is_numeric($size) ? 100 + (int) $size : 99) : (int) $i;
}

function sku_label(array $p): string
{
    return trim(($p['size'] ?? '') . ' · ' . ($p['colour'] ?? ''), ' ·');
}

function mfg_fetch(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function mfg_row(string $sql, array $p = []): ?array { $s = db()->prepare($sql); $s->execute($p); return $s->fetch() ?: null; }
function mfg_val(string $sql, array $p = []): mixed { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }

function mfg_tx(callable $fn): mixed
{
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try { $r = $fn($pdo); if ($own) $pdo->commit(); return $r; }
    catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function mo_status_options(): array
{
    return ['draft' => 'Draft', 'released' => 'Released', 'in_progress' => 'In production', 'completed' => 'Completed', 'closed' => 'Closed', 'cancelled' => 'Cancelled'];
}

// =====================================================================
// BILL OF MATERIALS
// =====================================================================

function bom_active(int $productId): ?array
{
    return mfg_row("SELECT * FROM boms WHERE product_id = :p AND status = 'active' ORDER BY version DESC LIMIT 1", [':p' => $productId]);
}

function bom_items_for(int $bomId): array
{
    return mfg_fetch('SELECT bi.*, m.code, m.name, m.base_unit, m.avg_cost, m.material_group FROM bom_items bi JOIN products m ON m.id = bi.material_id WHERE bi.bom_id = :b ORDER BY m.material_group, m.name, bi.id', [':b' => $bomId]);
}

/** Does a BOM line apply to a given size / colour? NULL means "all". */
function bom_applies(array $bi, ?string $size, ?string $colour): bool
{
    return (empty($bi['size']) || strcasecmp($bi['size'], (string) $size) === 0) && (empty($bi['colour']) || strcasecmp($bi['colour'], (string) $colour) === 0);
}

/**
 * Explode a BOM for production lines [ ['product_id' (SKU), 'qty'] ] into material requirements.
 * Returns [material_id => ['qty' => required (incl. wastage), 'net' => without wastage, 'cost' => value at average cost, 'material' => row]].
 */
function bom_explode(int $bomId, array $lines): array
{
    $items = bom_items_for($bomId);
    $out = [];
    foreach ($lines as $l) {
        $sku = mfg_row('SELECT size, colour FROM products WHERE id = :id', [':id' => (int) $l['product_id']]);
        if (!$sku) continue;
        foreach ($items as $bi) {
            if (!bom_applies($bi, $sku['size'], $sku['colour'])) continue;
            $net = (float) $bi['qty_per_unit'] * (int) $l['qty'];
            $gross = $net * (1 + (float) $bi['wastage_pct'] / 100);
            $mid = (int) $bi['material_id'];
            $out[$mid] ??= ['qty' => 0.0, 'net' => 0.0, 'cost' => 0.0, 'material' => $bi];
            $out[$mid]['qty'] += $gross; $out[$mid]['net'] += $net;
        }
    }
    foreach ($out as &$r) { $r['qty'] = round($r['qty'], 3); $r['net'] = round($r['net'], 3); $r['cost'] = round2($r['qty'] * (float) $r['material']['avg_cost']); }
    return $out;
}

/** Material cost of one piece for a size / colour at current average cost. */
function bom_unit_material_cost(int $bomId, ?string $size = null, ?string $colour = null): float
{
    $items = bom_items_for($bomId);
    // With no size given, average the cost over every size x colour variant the style is offered in.
    if ($size === null) {
        $style = mfg_row('SELECT p.sizes_offered, p.colours_offered FROM boms b JOIN products p ON p.id = b.product_id WHERE b.id = :id', [':id' => $bomId]);
        $list = fn($v) => array_values(array_filter(array_map('trim', explode(',', (string) $v)), 'strlen')) ?: [''];
        $variants = [];
        foreach ($list($style['sizes_offered'] ?? '') as $s) foreach ($list($style['colours_offered'] ?? '') as $col) $variants[] = [$s, $col];
    } else $variants = [[$size, $colour]];
    $c = 0.0; $n = 0;
    foreach ($variants as [$s, $col]) {
        $one = 0.0;
        foreach ($items as $bi) if (bom_applies($bi, $s, $col)) $one += (float) $bi['qty_per_unit'] * (1 + (float) $bi['wastage_pct'] / 100) * (float) $bi['avg_cost'];
        if ($one > 0) { $c += $one; $n++; }
    }
    return $n ? round($c / $n, 4) : 0.0;
}

/**
 * Create / update a BOM. Draft BOMs are edited in place. An ACTIVE BOM that manufacturing orders already use is never
 * silently changed: a new version is created (old one archived) and every difference is written to the audit log.
 */
function bom_save(?int $bomId, array $d, array $items): int
{
    $pid = (int) ($d['product_id'] ?? 0);
    if (!$pid) throw new RuntimeException('Choose the product this BOM makes.');
    $prod = mfg_row('SELECT * FROM products WHERE id = :id', [':id' => $pid]);
    if (!$prod || $prod['item_type'] === 'material') throw new RuntimeException('A BOM must belong to a style or finished product.');
    $clean = [];
    foreach ($items as $it) {
        $mid = (int) ($it['material_id'] ?? 0); $q = round((float) ($it['qty_per_unit'] ?? 0), 4);
        if (!$mid || $q <= 0) continue;
        $clean[] = ['material_id' => $mid, 'qty_per_unit' => $q, 'wastage_pct' => max(0, min(50, (float) ($it['wastage_pct'] ?? 0))), 'size' => trim((string) ($it['size'] ?? '')) ?: null, 'colour' => trim((string) ($it['colour'] ?? '')) ?: null, 'notes' => trim((string) ($it['notes'] ?? '')) ?: null];
    }
    if (!$clean) throw new RuntimeException('Add at least one material to the BOM.');
    return mfg_tx(function (PDO $pdo) use ($bomId, $d, $clean, $prod, $pid) {
        $old = null; $oldItems = [];
        if ($bomId) { $old = mfg_row('SELECT * FROM boms WHERE id = :id FOR UPDATE', [':id' => $bomId]); if (!$old) throw new RuntimeException('BOM not found.'); $oldItems = bom_items_for($bomId); }
        $used = $old && (int) mfg_val('SELECT COUNT(*) FROM manufacturing_orders WHERE bom_id = :b', [':b' => $bomId]) > 0;
        $newVersion = $old && $old['status'] === 'active' && $used;
        $vals = [':n' => $d['name'] ?? null, ':sam' => (float) ($d['sam_minutes'] ?? 0), ':sl' => (float) ($d['std_labour'] ?? 0), ':so' => (float) ($d['std_overhead'] ?? 0), ':no' => $d['notes'] ?? null];
        if (!$old || $newVersion) {
            $ver = (int) mfg_val('SELECT COALESCE(MAX(version),0) + 1 FROM boms WHERE product_id = :p', [':p' => $pid]);
            $no = next_no('bom', 'BOM');
            $pdo->prepare('INSERT INTO boms (bom_no, product_id, version, status, name, sam_minutes, std_labour, std_overhead, notes, created_by) VALUES (:no,:p,:v,\'draft\',:n,:sam,:sl,:so,:nt,:u)')
                ->execute([':no' => $no, ':p' => $pid, ':v' => $ver, ':n' => $vals[':n'], ':sam' => $vals[':sam'], ':sl' => $vals[':sl'], ':so' => $vals[':so'], ':nt' => $vals[':no'], ':u' => current_user()['id'] ?? null]);
            $id = (int) $pdo->lastInsertId();
        } else {
            $id = (int) $bomId;
            $pdo->prepare('UPDATE boms SET name=:n, sam_minutes=:sam, std_labour=:sl, std_overhead=:so, notes=:no WHERE id=:id')->execute($vals + [':id' => $id]);
            $pdo->prepare('DELETE FROM bom_items WHERE bom_id = :id')->execute([':id' => $id]);
        }
        $ins = $pdo->prepare('INSERT INTO bom_items (bom_id, material_id, qty_per_unit, wastage_pct, size, colour, notes) VALUES (:b,:m,:q,:w,:s,:c,:n)');
        foreach ($clean as $c) $ins->execute([':b' => $id, ':m' => $c['material_id'], ':q' => $c['qty_per_unit'], ':w' => $c['wastage_pct'], ':s' => $c['size'], ':c' => $c['colour'], ':n' => $c['notes']]);
        // Audit: what changed
        $bomNo = mfg_val('SELECT bom_no FROM boms WHERE id = :id', [':id' => $id]);
        if ($old) {
            $changes = bom_diff($oldItems, $clean);
            if ($newVersion) { $pdo->prepare("UPDATE boms SET status = 'archived' WHERE id = :id")->execute([':id' => $bomId]); $pdo->prepare("UPDATE boms SET status = 'active' WHERE id = :id")->execute([':id' => $id]); }
            log_activity('bom_change', $bomNo . ' · ' . $prod['name'] . ($newVersion ? ' · new version created from ' . $old['bom_no'] : ' · edited') . ($changes ? ' · ' . implode('; ', $changes) : ' · header details only'), 'bom', $id);
        } else {
            log_activity('bom_create', $bomNo . ' · ' . $prod['name'] . ' · ' . count($clean) . ' material line(s)', 'bom', $id);
        }
        return $id;
    });
}

function bom_diff(array $old, array $new): array
{
    $key = fn($r) => $r['material_id'] . '|' . ($r['size'] ?? '') . '|' . ($r['colour'] ?? '');
    $o = []; foreach ($old as $r) $o[$key($r)] = $r;
    $n = []; foreach ($new as $r) $n[$key($r)] = $r;
    $names = []; foreach (db()->query('SELECT id, name FROM products WHERE item_type = \'material\'')->fetchAll() as $m) $names[$m['id']] = $m['name'];
    $out = [];
    $sfx = fn($r) => (($r['size'] ?? '') || ($r['colour'] ?? '')) ? ' [' . trim(($r['size'] ?? '') . ' ' . ($r['colour'] ?? '')) . ']' : '';
    foreach ($n as $k => $r) {
        $nm = ($names[$r['material_id']] ?? '#' . $r['material_id']) . $sfx($r);
        if (!isset($o[$k])) $out[] = "added $nm " . fmt_qty($r['qty_per_unit']);
        elseif (abs((float) $o[$k]['qty_per_unit'] - (float) $r['qty_per_unit']) > 0.00005 || abs((float) $o[$k]['wastage_pct'] - (float) $r['wastage_pct']) > 0.004)
            $out[] = "$nm " . (float) $o[$k]['qty_per_unit'] . ' (' . (float) $o[$k]['wastage_pct'] . '% waste) → ' . (float) $r['qty_per_unit'] . ' (' . (float) $r['wastage_pct'] . '% waste)';
    }
    foreach ($o as $k => $r) if (!isset($n[$k])) $out[] = 'removed ' . ($names[$r['material_id']] ?? '#' . $r['material_id']) . $sfx($r);
    return $out;
}

function bom_activate(int $bomId): void
{
    mfg_tx(function (PDO $pdo) use ($bomId) {
        $b = mfg_row('SELECT * FROM boms WHERE id = :id FOR UPDATE', [':id' => $bomId]);
        if (!$b || $b['status'] === 'archived') throw new RuntimeException('This BOM cannot be activated.');
        $pdo->prepare("UPDATE boms SET status = 'archived' WHERE product_id = :p AND status = 'active' AND id <> :id")->execute([':p' => $b['product_id'], ':id' => $bomId]);
        $pdo->prepare("UPDATE boms SET status = 'active' WHERE id = :id")->execute([':id' => $bomId]);
        log_activity('bom_activate', $b['bom_no'] . ' approved and made the active BOM', 'bom', $bomId);
    });
}

// =====================================================================
// MATERIAL AVAILABILITY
// =====================================================================

function material_on_hand(int $materialId, ?int $warehouseId = null): float
{
    $w = $warehouseId ? ' AND s.warehouse_id = ' . (int) $warehouseId : " AND wh.type IN ('raw','trims','general')";
    return round((float) mfg_val("SELECT COALESCE(SUM(s.on_hand),0) FROM stock s JOIN warehouses wh ON wh.id = s.warehouse_id WHERE s.product_id = :p $w", [':p' => $materialId]), 3);
}

/** Quantity still to be issued to released / in-production orders (committed but not yet issued). */
function material_allocated(int $materialId, ?int $excludeMo = null): float
{
    return round((float) mfg_val("SELECT COALESCE(SUM(GREATEST(mm.qty_required - mm.qty_issued + mm.qty_returned, 0)),0) FROM mo_materials mm JOIN manufacturing_orders mo ON mo.id = mm.mo_id
        WHERE mm.material_id = :m AND mo.status IN ('released','in_progress')" . ($excludeMo ? ' AND mo.id <> ' . (int) $excludeMo : ''), [':m' => $materialId]), 3);
}

function material_on_order(int $materialId): float
{
    return round((float) mfg_val("SELECT COALESCE(SUM(poi.qty - poi.received_qty),0) FROM purchase_order_items poi JOIN purchase_orders po ON po.id = poi.po_id
        WHERE poi.product_id = :m AND po.status IN ('approved','sent','partially_received')", [':m' => $materialId]), 3);
}

/** Pick the raw-material store holding enough of a material (largest balance first). */
function material_store(int $materialId, float $qty): int
{
    $r = mfg_row("SELECT s.warehouse_id, SUM(s.on_hand) q FROM stock s JOIN warehouses wh ON wh.id = s.warehouse_id WHERE s.product_id = :p AND wh.type IN ('raw','trims','general') GROUP BY s.warehouse_id ORDER BY q DESC LIMIT 1", [':p' => $materialId]);
    if (!$r || (float) $r['q'] + 0.0004 < $qty) {
        $m = mfg_row('SELECT name, base_unit FROM products WHERE id = :id', [':id' => $materialId]);
        throw new RuntimeException('Not enough ' . ($m['name'] ?? 'material') . ' in the stores: ' . fmt_qty($r['q'] ?? 0) . ' ' . ($m['base_unit'] ?? '') . ' available, ' . fmt_qty($qty) . ' needed.');
    }
    return (int) $r['warehouse_id'];
}

// =====================================================================
// MANUFACTURING ORDERS
// =====================================================================

/** Planned cost of an order: materials at current average cost + standard labour + overhead. */
function mo_plan_cost(int $bomId, array $lines): array
{
    $bom = mfg_row('SELECT * FROM boms WHERE id = :id', [':id' => $bomId]);
    $qty = array_sum(array_map(fn($l) => (int) $l['qty'], $lines));
    $mat = array_sum(array_column(bom_explode($bomId, $lines), 'cost'));
    $lab = round2((float) ($bom['std_labour'] ?? 0) * $qty); $ovh = round2((float) ($bom['std_overhead'] ?? 0) * $qty);
    return ['material' => round2($mat), 'labour' => $lab, 'overhead' => $ovh, 'total' => round2($mat + $lab + $ovh), 'qty' => $qty];
}

/** Create or update a DRAFT manufacturing order. $lines: [ ['product_id' (SKU), 'qty', 'so_item_id'?] ] */
function mo_save(?int $moId, array $d, array $lines): int
{
    $style = (int) ($d['product_id'] ?? 0);
    if (!$style) throw new RuntimeException('Choose the style to manufacture.');
    $bom = !empty($d['bom_id']) ? mfg_row('SELECT * FROM boms WHERE id = :id AND product_id = :p', [':id' => (int) $d['bom_id'], ':p' => $style]) : bom_active($style);
    if (!$bom) throw new RuntimeException('This style has no active Bill of Materials. Create and approve a BOM first.');
    if ($bom['status'] === 'draft') throw new RuntimeException('The selected BOM is still a draft. Approve it first.');
    $merged = [];
    foreach ($lines as $l) {
        $pid = (int) ($l['product_id'] ?? 0); $q = (int) ($l['qty'] ?? 0);
        if (!$pid || $q <= 0) continue;
        $sku = mfg_row('SELECT id, parent_id, item_type, name FROM products WHERE id = :id', [':id' => $pid]);
        if (!$sku || $sku['item_type'] === 'material' || ((int) $sku['parent_id'] !== $style && $pid !== $style)) throw new RuntimeException('Every size / colour line must belong to the selected style.');
        $k = $pid . '|' . (int) ($l['so_item_id'] ?? 0);
        if (isset($merged[$k])) $merged[$k]['qty'] += $q; else $merged[$k] = ['product_id' => $pid, 'qty' => $q, 'so_item_id' => (int) ($l['so_item_id'] ?? 0) ?: null];
    }
    if (!$merged) throw new RuntimeException('Enter the quantity for at least one size / colour.');
    $lines = array_values($merged);
    if (!empty($d['start_date']) && !empty($d['due_date']) && $d['due_date'] < $d['start_date']) throw new RuntimeException('The due date cannot be before the start date.');
    $plan = mo_plan_cost((int) $bom['id'], $lines);
    return mfg_tx(function (PDO $pdo) use ($moId, $d, $lines, $bom, $style, $plan) {
        $f = [':p' => $style, ':b' => $bom['id'], ':so' => $d['so_id'] ?: null, ':c' => $d['customer_id'] ?: null, ':pr' => $d['priority'] ?? 'normal', ':q' => $plan['qty'], ':sd' => $d['start_date'] ?: null, ':dd' => $d['due_date'] ?: null,
            ':l' => $d['line_id'] ?: null, ':rw' => $d['rm_warehouse_id'] ?: null, ':fw' => $d['fg_warehouse_id'] ?: null, ':pc' => $plan['total'], ':n' => $d['notes'] ?: null];
        if ($moId) {
            $cur = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
            if (!$cur || $cur['status'] !== 'draft') throw new RuntimeException('Only draft manufacturing orders can be edited. Released orders are changed through planning.');
            $pdo->prepare('UPDATE manufacturing_orders SET product_id=:p, bom_id=:b, so_id=:so, customer_id=:c, priority=:pr, qty_planned=:q, start_date=:sd, due_date=:dd, line_id=:l, rm_warehouse_id=:rw, fg_warehouse_id=:fw, planned_cost=:pc, notes=:n WHERE id=:id')->execute($f + [':id' => $moId]);
            $pdo->prepare('DELETE FROM mo_lines WHERE mo_id = :id')->execute([':id' => $moId]);
            $no = $cur['mo_no'];
        } else {
            $no = next_no('mo', 'MO');
            $pdo->prepare('INSERT INTO manufacturing_orders (mo_no, product_id, bom_id, so_id, customer_id, priority, qty_planned, start_date, due_date, line_id, rm_warehouse_id, fg_warehouse_id, planned_cost, notes, created_by) VALUES (:no,:p,:b,:so,:c,:pr,:q,:sd,:dd,:l,:rw,:fw,:pc,:n,:u)')
                ->execute($f + [':no' => $no, ':u' => current_user()['id'] ?? null]);
            $moId = (int) $pdo->lastInsertId();
        }
        $ins = $pdo->prepare('INSERT INTO mo_lines (mo_id, product_id, so_item_id, qty) VALUES (:m,:p,:s,:q)');
        foreach ($lines as $l) $ins->execute([':m' => $moId, ':p' => $l['product_id'], ':s' => $l['so_item_id'], ':q' => $l['qty']]);
        log_activity('mo_save', "$no · " . number_format($plan['qty']) . ' pcs · planned cost ' . format_money($plan['total']), 'mo', $moId);
        return $moId;
    });
}

/** Release the order to production: freezes the material requirement from the BOM and checks availability. */
function mo_release(int $moId): array
{
    return mfg_tx(function (PDO $pdo) use ($moId) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo || $mo['status'] !== 'draft') throw new RuntimeException('Only draft manufacturing orders can be released.');
        $lines = mfg_fetch('SELECT product_id, qty FROM mo_lines WHERE mo_id = :id', [':id' => $moId]);
        $req = bom_explode((int) $mo['bom_id'], $lines);
        $pdo->prepare('DELETE FROM mo_materials WHERE mo_id = :id')->execute([':id' => $moId]);
        $ins = $pdo->prepare('INSERT INTO mo_materials (mo_id, material_id, qty_required, std_unit_cost) VALUES (:m,:mt,:q,:c)');
        $short = [];
        foreach ($req as $mid => $r) {
            $ins->execute([':m' => $moId, ':mt' => $mid, ':q' => $r['qty'], ':c' => $r['material']['avg_cost']]);
            $free = material_on_hand($mid) - material_allocated($mid);
            if ($free + 0.0004 < $r['qty']) $short[] = $r['material']['name'] . ' short by ' . fmt_qty($r['qty'] - max(0, $free)) . ' ' . $r['material']['base_unit'];
        }
        $pdo->prepare("UPDATE manufacturing_orders SET status = 'released', released_by = :u, released_at = NOW() WHERE id = :id")->execute([':u' => current_user()['id'] ?? null, ':id' => $moId]);
        log_activity('mo_release', $mo['mo_no'] . ' released for production' . ($short ? ' · material shortages: ' . implode(', ', $short) : ' · all materials available'), 'mo', $moId);
        return $short;
    });
}

function mo_cancel(int $moId, string $reason): void
{
    mfg_tx(function (PDO $pdo) use ($moId, $reason) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo || !in_array($mo['status'], ['draft', 'released'], true)) throw new RuntimeException('Only draft or released orders can be cancelled.');
        if ((float) mfg_val('SELECT COALESCE(SUM(qty_issued),0) FROM mo_materials WHERE mo_id = :id', [':id' => $moId]) > 0) throw new RuntimeException('Materials have already been issued. Return them to stores before cancelling.');
        if (trim($reason) === '') throw new RuntimeException('Give a reason for cancelling the order.');
        $pdo->prepare("UPDATE manufacturing_orders SET status = 'cancelled', notes = CONCAT(COALESCE(notes,''), ' [Cancelled: ', :r, ']') WHERE id = :id")->execute([':r' => $reason, ':id' => $moId]);
        log_activity('mo_cancel', $mo['mo_no'] . ' cancelled: ' . $reason, 'mo', $moId);
    });
}

function mo_get(int $moId): ?array
{
    return mfg_row('SELECT mo.*, p.name AS style_name, p.code AS style_code, c.business_name AS customer, so.so_no, b.bom_no, b.version AS bom_version, pl.name AS line_name,
        rw.name AS rm_wh, fw.name AS fg_wh FROM manufacturing_orders mo JOIN products p ON p.id = mo.product_id LEFT JOIN customers c ON c.id = mo.customer_id LEFT JOIN sales_orders so ON so.id = mo.so_id
        JOIN boms b ON b.id = mo.bom_id LEFT JOIN production_lines pl ON pl.id = mo.line_id LEFT JOIN warehouses rw ON rw.id = mo.rm_warehouse_id LEFT JOIN warehouses fw ON fw.id = mo.fg_warehouse_id WHERE mo.id = :id', [':id' => $moId]);
}

function mo_lines_full(int $moId): array
{
    $rows = mfg_fetch('SELECT ml.*, p.code, p.name, p.size, p.colour FROM mo_lines ml JOIN products p ON p.id = ml.product_id WHERE ml.mo_id = :id', [':id' => $moId]);
    usort($rows, fn($a, $b) => [$a['colour'], size_rank($a['size'])] <=> [$b['colour'], size_rank($b['size'])]);
    return $rows;
}

/** Material requirement vs issued vs available for an order. */
function mo_material_status(int $moId): array
{
    $rows = mfg_fetch('SELECT mm.*, m.code, m.name, m.base_unit, m.avg_cost, m.material_group FROM mo_materials mm JOIN products m ON m.id = mm.material_id WHERE mm.mo_id = :id ORDER BY m.material_group, m.name', [':id' => $moId]);
    $mo = mfg_row('SELECT status FROM manufacturing_orders WHERE id = :id', [':id' => $moId]);
    foreach ($rows as &$r) {
        $r['net_issued'] = round((float) $r['qty_issued'] - (float) $r['qty_returned'], 3);
        $r['to_issue'] = max(0, round((float) $r['qty_required'] - $r['net_issued'], 3));
        $r['on_hand'] = material_on_hand((int) $r['material_id']);
        $r['allocated_other'] = material_allocated((int) $r['material_id'], $moId);
        $r['free'] = round($r['on_hand'] - $r['allocated_other'], 3);
        $r['shortage'] = in_array($mo['status'] ?? '', ['released', 'in_progress'], true) ? max(0, round($r['to_issue'] - max(0, $r['free']), 3)) : 0;
        $r['variance'] = round($r['net_issued'] - (float) $r['qty_required'], 3);
    }
    return $rows;
}

function mo_progress(int $moId): array
{
    $l = mfg_row('SELECT COALESCE(SUM(qty),0) planned, COALESCE(SUM(qty_cut),0) cut, COALESCE(SUM(qty_finished),0) finished, COALESCE(SUM(qty_qc),0) qc, COALESCE(SUM(qty_packed),0) packed, COALESCE(SUM(qty_fg),0) fg, COALESCE(SUM(qty_rejected),0) rejected FROM mo_lines WHERE mo_id = :id', [':id' => $moId]);
    $tr = (int) mfg_val("SELECT COALESCE(SUM(qty),0) FROM bundles WHERE mo_id = :id AND status <> 'cut'", [':id' => $moId]);
    $s = mfg_row('SELECT COALESCE(SUM(qty_input),0) i, COALESCE(SUM(qty_output),0) o, COALESCE(SUM(qty_rework),0) rw FROM production_logs WHERE mo_id = :id', [':id' => $moId]);
    $rework = mfg_row("SELECT COALESCE(SUM(qty_rework - qty_reworked),0) p FROM inspections WHERE mo_id = :id AND status = 'approved' AND stage IN ('inline','final')", [':id' => $moId]);
    $p = array_map('intval', $l) + ['to_sewing' => $tr, 'sew_in' => (int) $s['i'], 'sewn' => (int) $s['o'], 'rework_logged' => (int) $s['rw'], 'rework_pending' => max(0, (int) round((float) $rework['p']))];
    $p['awaiting_sewing'] = max(0, $p['to_sewing'] - $p['sew_in']);
    $p['in_sewing'] = max(0, $p['sew_in'] - $p['sewn']);
    $p['awaiting_cut'] = max(0, $p['planned'] - $p['cut']);
    $p['wip'] = max(0, $p['cut'] - $p['fg'] - $p['rejected']);
    $p['pct'] = $p['planned'] > 0 ? min(100, round($p['fg'] / $p['planned'] * 100)) : 0;
    return $p;
}

/** Sync order status with what has happened on the floor. */
function mo_touch(PDO $pdo, int $moId): void
{
    $mo = mfg_row('SELECT status, qty_planned FROM manufacturing_orders WHERE id = :id', [':id' => $moId]);
    if (!$mo) return;
    if ($mo['status'] === 'released') $pdo->prepare("UPDATE manufacturing_orders SET status = 'in_progress' WHERE id = :id")->execute([':id' => $moId]);
    $p = mo_progress($moId);
    if (in_array($mo['status'], ['released', 'in_progress'], true) && $p['planned'] > 0 && $p['fg'] + $p['rejected'] >= $p['planned'])
        $pdo->prepare("UPDATE manufacturing_orders SET status = 'completed', completed_at = NOW() WHERE id = :id")->execute([':id' => $moId]);
}

/** Close a finished order: any WIP cost not yet moved to finished goods is settled as a production loss. */
function mo_close(int $moId, string $note = ''): void
{
    mfg_tx(function (PDO $pdo) use ($moId, $note) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo || !in_array($mo['status'], ['in_progress', 'completed'], true)) throw new RuntimeException('Only orders in production or completed can be closed.');
        $c = mo_cost_summary($moId);
        $resid = round2($c['actual_total'] - (float) $mo['cost_transferred']);
        if ($resid > 0.009) {
            post_journal($pdo, app_today(), "Production loss on closing {$mo['mo_no']}", 'mo', $moId, $mo['mo_no'], [['5100', $resid, 0], ['1210', 0, $resid]]);
            $pdo->prepare('UPDATE manufacturing_orders SET cost_transferred = cost_transferred + :r WHERE id = :id')->execute([':r' => $resid, ':id' => $moId]);
        }
        $pdo->prepare("UPDATE manufacturing_orders SET status = 'closed', completed_at = COALESCE(completed_at, NOW()) WHERE id = :id")->execute([':id' => $moId]);
        log_activity('mo_close', $mo['mo_no'] . ' closed' . ($resid > 0.009 ? ' · unabsorbed cost ' . format_money($resid) . ' written off' : '') . ($note ? ' · ' . $note : ''), 'mo', $moId);
    });
}

// =====================================================================
// MATERIAL REQUIREMENT PLANNING
// =====================================================================

/** Net material requirements across open orders (and optionally drafts) vs stock and incoming purchases. */
function mrp_calculate(array $moIds = [], bool $includeDrafts = true): array
{
    $w = $moIds ? 'mo.id IN (' . implode(',', array_map('intval', $moIds)) . ')' : "mo.status IN ('released','in_progress'" . ($includeDrafts ? ",'draft'" : '') . ')';
    $mos = mfg_fetch("SELECT mo.* FROM manufacturing_orders mo WHERE $w ORDER BY mo.due_date");
    $mat = [];
    foreach ($mos as $mo) {
        if ($mo['status'] === 'draft') {
            $req = bom_explode((int) $mo['bom_id'], mfg_fetch('SELECT product_id, qty FROM mo_lines WHERE mo_id = :id', [':id' => $mo['id']]));
            $needs = array_map(fn($r) => ['qty' => $r['qty'], 'row' => $r['material']], $req);
        } else {
            $needs = [];
            foreach (mo_material_status((int) $mo['id']) as $r) if ($r['to_issue'] > 0) $needs[$r['material_id']] = ['qty' => $r['to_issue'], 'row' => $r];
        }
        foreach ($needs as $mid => $n) {
            $mat[$mid] ??= ['material_id' => $mid, 'required' => 0.0, 'orders' => [], 'needed_by' => null];
            $mat[$mid]['required'] += $n['qty'];
            $mat[$mid]['orders'][] = $mo['mo_no'] . ' (' . fmt_qty($n['qty']) . ')';
            $by = $mo['start_date'] ?: $mo['due_date'];
            if ($by && (!$mat[$mid]['needed_by'] || $by < $mat[$mid]['needed_by'])) $mat[$mid]['needed_by'] = $by;
        }
    }
    $out = [];
    foreach ($mat as $mid => $r) {
        $m = mfg_row('SELECT p.*, s.name AS supplier_name FROM products p LEFT JOIN suppliers s ON s.id = p.preferred_supplier_id WHERE p.id = :id', [':id' => $mid]);
        $onHand = material_on_hand($mid);
        // Stock already promised to other orders that are NOT part of this calculation must not be counted as free.
        $reservedOutside = $moIds ? material_allocated($mid) - (float) mfg_val("SELECT COALESCE(SUM(GREATEST(mm.qty_required - mm.qty_issued + mm.qty_returned,0)),0) FROM mo_materials mm WHERE mm.material_id = :m AND mm.mo_id IN (" . implode(',', array_map('intval', $moIds)) . ")", [':m' => $mid]) : 0;
        $available = max(0, $onHand - max(0, $reservedOutside));
        $onOrder = material_on_order($mid);
        $short = max(0, round($r['required'] - $available - $onOrder, 3));
        $lastSup = $m['preferred_supplier_id'] ?: mfg_val('SELECT po.supplier_id FROM purchase_order_items poi JOIN purchase_orders po ON po.id = poi.po_id WHERE poi.product_id = :p ORDER BY po.id DESC LIMIT 1', [':p' => $mid]);
        $out[] = ['material_id' => $mid, 'code' => $m['code'], 'name' => $m['name'], 'unit' => $m['base_unit'], 'group' => $m['material_group'], 'required' => round($r['required'], 3), 'on_hand' => $onHand, 'available' => round($available, 3),
            'on_order' => $onOrder, 'shortage' => $short, 'cost' => (float) $m['avg_cost'], 'value' => round2($short * (float) $m['avg_cost']), 'supplier_id' => $lastSup ? (int) $lastSup : null, 'lead_time' => (int) $m['lead_time_days'],
            'needed_by' => $r['needed_by'], 'orders' => $r['orders'], 'status' => $short > 0 ? 'short' : ($onHand + 0.0004 < $r['required'] ? 'on_order' : 'ok')];
    }
    usort($out, fn($a, $b) => [$b['shortage'] > 0, $a['group'], $a['name']] <=> [$a['shortage'] > 0, $b['group'], $b['name']]);
    return $out;
}

/** Create draft purchase orders (one per supplier) from MRP shortages. $rows: [material_id => qty]. Returns PO ids. */
function mrp_create_pos(array $rows, ?int $warehouseId = null): array
{
    $bySup = [];
    foreach ($rows as $mid => $qty) {
        $qty = round((float) $qty, 3); if ($qty <= 0) continue;
        $m = mfg_row('SELECT p.*, (SELECT po.supplier_id FROM purchase_order_items poi JOIN purchase_orders po ON po.id = poi.po_id WHERE poi.product_id = p.id ORDER BY po.id DESC LIMIT 1) AS last_sup FROM products p WHERE p.id = :id', [':id' => (int) $mid]);
        $sup = (int) ($m['preferred_supplier_id'] ?: $m['last_sup']);
        if (!$sup) throw new RuntimeException($m['name'] . ' has no preferred supplier. Set one on the material first.');
        $bySup[$sup][] = ['product_id' => (int) $mid, 'pack_name' => $m['base_unit'], 'pack_factor' => 1, 'pack_qty' => $qty, 'unit_cost' => (float) $m['avg_cost'], 'lead' => (int) $m['lead_time_days']];
    }
    if (!$bySup) throw new RuntimeException('Nothing to order.');
    $wh = $warehouseId ?: (int) mfg_val("SELECT id FROM warehouses WHERE type = 'raw' AND is_active = 1 ORDER BY id LIMIT 1");
    $ids = [];
    foreach ($bySup as $sup => $items) {
        $lead = max(array_column($items, 'lead')) ?: 7;
        $ids[] = po_save(null, ['supplier_id' => $sup, 'warehouse_id' => $wh, 'order_date' => app_today(), 'expected_date' => date('Y-m-d', strtotime(app_today() . " +$lead days")), 'notes' => 'Raised from material requirement planning'], $items);
    }
    log_activity('mrp_create_po', count($ids) . ' draft purchase order(s) raised from MRP shortages', 'purchase_order', $ids[0] ?? null);
    return $ids;
}

// =====================================================================
// MATERIAL ISSUE & RETURN (stores → production)
// =====================================================================

function material_issue(int $moId, array $lines, ?string $note = null, ?int $cuttingId = null, ?string $date = null): int
{
    return mfg_tx(function (PDO $pdo) use ($moId, $lines, $note, $cuttingId, $date) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo || !in_array($mo['status'], ['released', 'in_progress'], true)) throw new RuntimeException('Materials can only be issued to a released manufacturing order.');
        $date = $date ?: app_today();
        $no = next_no('issue', 'MI');
        $pdo->prepare('INSERT INTO material_issues (issue_no, mo_id, kind, warehouse_id, cutting_id, issue_date, note, created_by) VALUES (:n,:m,\'issue\',:w,:c,:d,:no,:u)')
            ->execute([':n' => $no, ':m' => $moId, ':w' => (int) ($mo['rm_warehouse_id'] ?: 0), ':c' => $cuttingId, ':d' => $date, ':no' => $note ?: null, ':u' => current_user()['id'] ?? null]);
        $iid = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO material_issue_items (issue_id, material_id, roll_id, qty, unit_cost) VALUES (:i,:m,:r,:q,:c)');
        $total = 0.0; $n = 0; $names = [];
        foreach ($lines as $l) {
            $mid = (int) $l['material_id']; $q = round((float) $l['qty'], 3); $roll = !empty($l['roll_id']) ? (int) $l['roll_id'] : null;
            if ($q <= 0) continue;
            $mm = mfg_row('SELECT mm.*, m.name, m.base_unit, m.avg_cost FROM mo_materials mm JOIN products m ON m.id = mm.material_id WHERE mm.mo_id = :o AND mm.material_id = :m FOR UPDATE', [':o' => $moId, ':m' => $mid]);
            if (!$mm) throw new RuntimeException('That material is not on this order\'s bill of materials.');
            if ($roll) {
                $r = mfg_row('SELECT * FROM fabric_rolls WHERE id = :id FOR UPDATE', [':id' => $roll]);
                if (!$r || (int) $r['material_id'] !== $mid) throw new RuntimeException('The selected fabric roll does not match the material.');
                if ($r['status'] === 'quarantine') throw new RuntimeException("Roll {$r['roll_no']} is quarantined and cannot be issued.");
                if ($q > (float) $r['remaining_m'] + 0.004) throw new RuntimeException("Roll {$r['roll_no']} has only " . fmt_qty($r['remaining_m']) . ' m left.');
                $rem = round((float) $r['remaining_m'] - $q, 2);
                $pdo->prepare('UPDATE fabric_rolls SET remaining_m = :r, status = :s WHERE id = :id')->execute([':r' => $rem, ':s' => $rem <= 0.004 ? 'consumed' : 'available', ':id' => $roll]);
            }
            $wh = $roll && $r['warehouse_id'] ? (int) $r['warehouse_id'] : material_store($mid, $q);
            $cost = (float) $mm['avg_cost'];
            stock_move($pdo, ['product_id' => $mid, 'warehouse_id' => $wh, 'qty' => -$q, 'type' => 'production_issue', 'ref_type' => 'material_issue', 'ref_id' => $iid, 'ref_no' => $no, 'unit_cost' => $cost, 'note' => $mo['mo_no'] . ($roll ? ' · roll ' . $r['roll_no'] : '')]);
            $ins->execute([':i' => $iid, ':m' => $mid, ':r' => $roll, ':q' => $q, ':c' => $cost]);
            $pdo->prepare('UPDATE mo_materials SET qty_issued = qty_issued + :q WHERE id = :id')->execute([':q' => $q, ':id' => $mm['id']]);
            $total += $q * $cost; $n++; $names[] = $mm['name'] . ' ' . fmt_qty($q) . ' ' . $mm['base_unit'];
            if (!$mo['rm_warehouse_id']) { $pdo->prepare('UPDATE material_issues SET warehouse_id = :w WHERE id = :i')->execute([':w' => $wh, ':i' => $iid]); $mo['rm_warehouse_id'] = $wh; }
        }
        if (!$n) throw new RuntimeException('Enter a quantity for at least one material.');
        $total = round2($total);
        $pdo->prepare('UPDATE material_issues SET total_cost = :t, warehouse_id = IF(warehouse_id = 0, :w, warehouse_id) WHERE id = :id')->execute([':t' => $total, ':w' => (int) $mo['rm_warehouse_id'], ':id' => $iid]);
        post_journal($pdo, $date, "Materials issued $no to {$mo['mo_no']}", 'material_issue', $iid, $no, [['1210', $total, 0], ['1200', 0, $total]]);
        mo_touch($pdo, $moId);
        log_activity('material_issue', "$no → {$mo['mo_no']} · " . implode(', ', array_slice($names, 0, 4)) . (count($names) > 4 ? '…' : '') . ' · ' . format_money($total), 'mo', $moId);
        return $iid;
    });
}

/** Return unused material from production to stores (weighted-average issue cost for that order). */
function material_return(int $moId, array $lines, ?string $note = null, ?int $cuttingId = null, ?string $date = null): int
{
    return mfg_tx(function (PDO $pdo) use ($moId, $lines, $note, $cuttingId, $date) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo) throw new RuntimeException('Manufacturing order not found.');
        $date = $date ?: app_today();
        $no = next_no('issue', 'MI');
        $pdo->prepare('INSERT INTO material_issues (issue_no, mo_id, kind, warehouse_id, cutting_id, issue_date, note, created_by) VALUES (:n,:m,\'return\',:w,:c,:d,:no,:u)')
            ->execute([':n' => $no, ':m' => $moId, ':w' => (int) ($mo['rm_warehouse_id'] ?: 0), ':c' => $cuttingId, ':d' => $date, ':no' => $note ?: 'Returned to stores', ':u' => current_user()['id'] ?? null]);
        $iid = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO material_issue_items (issue_id, material_id, roll_id, qty, unit_cost) VALUES (:i,:m,:r,:q,:c)');
        $total = 0.0; $n = 0;
        foreach ($lines as $l) {
            $mid = (int) $l['material_id']; $q = round((float) $l['qty'], 3); $roll = !empty($l['roll_id']) ? (int) $l['roll_id'] : null;
            if ($q <= 0) continue;
            $mm = mfg_row('SELECT * FROM mo_materials WHERE mo_id = :o AND material_id = :m FOR UPDATE', [':o' => $moId, ':m' => $mid]);
            if (!$mm) throw new RuntimeException('That material is not on this order.');
            $net = (float) $mm['qty_issued'] - (float) $mm['qty_returned'];
            if ($q > $net + 0.0004) throw new RuntimeException('You cannot return more than was issued (' . fmt_qty($net) . ').');
            $avg = (float) mfg_val("SELECT COALESCE(SUM(i.qty * i.unit_cost) / NULLIF(SUM(i.qty),0), 0) FROM material_issue_items i JOIN material_issues h ON h.id = i.issue_id WHERE h.mo_id = :o AND h.kind = 'issue' AND i.material_id = :m", [':o' => $moId, ':m' => $mid]);
            $wh = (int) ($roll ? mfg_val('SELECT warehouse_id FROM fabric_rolls WHERE id = :id', [':id' => $roll]) : 0) ?: (int) $mo['rm_warehouse_id'] ?: (int) mfg_val("SELECT id FROM warehouses WHERE type IN ('raw','trims') ORDER BY id LIMIT 1");
            update_avg_cost($pdo, $mid, $q, $avg);
            stock_move($pdo, ['product_id' => $mid, 'warehouse_id' => $wh, 'qty' => $q, 'type' => 'production_return', 'ref_type' => 'material_issue', 'ref_id' => $iid, 'ref_no' => $no, 'unit_cost' => $avg, 'note' => $mo['mo_no']]);
            if ($roll) { $pdo->prepare("UPDATE fabric_rolls SET remaining_m = remaining_m + :q, status = 'available' WHERE id = :id")->execute([':q' => $q, ':id' => $roll]); }
            $ins->execute([':i' => $iid, ':m' => $mid, ':r' => $roll, ':q' => $q, ':c' => $avg]);
            $pdo->prepare('UPDATE mo_materials SET qty_returned = qty_returned + :q WHERE id = :id')->execute([':q' => $q, ':id' => $mm['id']]);
            $total += $q * $avg; $n++;
        }
        if (!$n) throw new RuntimeException('Enter a quantity to return.');
        $total = round2($total);
        $pdo->prepare('UPDATE material_issues SET total_cost = :t, warehouse_id = IF(warehouse_id = 0, :w, warehouse_id) WHERE id = :id')->execute([':t' => $total, ':w' => (int) ($mo['rm_warehouse_id'] ?: 1), ':id' => $iid]);
        post_journal($pdo, $date, "Materials returned $no from {$mo['mo_no']}", 'material_issue', $iid, $no, [['1200', $total, 0], ['1210', 0, $total]]);
        log_activity('material_return', "$no ← {$mo['mo_no']} · " . format_money($total) . ($note ? ' · ' . $note : ''), 'mo', $moId);
        return $iid;
    });
}

// =====================================================================
// FABRIC ROLLS
// =====================================================================

function roll_register(array $d): int
{
    $mid = (int) $d['material_id']; $len = round((float) $d['length_m'], 2);
    if (!$mid || $len <= 0) throw new RuntimeException('Choose the fabric and enter the roll length.');
    $m = mfg_row('SELECT * FROM products WHERE id = :id AND item_type = \'material\'', [':id' => $mid]);
    if (!$m) throw new RuntimeException('Fabric not found.');
    $no = trim((string) ($d['roll_no'] ?? '')) ?: ('R-' . strtoupper(substr(preg_replace('/[^A-Z0-9]/i', '', $m['code']), 0, 8)) . '-' . str_pad((string) ((int) mfg_val('SELECT COUNT(*) FROM fabric_rolls WHERE material_id = :m', [':m' => $mid]) + 1), 3, '0', STR_PAD_LEFT));
    if (mfg_val('SELECT COUNT(*) FROM fabric_rolls WHERE roll_no = :n', [':n' => $no])) throw new RuntimeException("Roll number $no already exists.");
    db()->prepare('INSERT INTO fabric_rolls (roll_no, material_id, grn_id, supplier_id, lot_no, shade, width_cm, length_m, remaining_m, warehouse_id, status) VALUES (:n,:m,:g,:s,:l,:sh,:w,:len,:len2,:wh,:st)')
        ->execute([':n' => $no, ':m' => $mid, ':g' => $d['grn_id'] ?: null, ':s' => $d['supplier_id'] ?: null, ':l' => $d['lot_no'] ?: null, ':sh' => $d['shade'] ?: null, ':w' => $d['width_cm'] ?: $m['width_cm'], ':len' => $len, ':len2' => $len, ':wh' => $d['warehouse_id'] ?: null, ':st' => ($d['status'] ?? 'available')]);
    $id = (int) db()->lastInsertId();
    log_activity('roll_register', "Fabric roll $no · {$m['name']} · " . fmt_qty($len) . ' m' . (!empty($d['lot_no']) ? ' · lot ' . $d['lot_no'] : ''), 'fabric_roll', $id);
    return $id;
}

/** Failed incoming fabric is split off the newest rolls of that delivery into a quarantined roll, so roll balances keep matching stock. */
function roll_quarantine(PDO $pdo, int $materialId, ?int $grnId, float $metres, string $ref): void
{
    $m = mfg_row('SELECT * FROM products WHERE id = :id', [':id' => $materialId]);
    if (!$m || $m['material_group'] !== 'fabric') return;
    $rolls = mfg_fetch("SELECT * FROM fabric_rolls WHERE material_id = :m AND status = 'available' AND remaining_m > 0" . ($grnId ? ' AND grn_id = ' . (int) $grnId : '') . ' ORDER BY id DESC', [':m' => $materialId]);
    $left = round($metres, 2); $first = null; $taken = 0.0;
    foreach ($rolls as $r) {
        if ($left <= 0.004) break;
        $t = min($left, (float) $r['remaining_m']);
        $pdo->prepare('UPDATE fabric_rolls SET remaining_m = :r, status = :s WHERE id = :id')->execute([':r' => round((float) $r['remaining_m'] - $t, 2), ':s' => (float) $r['remaining_m'] - $t <= 0.004 ? 'consumed' : 'available', ':id' => $r['id']]);
        $first ??= $r; $taken += $t; $left = round($left - $t, 2);
    }
    if ($first && $taken > 0) {
        $pdo->prepare("INSERT INTO fabric_rolls (roll_no, material_id, grn_id, supplier_id, lot_no, shade, width_cm, length_m, remaining_m, warehouse_id, status) VALUES (:n,:m,:g,:s,:l,'Failed shade check',:w,:len,:len2,:wh,'quarantine')")
            ->execute([':n' => 'Q-' . $ref . '-' . $first['id'], ':m' => $materialId, ':g' => $first['grn_id'], ':s' => $first['supplier_id'], ':l' => $first['lot_no'], ':w' => $first['width_cm'], ':len' => round($taken, 2), ':len2' => round($taken, 2), ':wh' => $first['warehouse_id']]);
    }
}

function rolls_available(int $materialId): array
{
    return mfg_fetch("SELECT fr.*, wh.name AS wh_name FROM fabric_rolls fr LEFT JOIN warehouses wh ON wh.id = fr.warehouse_id WHERE fr.material_id = :m AND fr.remaining_m > 0.004 AND fr.status = 'available' ORDER BY fr.created_at, fr.id", [':m' => $materialId]);
}

// =====================================================================
// FABRIC CUTTING
// =====================================================================

function fabric_materials(int $moId): array
{
    return mfg_fetch("SELECT mm.*, m.name, m.code, m.base_unit FROM mo_materials mm JOIN products m ON m.id = mm.material_id WHERE mm.mo_id = :id AND m.material_group = 'fabric'", [':id' => $moId]);
}

function cutting_create(int $moId, ?string $table, ?string $marker, ?string $notes): int
{
    return mfg_tx(function (PDO $pdo) use ($moId, $table, $marker, $notes) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo || !in_array($mo['status'], ['released', 'in_progress'], true)) throw new RuntimeException('Create cutting orders only for released manufacturing orders.');
        $open = mfg_fetch("SELECT ml.id, ml.qty, ml.qty_cut + COALESCE((SELECT SUM(cs.qty_required - cs.qty_cut) FROM cutting_sizes cs JOIN cutting_orders co ON co.id = cs.cutting_id WHERE cs.mo_line_id = ml.id AND co.status IN ('open','fabric_issued')),0) AS covered, ml.product_id
            FROM mo_lines ml WHERE ml.mo_id = :id", [':id' => $moId]);
        $sizes = []; $planLines = [];
        foreach ($open as $l) { $need = (int) $l['qty'] - (int) $l['covered']; if ($need > 0) { $sizes[] = [(int) $l['id'], $need]; $planLines[] = ['product_id' => $l['product_id'], 'qty' => $need]; } }
        if (!$sizes) throw new RuntimeException('Every size on this order is already covered by a cutting order.');
        $plan = 0.0;
        $req = bom_explode((int) $mo['bom_id'], $planLines);
        foreach ($req as $mid => $r) if (($r['material']['material_group'] ?? '') === 'fabric') $plan += $r['qty'];
        $no = next_no('cutting', 'CUT');
        $pdo->prepare('INSERT INTO cutting_orders (co_no, mo_id, table_no, marker_ref, planned_fabric, notes, created_by) VALUES (:n,:m,:t,:mk,:p,:no,:u)')
            ->execute([':n' => $no, ':m' => $moId, ':t' => $table ?: null, ':mk' => $marker ?: null, ':p' => round($plan, 3), ':no' => $notes ?: null, ':u' => current_user()['id'] ?? null]);
        $id = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO cutting_sizes (cutting_id, mo_line_id, qty_required) VALUES (:c,:l,:q)');
        foreach ($sizes as [$lid, $q]) $ins->execute([':c' => $id, ':l' => $lid, ':q' => $q]);
        log_activity('cutting_create', "$no for {$mo['mo_no']} · planned fabric " . fmt_qty($plan) . ' m', 'cutting_order', $id);
        return $id;
    });
}

/** Issue fabric rolls to the cutting table. $rolls: [roll_id => metres]. */
function cutting_issue_fabric(int $cutId, array $rolls): void
{
    mfg_tx(function (PDO $pdo) use ($cutId, $rolls) {
        $co = mfg_row('SELECT * FROM cutting_orders WHERE id = :id FOR UPDATE', [':id' => $cutId]);
        if (!$co || !in_array($co['status'], ['open', 'fabric_issued'], true)) throw new RuntimeException('Fabric can only be issued to an open cutting order.');
        $lines = []; $tot = 0.0;
        foreach ($rolls as $rid => $m) {
            $m = round((float) $m, 2); if ($m <= 0) continue;
            $r = mfg_row('SELECT * FROM fabric_rolls WHERE id = :id', [':id' => (int) $rid]);
            if (!$r) throw new RuntimeException('Roll not found.');
            $lines[] = ['material_id' => (int) $r['material_id'], 'qty' => $m, 'roll_id' => (int) $rid]; $tot += $m;
        }
        if (!$lines) throw new RuntimeException('Select at least one fabric roll and enter the metres to issue.');
        material_issue((int) $co['mo_id'], $lines, 'Fabric to cutting ' . $co['co_no'], $cutId);
        $ins = $pdo->prepare('INSERT INTO cutting_rolls (cutting_id, roll_id, issued_m) VALUES (:c,:r,:m)');
        foreach ($lines as $l) $ins->execute([':c' => $cutId, ':r' => $l['roll_id'], ':m' => $l['qty']]);
        $pdo->prepare("UPDATE cutting_orders SET status = 'fabric_issued', issued_fabric = issued_fabric + :t WHERE id = :id")->execute([':t' => $tot, ':id' => $cutId]);
        log_activity('cutting_issue', $co['co_no'] . ' · ' . count($lines) . ' roll(s) issued · ' . fmt_qty($tot) . ' m', 'cutting_order', $cutId);
    });
}

/**
 * Record the cutting result. $sizeQty: [cutting_size_id => qty cut]; $used: [cutting_roll_id => metres actually used]
 * (the rest of each roll goes back to stores); creates bundles.
 */
function cutting_record(int $cutId, array $sizeQty, array $used, int $workers, float $hours, int $bundleSize, ?string $date = null): void
{
    mfg_tx(function (PDO $pdo) use ($cutId, $sizeQty, $used, $workers, $hours, $bundleSize, $date) {
        $co = mfg_row('SELECT * FROM cutting_orders WHERE id = :id FOR UPDATE', [':id' => $cutId]);
        if (!$co || $co['status'] !== 'fabric_issued') throw new RuntimeException('Issue fabric to this cutting order first.');
        $date = $date ?: app_today();
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id', [':id' => $co['mo_id']]);
        $consumed = 0.0; $ret = [];
        foreach (mfg_fetch('SELECT cr.*, fr.material_id, fr.roll_no FROM cutting_rolls cr JOIN fabric_rolls fr ON fr.id = cr.roll_id WHERE cr.cutting_id = :c', [':c' => $cutId]) as $cr) {
            $u = round((float) ($used[$cr['id']] ?? $cr['issued_m']), 2);
            if ($u < 0 || $u > (float) $cr['issued_m'] + 0.004) throw new RuntimeException("Roll {$cr['roll_no']}: used metres cannot exceed the " . fmt_qty($cr['issued_m']) . ' m issued.');
            $back = round((float) $cr['issued_m'] - $u, 2);
            $pdo->prepare('UPDATE cutting_rolls SET used_m = :u, returned_m = :r WHERE id = :id')->execute([':u' => $u, ':r' => $back, ':id' => $cr['id']]);
            $consumed += $u;
            if ($back > 0.004) $ret[] = ['material_id' => (int) $cr['material_id'], 'qty' => $back, 'roll_id' => (int) $cr['roll_id']];
        }
        if ($ret) material_return((int) $co['mo_id'], $ret, 'Unused fabric back from ' . $co['co_no'], $cutId, $date);
        $totalCut = 0; $seq = (int) mfg_val('SELECT COUNT(*) FROM bundles WHERE mo_id = :m', [':m' => $co['mo_id']]);
        $bundleSize = max(1, $bundleSize ?: 50);
        foreach (mfg_fetch('SELECT * FROM cutting_sizes WHERE cutting_id = :c', [':c' => $cutId]) as $cs) {
            $q = max(0, (int) ($sizeQty[$cs['id']] ?? 0));
            if ($q > (int) round($cs['qty_required'] * 1.05) + 5) throw new RuntimeException('Cut quantity is far above what the order needs. Check the size-wise numbers.');
            $pdo->prepare('UPDATE cutting_sizes SET qty_cut = :q WHERE id = :id')->execute([':q' => $q, ':id' => $cs['id']]);
            $pdo->prepare('UPDATE mo_lines SET qty_cut = qty_cut + :q WHERE id = :id')->execute([':q' => $q, ':id' => $cs['mo_line_id']]);
            $totalCut += $q;
            for ($left = $q; $left > 0; $left -= $bundleSize) {
                $seq++;
                $pdo->prepare('INSERT INTO bundles (bundle_no, mo_id, mo_line_id, cutting_id, qty) VALUES (:n,:m,:l,:c,:q)')
                    ->execute([':n' => sprintf('%s-B%03d', $mo['mo_no'], $seq), ':m' => $co['mo_id'], ':l' => $cs['mo_line_id'], ':c' => $cutId, ':q' => min($bundleSize, $left)]);
            }
        }
        if ($totalCut <= 0) throw new RuntimeException('Enter the cut quantity for at least one size.');
        $pdo->prepare("UPDATE cutting_orders SET status = 'cut', consumed_fabric = :c, returned_fabric = :r, workers = :w, hours = :h, cut_date = :d WHERE id = :id")
            ->execute([':c' => round($consumed, 3), ':r' => round((float) $co['issued_fabric'] - $consumed, 3), ':w' => $workers, ':h' => $hours, ':d' => $date, ':id' => $cutId]);
        cost_from_labour($pdo, (int) $co['mo_id'], 'cutting', $cutId, $date, $workers, $hours, null, 'Cutting ' . $co['co_no']);
        mo_touch($pdo, (int) $co['mo_id']);
        $var = $consumed - (float) $co['planned_fabric'];
        log_activity('cutting_record', $co['co_no'] . ' · cut ' . number_format($totalCut) . ' pcs · fabric used ' . fmt_qty($consumed) . ' m vs planned ' . fmt_qty($co['planned_fabric']) . ' m (' . ($var >= 0 ? '+' : '') . fmt_qty($var) . ' m)', 'cutting_order', $cutId);
    });
}

function cutting_transfer(int $cutId): void
{
    mfg_tx(function (PDO $pdo) use ($cutId) {
        $co = mfg_row('SELECT * FROM cutting_orders WHERE id = :id FOR UPDATE', [':id' => $cutId]);
        if (!$co || $co['status'] !== 'cut') throw new RuntimeException('Only a completed cutting order can be transferred to sewing.');
        $pdo->prepare("UPDATE bundles SET status = 'at_sewing' WHERE cutting_id = :c AND status = 'cut'")->execute([':c' => $cutId]);
        $pdo->prepare("UPDATE cutting_orders SET status = 'transferred' WHERE id = :id")->execute([':id' => $cutId]);
        $n = (int) mfg_val('SELECT COALESCE(SUM(qty),0) FROM bundles WHERE cutting_id = :c', [':c' => $cutId]);
        log_activity('cutting_transfer', $co['co_no'] . ' · ' . number_format($n) . ' pcs in bundles transferred to sewing', 'cutting_order', $cutId);
    });
}

// =====================================================================
// COSTING ENTRIES (labour / overhead applied to a manufacturing order)
// =====================================================================

function labour_rate(?int $lineId = null): float
{
    $std = (float) setting('std_labour_rate_hour', '160');
    if (!$lineId) return $std;
    $avg = (float) mfg_val("SELECT AVG((basic_salary + allowance) / (" . (float) setting('working_days_month', '26') . " * " . (float) setting('working_hours_day', '8') . ")) FROM employees WHERE line_id = :l AND status = 'active'", [':l' => $lineId]);
    return $avg > 0 ? round($avg, 2) : $std;
}

/** Add a labour (+ overhead) cost entry from worker-hours and post it Dr WIP / Cr applied accounts. */
function cost_from_labour(PDO $pdo, int $moId, string $source, int $sourceId, string $date, int $workers, float $hours, ?int $lineId, string $note): array
{
    $wh = $workers * $hours;
    $lab = round2($wh * labour_rate($lineId)); $ovh = round2($wh * (float) setting('overhead_rate_hour', '95'));
    if ($lab > 0) cost_entry_add($pdo, $moId, 'labour', $source, $sourceId, $date, $lab, $note);
    if ($ovh > 0) cost_entry_add($pdo, $moId, 'overhead', $source, $sourceId, $date, $ovh, $note);
    return [$lab, $ovh];
}

function cost_entry_add(PDO $pdo, int $moId, string $kind, string $source, ?int $sourceId, string $date, float $amount, string $note): int
{
    $mo = mfg_row('SELECT mo_no FROM manufacturing_orders WHERE id = :id', [':id' => $moId]);
    $pdo->prepare('INSERT INTO mo_cost_entries (mo_id, kind, source, source_id, entry_date, amount, note, created_by) VALUES (:m,:k,:s,:si,:d,:a,:n,:u)')
        ->execute([':m' => $moId, ':k' => $kind, ':s' => $source, ':si' => $sourceId, ':d' => $date, ':a' => $amount, ':n' => $note, ':u' => current_user()['id'] ?? null]);
    $id = (int) $pdo->lastInsertId();
    post_journal($pdo, $date, ucfirst($kind) . ' applied · ' . $mo['mo_no'] . ' · ' . $note, 'mo_cost', $id, $mo['mo_no'], [['1210', $amount, 0], [$kind === 'labour' ? '5390' : '5490', 0, $amount]]);
    return $id;
}

/** Reverse all cost entries of a source (used when a production record is edited). */
function cost_entries_reverse(PDO $pdo, string $source, int $sourceId): void
{
    foreach (mfg_fetch('SELECT e.*, mo.mo_no FROM mo_cost_entries e JOIN manufacturing_orders mo ON mo.id = e.mo_id WHERE e.source = :s AND e.source_id = :i', [':s' => $source, ':i' => $sourceId]) as $e) {
        post_journal($pdo, app_today(), 'Reversal · ' . $e['note'], 'mo_cost', (int) $e['id'], $e['mo_no'], [[$e['kind'] === 'labour' ? '5390' : '5490', (float) $e['amount'], 0], ['1210', 0, (float) $e['amount']]]);
        $pdo->prepare('DELETE FROM mo_cost_entries WHERE id = :id')->execute([':id' => $e['id']]);
    }
}

// =====================================================================
// PRODUCTION EXECUTION & WIP
// =====================================================================

function production_log_add(array $d): int
{
    return mfg_tx(function (PDO $pdo) use ($d) {
        $d += ['shift' => 'day', 'hour_from' => null, 'hour_to' => null, 'target_qty' => 0, 'delay_reason' => null, 'note' => null, 'downtime_min' => 0, 'log_date' => null];
        $moId = (int) $d['mo_id']; $lineId = (int) $d['line_id'];
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo || !in_array($mo['status'], ['released', 'in_progress'], true)) throw new RuntimeException('Output can only be recorded against an order that is released or in production.');
        $line = mfg_row('SELECT * FROM production_lines WHERE id = :id', [':id' => $lineId]);
        if (!$line) throw new RuntimeException('Choose the production line.');
        $in = max(0, (int) ($d['qty_input'] ?? 0)); $out = max(0, (int) ($d['qty_output'] ?? 0)); $rw = max(0, (int) ($d['qty_rework'] ?? 0));
        if ($in + $out + $rw === 0) throw new RuntimeException('Enter the pieces loaded or completed.');
        $p = mo_progress($moId);
        if ($in > $p['awaiting_sewing']) throw new RuntimeException('Only ' . number_format($p['awaiting_sewing']) . ' pcs are waiting at sewing. Transfer more cut bundles from the cutting department first.');
        if ($out > $p['in_sewing'] + $in) throw new RuntimeException('Output (' . number_format($out) . ') is more than the pieces on the line (' . number_format($p['in_sewing'] + $in) . ').');
        $workers = max(0, (int) ($d['workers'] ?? 0)); $hours = max(0, (float) ($d['hours'] ?? 0));
        $date = $d['log_date'] ?: app_today();
        $target = (int) ($d['target_qty'] ?? 0) ?: ($line['daily_target'] ? (int) round($line['daily_target'] * min(1, $hours / max(1, (float) $line['working_hours']))) : 0);
        $pdo->prepare('INSERT INTO production_logs (log_date, shift, hour_from, hour_to, mo_id, line_id, qty_input, qty_output, qty_rework, target_qty, workers, hours, downtime_min, delay_reason, note, created_by)
                       VALUES (:d,:sh,:hf,:ht,:m,:l,:i,:o,:r,:t,:w,:h,:dt,:dr,:n,:u)')
            ->execute([':d' => $date, ':sh' => $d['shift'] ?? 'day', ':hf' => $d['hour_from'] ?: null, ':ht' => $d['hour_to'] ?: null, ':m' => $moId, ':l' => $lineId, ':i' => $in, ':o' => $out, ':r' => $rw, ':t' => $target, ':w' => $workers, ':h' => $hours,
                ':dt' => (int) ($d['downtime_min'] ?? 0), ':dr' => $d['delay_reason'] ?: null, ':n' => $d['note'] ?: null, ':u' => current_user()['id'] ?? null]);
        $id = (int) $pdo->lastInsertId();
        [$lab, $ovh] = cost_from_labour($pdo, $moId, 'production_log', $id, $date, $workers, $hours, $lineId, "Sewing {$line['code']} " . $date);
        $pdo->prepare('UPDATE production_logs SET labour_cost = :l, overhead_cost = :o WHERE id = :id')->execute([':l' => $lab, ':o' => $ovh, ':id' => $id]);
        bundles_sync($pdo, $moId, $lineId);
        mo_touch($pdo, $moId);
        log_activity('production_log', "{$mo['mo_no']} · {$line['code']} · $date · in $in / out $out / rework $rw" . ($target ? " · target $target (" . round($out / max(1, $target) * 100) . '%)' : ''), 'mo', $moId);
        return $id;
    });
}

/** Correct a production record. The change is written to the audit log with before / after values. */
function production_log_update(int $logId, array $d): void
{
    mfg_tx(function (PDO $pdo) use ($logId, $d) {
        $old = mfg_row('SELECT * FROM production_logs WHERE id = :id FOR UPDATE', [':id' => $logId]);
        if (!$old) throw new RuntimeException('Record not found.');
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id', [':id' => $old['mo_id']]);
        if (!in_array($mo['status'], ['released', 'in_progress', 'completed'], true)) throw new RuntimeException('This order is closed — records can no longer be changed.');
        $in = max(0, (int) $d['qty_input']); $out = max(0, (int) $d['qty_output']); $rw = max(0, (int) $d['qty_rework']);
        $workers = max(0, (int) $d['workers']); $hours = max(0, (float) $d['hours']);
        $p = mo_progress((int) $old['mo_id']);
        if ($p['sew_in'] - (int) $old['qty_input'] + $in > $p['to_sewing']) throw new RuntimeException('Loaded pieces would exceed what was transferred to sewing.');
        if ($p['sewn'] - (int) $old['qty_output'] + $out > $p['sew_in'] - (int) $old['qty_input'] + $in) throw new RuntimeException('Output would exceed the pieces loaded on the line.');
        $pdo->prepare('UPDATE production_logs SET qty_input=:i, qty_output=:o, qty_rework=:r, workers=:w, hours=:h, downtime_min=:dt, delay_reason=:dr, note=:n WHERE id=:id')
            ->execute([':i' => $in, ':o' => $out, ':r' => $rw, ':w' => $workers, ':h' => $hours, ':dt' => (int) $d['downtime_min'], ':dr' => $d['delay_reason'] ?: null, ':n' => $d['note'] ?: null, ':id' => $logId]);
        cost_entries_reverse($pdo, 'production_log', $logId);
        [$lab, $ovh] = cost_from_labour($pdo, (int) $old['mo_id'], 'production_log', $logId, $old['log_date'], $workers, $hours, (int) $old['line_id'], 'Sewing (corrected) ' . $old['log_date']);
        $pdo->prepare('UPDATE production_logs SET labour_cost = :l, overhead_cost = :o WHERE id = :id')->execute([':l' => $lab, ':o' => $ovh, ':id' => $logId]);
        bundles_sync($pdo, (int) $old['mo_id'], (int) $old['line_id']);
        $ch = [];
        foreach (['qty_input' => $in, 'qty_output' => $out, 'qty_rework' => $rw, 'workers' => $workers] as $k => $v) if ((float) $old[$k] != (float) $v) $ch[] = str_replace('qty_', '', $k) . ' ' . $old[$k] . ' → ' . $v;
        if ((float) $old['hours'] != $hours) $ch[] = 'hours ' . (float) $old['hours'] . ' → ' . $hours;
        log_activity('production_log_edit', "{$mo['mo_no']} · record of {$old['log_date']} corrected" . ($ch ? ': ' . implode(', ', $ch) : ''), 'mo', (int) $old['mo_id']);
    });
}

/** Move bundles through "at sewing" → "sewing done" based on recorded input / output. */
function bundles_sync(PDO $pdo, int $moId, ?int $lineId = null): void
{
    $p = mfg_row('SELECT COALESCE(SUM(qty_input),0) i, COALESCE(SUM(qty_output),0) o FROM production_logs WHERE mo_id = :m', [':m' => $moId]);
    $cumIn = 0; $cumOut = 0;
    foreach (mfg_fetch("SELECT id, qty, status FROM bundles WHERE mo_id = :m AND status IN ('at_sewing','sewing_done') ORDER BY id", [':m' => $moId]) as $b) {
        $cumIn += (int) $b['qty'];
        $st = (int) $p['o'] >= $cumIn ? 'sewing_done' : 'at_sewing';
        $pdo->prepare('UPDATE bundles SET status = :s, line_id = COALESCE(:l, line_id) WHERE id = :id')->execute([':s' => $st, ':l' => (int) $p['i'] >= $cumIn ? $lineId : null, ':id' => $b['id']]);
    }
}

/** Planned vs actual for a production line over a period. */
function line_performance(string $from, string $to): array
{
    return mfg_fetch("SELECT pl.id, pl.code, pl.name, pl.daily_target, pl.workers_planned, COALESCE(SUM(l.qty_output),0) AS output, COALESCE(SUM(l.target_qty),0) AS target, COALESCE(SUM(l.qty_rework),0) AS rework,
        COALESCE(SUM(l.workers * l.hours),0) AS worker_hours, COALESCE(SUM(l.downtime_min),0) AS downtime, COUNT(DISTINCT l.log_date) AS days
        FROM production_lines pl LEFT JOIN production_logs l ON l.line_id = pl.id AND l.log_date BETWEEN :f AND :t WHERE pl.is_active = 1 AND pl.kind = 'sewing' GROUP BY pl.id ORDER BY pl.code", [':f' => $from, ':t' => $to]);
}

// =====================================================================
// QUALITY CONTROL
// =====================================================================

function qc_stages(): array
{
    return ['material' => ['Raw material', 'package-search'], 'cutting' => ['Cutting', 'scissors'], 'inline' => ['Inline (sewing)', 'scan-line'], 'final' => ['Final', 'badge-check']];
}

/**
 * Record an inspection. $d: stage, mo_id, line_id, grn_id, material_id, insp_date, qty_inspected, qty_passed, notes, aql_level, sample_size, accept_no, approve (bool)
 * $lines: [mo_line_id => ['inspected','passed']] (cutting / final). $defects: [ ['defect_type_id','qty','disposition'] ]
 */
function inspection_create(array $d, array $lines, array $defects): int
{
    $d += ['mo_id' => null, 'line_id' => null, 'grn_id' => null, 'material_id' => null, 'insp_date' => null, 'aql_level' => null, 'sample_size' => null, 'accept_no' => null, 'notes' => null, 'approve' => false];
    $stage = $d['stage'] ?? '';
    if (!isset(qc_stages()[$stage])) throw new RuntimeException('Choose the inspection stage.');
    if ($stage !== 'material' && !(int) ($d['mo_id'] ?? 0)) throw new RuntimeException('Choose the manufacturing order being inspected.');
    if ($stage === 'material' && !(int) ($d['material_id'] ?? 0)) throw new RuntimeException('Choose the material being inspected.');
    $lineRows = []; $insp = 0.0; $pass = 0.0;
    foreach ($lines as $lid => $q) {
        $i = max(0, (int) ($q['inspected'] ?? 0)); $p = max(0, (int) ($q['passed'] ?? 0));
        if ($i === 0 && $p === 0) continue;
        if ($p > $i) throw new RuntimeException('Passed quantity cannot be more than the quantity inspected.');
        $lineRows[(int) $lid] = [$i, $p]; $insp += $i; $pass += $p;
    }
    if (!$lineRows) { $insp = round((float) ($d['qty_inspected'] ?? 0), 3); $pass = round((float) ($d['qty_passed'] ?? 0), 3); }
    if ($insp <= 0) throw new RuntimeException('Enter the quantity inspected.');
    if ($pass > $insp + 0.0004) throw new RuntimeException('Passed quantity cannot be more than the quantity inspected.');
    $failed = round($insp - $pass, 3);
    $dsum = 0.0; $rework = 0.0; $reject = 0.0; $dl = [];
    foreach ($defects as $df) {
        $q = round((float) ($df['qty'] ?? 0), 3); $t = (int) ($df['defect_type_id'] ?? 0); if ($q <= 0 || !$t) continue;
        $disp = in_array($df['disposition'] ?? '', ['rework', 'reject', 'return_supplier', 'accept'], true) ? $df['disposition'] : 'rework';
        $dl[] = [$t, $q, $disp]; $dsum += $q;
        if ($disp === 'rework') $rework += $q; elseif ($disp === 'reject' || $disp === 'return_supplier') $reject += $q;
    }
    if ($failed > 0.0004 && !$dl) throw new RuntimeException('Record the defect type(s) for the failed quantity.');
    if ($dsum > $failed + 0.0004) throw new RuntimeException('Defects add up to ' . fmt_qty($dsum) . ' but only ' . fmt_qty($failed) . ' failed.');
    // Failed units not itemised go to rework by default.
    $rework += max(0, $failed - $dsum);
    return mfg_tx(function (PDO $pdo) use ($d, $stage, $lineRows, $insp, $pass, $failed, $rework, $reject, $dl) {
        $no = next_no('inspection', 'QC');
        $result = $failed <= 0.0004 ? 'pass' : (($pass / $insp) >= 0.95 ? 'conditional' : 'fail');
        $pdo->prepare('INSERT INTO inspections (insp_no, stage, mo_id, line_id, grn_id, material_id, insp_date, inspector_id, qty_inspected, qty_passed, qty_failed, qty_rework, qty_reject, aql_level, sample_size, accept_no, result, status, notes)
                       VALUES (:n,:st,:mo,:l,:g,:m,:d,:u,:qi,:qp,:qf,:rw,:rj,:aql,:ss,:an,:res,\'submitted\',:nt)')
            ->execute([':n' => $no, ':st' => $stage, ':mo' => $d['mo_id'] ?: null, ':l' => $d['line_id'] ?: null, ':g' => $d['grn_id'] ?: null, ':m' => $d['material_id'] ?: null, ':d' => $d['insp_date'] ?: app_today(), ':u' => current_user()['id'] ?? null,
                ':qi' => $insp, ':qp' => $pass, ':qf' => $failed, ':rw' => $rework, ':rj' => $reject, ':aql' => $d['aql_level'] ?: null, ':ss' => $d['sample_size'] ?: null, ':an' => $d['accept_no'] !== '' && $d['accept_no'] !== null ? $d['accept_no'] : null, ':res' => $result, ':nt' => $d['notes'] ?: null]);
        $id = (int) $pdo->lastInsertId();
        foreach ($lineRows as $lid => [$i, $p]) $pdo->prepare('INSERT INTO inspection_lines (inspection_id, mo_line_id, qty_inspected, qty_passed, qty_failed) VALUES (:i,:l,:qi,:qp,:qf)')->execute([':i' => $id, ':l' => $lid, ':qi' => $i, ':qp' => $p, ':qf' => $i - $p]);
        foreach ($dl as [$t, $q, $disp]) $pdo->prepare('INSERT INTO inspection_defects (inspection_id, defect_type_id, qty, disposition) VALUES (:i,:t,:q,:d)')->execute([':i' => $id, ':t' => $t, ':q' => $q, ':d' => $disp]);
        log_activity('inspection_create', "$no · " . qc_stages()[$stage][0] . ' · inspected ' . fmt_qty($insp) . ' · passed ' . fmt_qty($pass) . ' · failed ' . fmt_qty($failed) . ' (' . round($pass / $insp * 100, 1) . '% pass)', 'inspection', $id);
        if (!empty($d['approve']) && can('qc.approve')) inspection_approve($id);
        return $id;
    });
}

/** Approve an inspection: final-stage passes unlock packing; rejected raw material is moved to quarantine. */
function inspection_approve(int $id): void
{
    mfg_tx(function (PDO $pdo) use ($id) {
        $i = mfg_row('SELECT * FROM inspections WHERE id = :id FOR UPDATE', [':id' => $id]);
        if (!$i || $i['status'] !== 'submitted') throw new RuntimeException('This inspection is not awaiting approval.');
        if ($i['stage'] === 'final') {
            foreach (mfg_fetch('SELECT * FROM inspection_lines WHERE inspection_id = :i', [':i' => $id]) as $l) {
                $ml = mfg_row('SELECT * FROM mo_lines WHERE id = :id FOR UPDATE', [':id' => $l['mo_line_id']]);
                $room = (int) $ml['qty_finished'] - (int) $ml['qty_qc'];
                if ((int) $l['qty_passed'] > $room) throw new RuntimeException('More units passed than were finished for ' . mfg_val('SELECT CONCAT(size," ",colour) FROM products WHERE id = :p', [':p' => $ml['product_id']]) . '.');
                $pdo->prepare('UPDATE mo_lines SET qty_qc = qty_qc + :q WHERE id = :id')->execute([':q' => $l['qty_passed'], ':id' => $ml['id']]);
            }
            // Units that failed and were rejected (not reworkable) leave production for good.
            if ((float) $i['qty_reject'] > 0 && ($ln = mfg_fetch('SELECT * FROM inspection_lines WHERE inspection_id = :i AND qty_failed > 0', [':i' => $id]))) {
                $rejLeft = (int) round((float) $i['qty_reject']);
                foreach ($ln as $l) { $r = min($rejLeft, (int) $l['qty_failed']); if ($r > 0) { $pdo->prepare('UPDATE mo_lines SET qty_rejected = qty_rejected + :q WHERE id = :id')->execute([':q' => $r, ':id' => $l['mo_line_id']]); $rejLeft -= $r; } }
            }
        }
        if ($i['stage'] === 'material' && (float) $i['qty_failed'] > 0 && $i['material_id']) {
            $wh = $i['grn_id'] ? (int) mfg_val('SELECT warehouse_id FROM goods_receipts WHERE id = :g', [':g' => $i['grn_id']]) : (int) material_store((int) $i['material_id'], 0);
            $q = min((float) $i['qty_failed'], material_on_hand((int) $i['material_id'], $wh));
            if ($q > 0) {
                $cost = (float) mfg_val('SELECT avg_cost FROM products WHERE id = :id', [':id' => $i['material_id']]);
                stock_move($pdo, ['product_id' => (int) $i['material_id'], 'warehouse_id' => $wh, 'qty' => -$q, 'type' => 'quarantine', 'ref_type' => 'inspection', 'ref_id' => $id, 'ref_no' => $i['insp_no'], 'unit_cost' => $cost, 'note' => 'Failed incoming inspection']);
                stock_move($pdo, ['product_id' => (int) $i['material_id'], 'warehouse_id' => $wh, 'bucket' => 'quarantine', 'qty' => $q, 'type' => 'quarantine', 'ref_type' => 'inspection', 'ref_id' => $id, 'ref_no' => $i['insp_no'], 'unit_cost' => $cost, 'note' => 'Failed incoming inspection']);
                roll_quarantine($pdo, (int) $i['material_id'], $i['grn_id'] ? (int) $i['grn_id'] : null, $q, $i['insp_no']);
            }
        }
        $pdo->prepare("UPDATE inspections SET status = 'approved', approved_by = :u, approved_at = NOW() WHERE id = :id")->execute([':u' => current_user()['id'] ?? null, ':id' => $id]);
        if ($i['mo_id']) mo_touch($pdo, (int) $i['mo_id']);
        log_activity('inspection_approve', $i['insp_no'] . ' approved · ' . qc_stages()[$i['stage']][0] . ' · pass ' . fmt_qty($i['qty_passed']) . ' / ' . fmt_qty($i['qty_inspected']), 'inspection', $id);
    });
}

/** Rework completed: units are repaired and re-pass. $byLine: [inspection_line_id => qty] for final inspections. */
function inspection_rework_done(int $id, float $qty, array $byLine = []): void
{
    mfg_tx(function (PDO $pdo) use ($id, $qty, $byLine) {
        $i = mfg_row('SELECT * FROM inspections WHERE id = :id FOR UPDATE', [':id' => $id]);
        if (!$i || $i['status'] !== 'approved') throw new RuntimeException('Approve the inspection before recording rework.');
        $left = (float) $i['qty_rework'] - (float) $i['qty_reworked'];
        if ($qty <= 0 || $qty > $left + 0.0004) throw new RuntimeException('Enter a quantity between 1 and ' . fmt_qty($left) . '.');
        if ($i['stage'] === 'final' && $byLine) {
            $sum = 0;
            foreach ($byLine as $lid => $q) {
                $q = max(0, (int) $q); if (!$q) continue;
                $il = mfg_row('SELECT * FROM inspection_lines WHERE id = :id AND inspection_id = :i', [':id' => (int) $lid, ':i' => $id]);
                if (!$il || $q > (int) $il['qty_failed']) throw new RuntimeException('Rework quantity per size cannot exceed the failed quantity.');
                $ml = mfg_row('SELECT * FROM mo_lines WHERE id = :id', [':id' => $il['mo_line_id']]);
                if ($q > (int) $ml['qty_finished'] - (int) $ml['qty_qc']) throw new RuntimeException('Not enough finished units awaiting approval for that size.');
                $pdo->prepare('UPDATE mo_lines SET qty_qc = qty_qc + :q WHERE id = :id')->execute([':q' => $q, ':id' => $il['mo_line_id']]); $sum += $q;
            }
            $qty = $sum ?: $qty;
        }
        $pdo->prepare('UPDATE inspections SET qty_reworked = qty_reworked + :q WHERE id = :id')->execute([':q' => $qty, ':id' => $id]);
        log_activity('rework_done', $i['insp_no'] . ' · ' . fmt_qty($qty) . ' reworked units recovered', 'inspection', $id);
    });
}

function quality_summary(string $from, string $to, ?int $moId = null): array
{
    $w = 'i.insp_date BETWEEN :f AND :t' . ($moId ? ' AND i.mo_id = ' . (int) $moId : '');
    $t = mfg_row("SELECT COALESCE(SUM(qty_inspected),0) insp, COALESCE(SUM(qty_passed),0) pass, COALESCE(SUM(qty_failed),0) fail, COALESCE(SUM(qty_rework),0) rework, COALESCE(SUM(qty_reject),0) reject FROM inspections i WHERE $w AND i.status <> 'rejected' AND i.stage <> 'material'", [':f' => $from, ':t' => $to]);
    $t['pass_rate'] = (float) $t['insp'] > 0 ? round((float) $t['pass'] / (float) $t['insp'] * 100, 1) : 0;
    $t['defects'] = mfg_fetch("SELECT dt.name, dt.stage, SUM(d.qty) q FROM inspection_defects d JOIN defect_types dt ON dt.id = d.defect_type_id JOIN inspections i ON i.id = d.inspection_id WHERE $w GROUP BY dt.id ORDER BY q DESC", [':f' => $from, ':t' => $to]);
    $t['by_line'] = mfg_fetch("SELECT pl.code, pl.name, SUM(i.qty_inspected) insp, SUM(i.qty_failed) fail FROM inspections i JOIN production_lines pl ON pl.id = i.line_id WHERE $w AND i.stage = 'inline' GROUP BY pl.id ORDER BY (SUM(i.qty_failed)/SUM(i.qty_inspected)) DESC", [':f' => $from, ':t' => $to]);
    $t['by_mo'] = mfg_fetch("SELECT mo.id, mo.mo_no, p.name style, SUM(i.qty_inspected) insp, SUM(i.qty_failed) fail FROM inspections i JOIN manufacturing_orders mo ON mo.id = i.mo_id JOIN products p ON p.id = mo.product_id WHERE $w AND i.stage <> 'material' GROUP BY mo.id ORDER BY (SUM(i.qty_failed)/SUM(i.qty_inspected)) DESC LIMIT 8", [':f' => $from, ':t' => $to]);
    $t['by_product'] = mfg_fetch("SELECT p.id, p.name, SUM(i.qty_inspected) insp, SUM(i.qty_failed) fail FROM inspections i JOIN manufacturing_orders mo ON mo.id = i.mo_id JOIN products p ON p.id = mo.product_id WHERE $w AND i.stage <> 'material' GROUP BY p.id ORDER BY (SUM(i.qty_failed)/SUM(i.qty_inspected)) DESC", [':f' => $from, ':t' => $to]);
    return $t;
}

/** ISO 2859 style single-sampling plan (general level II, AQL 2.5 / 4.0), simplified. Returns [sample size, accept number]. */
function aql_plan(int $lot, string $aql = '2.5'): array
{
    // [lot size up to, sample size, accept number at AQL 2.5, accept number at AQL 4.0]
    $steps = [[15, 8, 0, 1], [25, 13, 1, 1], [50, 20, 1, 2], [90, 32, 2, 3], [150, 50, 3, 5], [280, 80, 5, 7], [500, 125, 7, 10], [1200, 200, 10, 14], [3200, 315, 14, 21], [PHP_INT_MAX, 500, 21, 21]];
    foreach ($steps as [$max, $n, $a25, $a40]) if ($lot <= $max) return [min($n, max(1, $lot)), (float) $aql >= 4.0 ? $a40 : $a25];
    return [500, 21];
}

// =====================================================================
// FINISHING, PACKING & FINISHED-GOODS RECEIPT
// =====================================================================

/** $lines: [mo_line_id => ['finished','rework','rejected']] */
function finishing_record(int $moId, array $lines, int $workers, float $hours, ?string $date, ?string $note): int
{
    return mfg_tx(function (PDO $pdo) use ($moId, $lines, $workers, $hours, $date, $note) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo || !in_array($mo['status'], ['released', 'in_progress'], true)) throw new RuntimeException('Finishing can only be recorded on an order in production.');
        $date = $date ?: app_today();
        $p = mo_progress($moId);
        $tf = 0; $tr = 0; $trj = 0; $rows = [];
        foreach ($lines as $lid => $q) {
            $f = max(0, (int) ($q['finished'] ?? 0)); $rw = max(0, (int) ($q['rework'] ?? 0)); $rj = max(0, (int) ($q['rejected'] ?? 0));
            if (!$f && !$rw && !$rj) continue;
            $ml = mfg_row('SELECT ml.*, p.size, p.colour FROM mo_lines ml JOIN products p ON p.id = ml.product_id WHERE ml.id = :id AND ml.mo_id = :m FOR UPDATE', [':id' => (int) $lid, ':m' => $moId]);
            if (!$ml) throw new RuntimeException('Invalid size line.');
            if ($f + $rj > (int) $ml['qty_cut'] - (int) $ml['qty_finished'] - (int) $ml['qty_rejected']) throw new RuntimeException('Size ' . sku_label($ml) . ': only ' . ((int) $ml['qty_cut'] - (int) $ml['qty_finished'] - (int) $ml['qty_rejected']) . ' cut pieces are still in production.');
            $rows[] = [(int) $lid, $f, $rw, $rj]; $tf += $f; $tr += $rw; $trj += $rj;
        }
        if (!$rows) throw new RuntimeException('Enter the finished quantity for at least one size.');
        if ($p['fg'] + $p['finished'] + $tf + $trj - $p['fg'] > $p['sewn'] + 0) throw new RuntimeException('Finishing (' . number_format($p['finished'] + $tf + $trj) . ') cannot exceed pieces completed at sewing (' . number_format($p['sewn']) . '). Record sewing output first.');
        $no = next_no('finishing', 'FIN');
        $pdo->prepare('INSERT INTO finishing_records (fin_no, mo_id, rec_date, workers, hours, qty_finished, qty_rework, qty_rejected, note, created_by) VALUES (:n,:m,:d,:w,:h,:f,:r,:rj,:nt,:u)')
            ->execute([':n' => $no, ':m' => $moId, ':d' => $date, ':w' => $workers, ':h' => $hours, ':f' => $tf, ':r' => $tr, ':rj' => $trj, ':nt' => $note ?: null, ':u' => current_user()['id'] ?? null]);
        $id = (int) $pdo->lastInsertId();
        foreach ($rows as [$lid, $f, $rw, $rj]) {
            $pdo->prepare('INSERT INTO finishing_lines (finishing_id, mo_line_id, qty_finished, qty_rework, qty_rejected) VALUES (:i,:l,:f,:r,:rj)')->execute([':i' => $id, ':l' => $lid, ':f' => $f, ':r' => $rw, ':rj' => $rj]);
            $pdo->prepare('UPDATE mo_lines SET qty_finished = qty_finished + :f, qty_rejected = qty_rejected + :rj WHERE id = :id')->execute([':f' => $f, ':rj' => $rj, ':id' => $lid]);
        }
        cost_from_labour($pdo, $moId, 'finishing', $id, $date, $workers, $hours, null, "Finishing $no");
        $pdo->prepare("UPDATE bundles SET status = 'finished' WHERE mo_id = :m AND status = 'sewing_done' AND (SELECT COALESCE(SUM(qty_finished),0) FROM mo_lines WHERE mo_id = :m2) >= (SELECT COALESCE(SUM(b2.qty),0) FROM bundles b2 WHERE b2.mo_id = :m3 AND b2.id <= bundles.id AND b2.status IN ('sewing_done','finished'))")
            ->execute([':m' => $moId, ':m2' => $moId, ':m3' => $moId]);
        mo_touch($pdo, $moId);
        log_activity('finishing_record', "$no · {$mo['mo_no']} · finished $tf · rework $tr · rejected $trj", 'mo', $moId);
        return $id;
    });
}

/** Pack approved units into cartons. $cartons: [ [mo_line_id => qty, ...], ... ] (one array per carton). */
function pack_cartons(int $moId, array $cartons, ?string $date = null): array
{
    return mfg_tx(function (PDO $pdo) use ($moId, $cartons, $date) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo) throw new RuntimeException('Order not found.');
        $date = $date ?: app_today();
        $need = [];
        foreach ($cartons as $c) foreach ($c as $lid => $q) $need[(int) $lid] = ($need[(int) $lid] ?? 0) + max(0, (int) $q);
        foreach ($need as $lid => $q) {
            $ml = mfg_row('SELECT * FROM mo_lines WHERE id = :id AND mo_id = :m FOR UPDATE', [':id' => $lid, ':m' => $moId]);
            if (!$ml) throw new RuntimeException('Invalid size line.');
            if ($q > (int) $ml['qty_qc'] - (int) $ml['qty_packed']) throw new RuntimeException('Only ' . ((int) $ml['qty_qc'] - (int) $ml['qty_packed']) . ' pieces of ' . mfg_val('SELECT CONCAT(size," ",colour) FROM products WHERE id=:p', [':p' => $ml['product_id']]) . ' have passed final inspection and can be packed.');
        }
        $ids = [];
        foreach ($cartons as $c) {
            $tot = array_sum(array_map('intval', $c)); if ($tot <= 0) continue;
            $no = next_no('carton', 'CTN');
            $pdo->prepare('INSERT INTO cartons (carton_no, mo_id, packed_date, total_qty, created_by) VALUES (:n,:m,:d,:t,:u)')->execute([':n' => $no, ':m' => $moId, ':d' => $date, ':t' => $tot, ':u' => current_user()['id'] ?? null]);
            $cid = (int) $pdo->lastInsertId(); $ids[] = $cid;
            foreach ($c as $lid => $q) {
                $q = (int) $q; if ($q <= 0) continue;
                $pid = (int) mfg_val('SELECT product_id FROM mo_lines WHERE id = :id', [':id' => (int) $lid]);
                $pdo->prepare('INSERT INTO carton_items (carton_id, mo_line_id, product_id, qty) VALUES (:c,:l,:p,:q)')->execute([':c' => $cid, ':l' => (int) $lid, ':p' => $pid, ':q' => $q]);
                $pdo->prepare('UPDATE mo_lines SET qty_packed = qty_packed + :q WHERE id = :id')->execute([':q' => $q, ':id' => (int) $lid]);
            }
        }
        if (!$ids) throw new RuntimeException('Enter the quantities to pack.');
        log_activity('pack_cartons', "{$mo['mo_no']} · " . count($ids) . ' carton(s) · ' . array_sum($need) . ' pcs packed', 'mo', $moId);
        return $ids;
    });
}

/**
 * Receive packed, quality-approved garments into finished goods. WIP cost moves to inventory:
 *   cost per piece = unabsorbed WIP cost / (pieces received now + pieces still expected).
 * $qty: [mo_line_id => qty]. Rejected / lost pieces therefore raise the cost of good pieces.
 */
function fg_receive(int $moId, array $qty, ?int $warehouseId = null, bool $final = false, ?string $date = null): int
{
    return mfg_tx(function (PDO $pdo) use ($moId, $qty, $warehouseId, $final, $date) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id FOR UPDATE', [':id' => $moId]);
        if (!$mo || !in_array($mo['status'], ['released', 'in_progress', 'completed'], true)) throw new RuntimeException('This order cannot receive finished goods.');
        $wh = $warehouseId ?: (int) $mo['fg_warehouse_id'] ?: (int) mfg_val("SELECT id FROM warehouses WHERE type = 'finished' AND is_active = 1 ORDER BY id LIMIT 1");
        if (!$wh) throw new RuntimeException('Choose the finished-goods warehouse.');
        $date = $date ?: app_today();
        $total = 0; $rows = [];
        foreach ($qty as $lid => $q) {
            $q = (int) $q; if ($q <= 0) continue;
            $ml = mfg_row('SELECT * FROM mo_lines WHERE id = :id AND mo_id = :m FOR UPDATE', [':id' => (int) $lid, ':m' => $moId]);
            if (!$ml) throw new RuntimeException('Invalid size line.');
            if ($q > (int) $ml['qty_packed'] - (int) $ml['qty_fg']) throw new RuntimeException('Only ' . ((int) $ml['qty_packed'] - (int) $ml['qty_fg']) . ' packed, quality-approved pieces of ' . mfg_val('SELECT CONCAT(size," ",colour) FROM products WHERE id=:p', [':p' => $ml['product_id']]) . ' can be received.');
            $rows[] = [$ml, $q]; $total += $q;
        }
        if ($total <= 0) throw new RuntimeException('Enter the quantity to receive into finished goods.');
        $c = mo_cost_summary($moId);
        $resid = max(0, round2($c['actual_total'] - (float) $mo['cost_transferred']));
        $fgNow = (int) mfg_val('SELECT COALESCE(SUM(qty_fg),0) FROM mo_lines WHERE mo_id = :m', [':m' => $moId]);
        $remaining = max(0, (int) $mo['qty_planned'] - $fgNow - $total - (int) mfg_val('SELECT COALESCE(SUM(qty_rejected),0) FROM mo_lines WHERE mo_id = :m', [':m' => $moId]));
        if ($remaining <= 0) $final = true;
        $transfer = $final ? $resid : round2($resid * $total / ($total + $remaining));
        $unit = round($transfer / $total, 4);
        $no = next_no('fg_receipt', 'FGR');
        $pdo->prepare('INSERT INTO fg_receipts (fgr_no, mo_id, warehouse_id, rec_date, qty_total, unit_cost, cost_total, is_final, created_by) VALUES (:n,:m,:w,:d,:q,:u,:c,:f,:cb)')
            ->execute([':n' => $no, ':m' => $moId, ':w' => $wh, ':d' => $date, ':q' => $total, ':u' => $unit, ':c' => $transfer, ':f' => $final ? 1 : 0, ':cb' => current_user()['id'] ?? null]);
        $rid = (int) $pdo->lastInsertId();
        foreach ($rows as [$ml, $q]) {
            update_avg_cost($pdo, (int) $ml['product_id'], $q, $unit);
            stock_move($pdo, ['product_id' => (int) $ml['product_id'], 'warehouse_id' => $wh, 'qty' => $q, 'type' => 'production_in', 'ref_type' => 'fg_receipt', 'ref_id' => $rid, 'ref_no' => $no, 'unit_cost' => $unit, 'note' => $mo['mo_no']]);
            $pdo->prepare('INSERT INTO fg_receipt_items (receipt_id, mo_line_id, product_id, qty) VALUES (:r,:l,:p,:q)')->execute([':r' => $rid, ':l' => $ml['id'], ':p' => $ml['product_id'], ':q' => $q]);
            $pdo->prepare('UPDATE mo_lines SET qty_fg = qty_fg + :q WHERE id = :id')->execute([':q' => $q, ':id' => $ml['id']]);
        }
        $pdo->prepare('UPDATE manufacturing_orders SET cost_transferred = cost_transferred + :t, fg_warehouse_id = :w WHERE id = :id')->execute([':t' => $transfer, ':w' => $wh, ':id' => $moId]);
        post_journal($pdo, $date, "Finished goods received $no · {$mo['mo_no']}", 'fg_receipt', $rid, $no, [['1220', $transfer, 0], ['1210', 0, $transfer]]);
        // Mark cartons as in finished goods (oldest first)
        $left = $total;
        foreach (mfg_fetch("SELECT id, total_qty FROM cartons WHERE mo_id = :m AND status = 'packed' ORDER BY id", [':m' => $moId]) as $ct) { if ($left < (int) $ct['total_qty']) break; $pdo->prepare("UPDATE cartons SET status = 'in_fg' WHERE id = :id")->execute([':id' => $ct['id']]); $left -= (int) $ct['total_qty']; }
        mo_touch($pdo, $moId);
        log_activity('fg_receive', "$no · {$mo['mo_no']} · " . number_format($total) . ' pcs into finished goods at ' . format_money($unit) . ' each', 'mo', $moId);
        return $rid;
    });
}

// =====================================================================
// COSTING
// =====================================================================

function mo_cost_summary(int $moId): array
{
    $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE id = :id', [':id' => $moId]);
    $mat = mfg_row("SELECT COALESCE(SUM(CASE WHEN h.kind='issue' THEN i.qty * i.unit_cost ELSE -i.qty * i.unit_cost END),0) AS v FROM material_issue_items i JOIN material_issues h ON h.id = i.issue_id WHERE h.mo_id = :m", [':m' => $moId]);
    $ce = mfg_fetch('SELECT kind, COALESCE(SUM(amount),0) a FROM mo_cost_entries WHERE mo_id = :m GROUP BY kind', [':m' => $moId]);
    $by = ['labour' => 0.0, 'overhead' => 0.0, 'other' => 0.0]; foreach ($ce as $r) $by[$r['kind']] = (float) $r['a'];
    $bom = mfg_row('SELECT * FROM boms WHERE id = :id', [':id' => $mo['bom_id']]);
    $lines = mfg_fetch('SELECT product_id, qty FROM mo_lines WHERE mo_id = :id', [':id' => $moId]);
    $planned = mo_plan_cost((int) $mo['bom_id'], $lines);
    // Planned material is frozen at release (std_unit_cost) once released.
    $stdMat = (float) mfg_val('SELECT COALESCE(SUM(qty_required * std_unit_cost),0) FROM mo_materials WHERE mo_id = :m', [':m' => $moId]);
    if ($stdMat > 0) { $planned['material'] = round2($stdMat); $planned['total'] = round2($stdMat + $planned['labour'] + $planned['overhead']); }
    $p = mo_progress($moId);
    $actual = round2((float) $mat['v'] + $by['labour'] + $by['overhead'] + $by['other']);
    $good = max($p['fg'], $p['qc'], 0);
    $final = in_array($mo['status'], ['completed', 'closed'], true);
    // Finished orders: cost per good piece. Open orders: cost to date per piece that has been cut (it already carries its material).
    $divisor = $final ? max(1, $good) : max(1, $p['cut'] ?: $p['planned']);
    // revenue: selling price per SKU from the linked sales order, else default price
    $rev = 0.0;
    foreach (mfg_fetch('SELECT ml.qty, ml.qty_fg, COALESCE(soi.unit_price * (1 - soi.discount_pct/100), p.default_price) price FROM mo_lines ml JOIN products p ON p.id = ml.product_id LEFT JOIN sales_order_items soi ON soi.id = ml.so_item_id WHERE ml.mo_id = :m', [':m' => $moId]) as $l)
        $rev += (float) $l['price'] * ($good > 0 ? max((int) $l['qty_fg'], 0) : (int) $l['qty']);
    $planRev = 0.0;
    foreach (mfg_fetch('SELECT ml.qty, COALESCE(soi.unit_price * (1 - soi.discount_pct/100), p.default_price) price FROM mo_lines ml JOIN products p ON p.id = ml.product_id LEFT JOIN sales_order_items soi ON soi.id = ml.so_item_id WHERE ml.mo_id = :m', [':m' => $moId]) as $l) $planRev += (float) $l['price'] * (int) $l['qty'];
    return ['planned' => $planned, 'material' => round2((float) $mat['v']), 'labour' => round2($by['labour']), 'overhead' => round2($by['overhead']), 'other' => round2($by['other']), 'actual_total' => $actual, 'is_final' => $final,
        'good_units' => $good, 'unit_actual' => round($actual / $divisor, 2), 'unit_planned' => $p['planned'] > 0 ? round($planned['total'] / $p['planned'], 2) : 0,
        'variance' => $final ? round2($actual - $planned['total']) : null, 'revenue' => round2($final ? $rev : $planRev), 'planned_revenue' => round2($planRev), 'margin' => round2($final ? $rev - $actual : $planRev - $planned['total']), 'planned_margin' => round2($planRev - $planned['total']),
        'transferred' => (float) $mo['cost_transferred'], 'wip' => round2($actual - (float) $mo['cost_transferred']), 'progress' => $p];
}

/** Material-wise consumption vs plan for an order (what was used, what was wasted). */
function mo_material_consumption(int $moId): array
{
    $rows = mfg_fetch('SELECT mm.*, m.code, m.name, m.base_unit, m.material_group FROM mo_materials mm JOIN products m ON m.id = mm.material_id WHERE mm.mo_id = :m ORDER BY m.material_group, m.name', [':m' => $moId]);
    foreach ($rows as &$r) {
        $r['consumed'] = round((float) $r['qty_issued'] - (float) $r['qty_returned'], 3);
        $r['variance'] = round($r['consumed'] - (float) $r['qty_required'], 3);
        $r['variance_pct'] = (float) $r['qty_required'] > 0 ? round($r['variance'] / (float) $r['qty_required'] * 100, 1) : 0;
        $cost = (float) mfg_val("SELECT COALESCE(SUM(CASE WHEN h.kind='issue' THEN i.qty*i.unit_cost ELSE -i.qty*i.unit_cost END),0) FROM material_issue_items i JOIN material_issues h ON h.id = i.issue_id WHERE h.mo_id = :m AND i.material_id = :x", [':m' => $moId, ':x' => $r['material_id']]);
        $r['cost'] = round2($cost); $r['variance_cost'] = round2($r['variance'] * (float) $r['std_unit_cost']);
    }
    return $rows;
}

/** Capital tied up in raw materials / WIP / finished goods from the general ledger. */
function inventory_capital(): array
{
    return ['raw' => account_balance('1200'), 'wip' => account_balance('1210'), 'fg' => account_balance('1220')];
}

// =====================================================================
// STYLES, VARIANTS & SALES-ORDER LINKS
// =====================================================================

/** Short colour code used in SKU codes: BLK, WHT, NVY ... */
function colour_code(string $colour): string
{
    $map = ['black' => 'BLK', 'white' => 'WHT', 'navy' => 'NVY', 'navy blue' => 'NVY', 'blue' => 'BLU', 'royal blue' => 'RBL', 'sky blue' => 'SKY', 'red' => 'RED', 'grey' => 'GRY', 'gray' => 'GRY', 'green' => 'GRN', 'khaki' => 'KHK',
        'yellow' => 'YLW', 'maroon' => 'MRN', 'pink' => 'PNK', 'orange' => 'ORG', 'beige' => 'BGE', 'brown' => 'BRN', 'charcoal' => 'CHR', 'olive' => 'OLV', 'purple' => 'PRP'];
    $k = strtolower(trim($colour));
    return $map[$k] ?? strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $colour), 0, 3));
}

/** Create the finished-goods SKUs (size × colour) of a style. Existing SKUs are left alone. Returns the number created. */
function style_generate_variants(int $styleId, array $sizes, array $colours): int
{
    $st = mfg_row("SELECT * FROM products WHERE id = :id AND item_type = 'style'", [':id' => $styleId]);
    if (!$st) throw new RuntimeException('Style not found.');
    $sizes = array_values(array_unique(array_filter(array_map('trim', $sizes)))); $colours = array_values(array_unique(array_filter(array_map('trim', $colours))));
    if (!$sizes || !$colours) throw new RuntimeException('Choose at least one size and one colour.');
    $n = 0;
    foreach ($colours as $c) foreach ($sizes as $s) {
        $code = $st['code'] . '-' . colour_code($c) . '-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s));
        if (mfg_val('SELECT COUNT(*) FROM products WHERE code = :c', [':c' => $code])) continue;
        db()->prepare("INSERT INTO products (code, name, category_id, base_unit, tax_rate, default_price, item_type, parent_id, size, colour, composition, fabric_desc, created_by)
            VALUES (:c,:n,:cat,'pcs',:t,:p,'finished',:pid,:s,:col,:comp,:fd,:u)")
            ->execute([':c' => $code, ':n' => $st['name'] . ' – ' . $c . ' / ' . $s, ':cat' => $st['category_id'], ':t' => $st['tax_rate'], ':p' => $st['default_price'], ':pid' => $styleId, ':s' => $s, ':col' => $c, ':comp' => $st['composition'], ':fd' => $st['fabric_desc'], ':u' => current_user()['id'] ?? null]);
        $n++;
    }
    db()->prepare('UPDATE products SET sizes_offered = :s, colours_offered = :c WHERE id = :id')->execute([':s' => implode(', ', array_unique(array_merge(array_filter(array_map('trim', explode(',', (string) $st['sizes_offered']))), $sizes))), ':c' => implode(', ', array_unique(array_merge(array_filter(array_map('trim', explode(',', (string) $st['colours_offered']))), $colours))), ':id' => $styleId]);
    log_activity('style_variants', "{$st['code']} · $n new size/colour SKU(s) created", 'product', $styleId);
    return $n;
}

/** Sales-order lines not yet covered by a manufacturing order, grouped by style. [style_id => ['style','lines'=>[[product_id,qty,so_item_id,...]]]] */
function so_uncovered_by_style(int $soId): array
{
    $rows = mfg_fetch("SELECT soi.id AS so_item_id, soi.product_id, soi.qty - soi.qty_cancelled AS qty, p.parent_id, p.code, p.size, p.colour, p.name, p.item_type,
        COALESCE((SELECT SUM(ml.qty) FROM mo_lines ml JOIN manufacturing_orders mo ON mo.id = ml.mo_id WHERE ml.so_item_id = soi.id AND mo.status <> 'cancelled'),0) AS covered
        FROM sales_order_items soi JOIN products p ON p.id = soi.product_id WHERE soi.so_id = :s ORDER BY soi.id", [':s' => $soId]);
    $out = [];
    foreach ($rows as $r) {
        $need = (int) $r['qty'] - (int) $r['covered'];
        if ($need <= 0 || $r['item_type'] === 'material') continue;
        // Stock already on the shelf can be sold without manufacturing.
        $style = (int) ($r['parent_id'] ?: $r['product_id']);
        $out[$style]['style'] = mfg_row('SELECT id, code, name FROM products WHERE id = :id', [':id' => $style]);
        $out[$style]['lines'][] = ['product_id' => (int) $r['product_id'], 'qty' => $need, 'so_item_id' => (int) $r['so_item_id'], 'size' => $r['size'], 'colour' => $r['colour'], 'code' => $r['code'], 'name' => $r['name'], 'free_stock' => max(0, stock_summary((int) $r['product_id'])['available'])];
    }
    return $out;
}

/** Create draft manufacturing orders from a confirmed sales order (one per style). Returns MO ids. */
function mo_from_so(int $soId, array $opts = []): array
{
    $so = mfg_row('SELECT * FROM sales_orders WHERE id = :id', [':id' => $soId]);
    if (!$so || !in_array($so['status'], ['confirmed', 'partially_fulfilled'], true)) throw new RuntimeException('Confirm the sales order before planning manufacturing.');
    $groups = so_uncovered_by_style($soId);
    if (!$groups) throw new RuntimeException('Every line of this order is already covered by a manufacturing order.');
    $ids = [];
    foreach ($groups as $sid => $g) {
        $ids[] = mo_save(null, ['product_id' => $sid, 'bom_id' => null, 'so_id' => $soId, 'customer_id' => $so['customer_id'], 'priority' => $opts['priority'] ?? 'normal',
            'start_date' => $opts['start_date'] ?? null, 'due_date' => $opts['due_date'] ?? ($so['required_date'] ? date('Y-m-d', strtotime($so['required_date'] . ' -3 days')) : null), 'line_id' => $opts['line_id'] ?? null,
            'rm_warehouse_id' => $opts['rm_warehouse_id'] ?? null, 'fg_warehouse_id' => $so['warehouse_id'], 'notes' => 'From sales order ' . $so['so_no']], $g['lines']);
    }
    return $ids;
}
