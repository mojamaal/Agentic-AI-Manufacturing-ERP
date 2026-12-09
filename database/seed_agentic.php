<?php
/**
 * Demo data for the agentic features. Fictional company, buyers and people.
 * Runs from install.php after seed_demo.php, or on its own:  php database/seed_agentic.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }
require_once __DIR__ . '/../includes/bootstrap.php';
if (DB_NAME !== 'calitrade_ai') { fwrite(STDERR, "Refusing to seed: DB_NAME is not 'calitrade_ai'.\n"); exit(1); }
if ((int) mfg_val('SELECT COUNT(*) FROM style_operations') > 0) { echo "Agentic demo data already present.\n"; return; }
mt_srand(2027);

(function () {
    $db = db();
    $day = fn(int $offset) => date('Y-m-d', strtotime(date('Y-m-d') . " $offset days"));
    $ins = function (string $table, array $row) use ($db): int {
        $db->prepare("INSERT INTO `$table` (" . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int) $db->lastInsertId();
    };
    $id = fn(string $table, string $col, string $v) => (int) mfg_val("SELECT id FROM `$table` WHERE `$col` = :v", [':v' => $v]);
    $as = function (string $username) { $_SESSION['user'] = mfg_row('SELECT id, username, full_name, email, role, territory_id, is_active FROM users WHERE username = :u', [':u' => $username]); };
    $as('admin');
    unset($GLOBALS['__today']);

    // Buyers
    foreach ([
        ['ABC', 'fob', 'LKR', 'DAP', 'Sri Lanka', '2.5', 'No loose threads; measurement tolerance ±1 cm.', 'Woven main label, care label with composition.', 'Single polybag, 24 per carton, size ratio packs.'],
        ['URB', 'fob', 'USD', 'FOB', 'United Kingdom', '2.5', 'Shade must match approved lab dip. Needle detection required.', 'Heat-transfer neck label and price ticket.', 'Recycled polybags, 36 per carton.'],
        ['NRD', 'cmt', 'USD', 'FCA', 'Sweden', '1.5', 'Buyer supplies main fabric. Inline inspection report every week.', 'Buyer-supplied labels only.', 'Flat pack with tissue, 20 per carton.'],
        ['ISL', 'oem', 'LKR', 'EXW', 'Sri Lanka', '4.0', 'Standard retail quality.', 'Own-brand labels.', 'Bulk packed.'],
    ] as [$code, $model, $cur, $inco, $country, $aql, $quality, $labels, $pack]) {
        if (!$cid = $id('customers', 'code', $code)) continue;
        $ins('buyer_profiles', ['customer_id' => $cid, 'business_model' => $model, 'currency' => $cur, 'incoterm' => $inco, 'destination_country' => $country, 'aql_level' => $aql,
            'quality_requirements' => $quality, 'label_requirements' => $labels, 'packaging_requirements' => $pack, 'delivery_instructions' => 'Book delivery two days in advance.']);
        $db->prepare('UPDATE sales_orders SET business_model = ? WHERE customer_id = ?')->execute([$model, $cid]);
    }

    // Operations, tech packs and samples
    $ops = [
        'TSH-001' => [['Shoulder join', 'Overlock', .55], ['Neck rib attach', 'Overlock', .70], ['Neck topstitch', 'Flatlock', .60], ['Sleeve attach', 'Overlock', 1.10], ['Side seam', 'Overlock', 1.20], ['Sleeve hem', 'Flatlock', .75], ['Bottom hem', 'Flatlock', .65]],
        'PLO-001' => [['Placket make', 'Lockstitch', 2.10], ['Collar attach', 'Lockstitch', 1.90], ['Shoulder join', 'Overlock', .70], ['Sleeve attach', 'Overlock', 1.30], ['Side seam', 'Overlock', 1.40], ['Button hole & button', 'Button', 1.20], ['Hems', 'Flatlock', 1.40]],
        'TRS-001' => [['Pocket set', 'Lockstitch', 3.20], ['Zip attach', 'Lockstitch', 2.40], ['Inseam & outseam', 'Overlock', 2.80], ['Waistband', 'Lockstitch', 3.00], ['Loops & bartack', 'Bartack', 1.50], ['Hem', 'Blind stitch', 1.10]],
    ];
    foreach ($ops as $code => $list) {
        if (!$sid = $id('products', 'code', $code)) continue;
        foreach ($list as $i => [$name, $machine, $smv]) $ins('style_operations', ['style_id' => $sid, 'seq' => $i + 1, 'name' => $name, 'machine_type' => $machine, 'smv' => $smv, 'piece_rate' => round($smv * 2.6, 2)]);
        $ins('tech_packs', ['style_id' => $sid, 'version' => 1, 'status' => 'approved', 'fabric_spec' => 'As per bill of materials; shrinkage under 5%.', 'construction' => 'Overlock seams, twin-needle hems.',
            'stitching' => '11-12 stitches per inch.', 'measurements' => 'Chest, length and sleeve per size chart, tolerance ±1 cm.', 'labels_trims' => 'Main, care and size labels.', 'washing_finishing' => 'Press only.', 'packaging' => 'Folded, polybag per piece.']);
    }
    $urb = $id('customers', 'code', 'URB'); $abc = $id('customers', 'code', 'ABC'); $nrd = $id('customers', 'code', 'NRD');
    foreach ([['PLO-001', $urb, 'production', 'approved', -70, 'Approved for bulk.'], ['TRS-001', $abc, 'pre_production', 'approved', -45, 'Approved with minor waistband note.'],
        ['TSH-001', $nrd, 'fit', 'submitted', -6, null], ['UNI-001', $abc, 'size_set', 'in_progress', 5, null], ['TSH-001', $urb, 'proto', 'revision', -2, 'Neck rib too loose.']] as [$style, $cust, $stage, $status, $due, $comment]) {
        $ins('samples', ['sample_no' => next_no('sample', 'SMP'), 'style_id' => $id('products', 'code', $style), 'customer_id' => $cust ?: null, 'tech_pack_version' => 1, 'stage' => $stage, 'status' => $status, 'due_date' => $day($due), 'buyer_comments' => $comment]);
    }

    // Quotations, CMT material, RFQ
    $ins('quotations', ['quote_no' => next_no('quotation', 'QT'), 'version' => 1, 'customer_id' => $urb, 'style_id' => $id('products', 'code', 'PLO-001'), 'business_model' => 'fob', 'qty' => 6000, 'currency' => 'USD', 'fx_rate' => 300, 'smv' => 10, 'efficiency_pct' => 62,
        'fabric' => 420, 'trims' => 95, 'cutting' => 18, 'sewing' => 175, 'finishing' => 30, 'packaging' => 22, 'outsourced' => 40, 'freight' => 35, 'overhead' => 110, 'unit_price' => 1250, 'status' => 'pending_approval']);
    if ($nrd) $ins('buyer_materials', ['customer_id' => $nrd, 'description' => 'Organic cotton jersey 160 GSM (buyer supplied)', 'unit' => 'm', 'qty_received' => 2400, 'qty_issued' => 900, 'received_date' => $day(-12), 'reference' => 'NB-FAB-7781']);
    if ($m = $id('products', 'code', 'FAB-COT-NVY')) {
        $rfq = $ins('rfqs', ['rfq_no' => next_no('rfq', 'RFQ'), 'material_id' => $m, 'qty' => 3000, 'needed_by' => $day(20)]);
        foreach ([['LTM', 392, 12], ['PKF', 405, 8]] as [$s, $price, $lead]) if ($sup = $id('suppliers', 'code', $s)) $ins('rfq_quotes', ['rfq_id' => $rfq, 'supplier_id' => $sup, 'unit_price' => $price, 'lead_days' => $lead]);
    }

    // Recent sewing output on the two running orders, so pace and line alerts reflect "now".
    $as('admin');
    foreach (['MO-00003' => [.82, 'Waiting for collar pieces'], 'MO-00004' => [.58, 'Machine breakdown on line']] as $no => [$share, $reason]) {
        $mo = mfg_row('SELECT * FROM manufacturing_orders WHERE mo_no = :n', [':n' => $no]);
        if (!$mo || !$mo['line_id']) continue;
        $line = mfg_row('SELECT * FROM production_lines WHERE id = :i', [':i' => $mo['line_id']]);
        for ($o = -8; $o <= -1; $o++) {
            if (date('N', strtotime($day($o))) == 7) continue;
            $p = mo_progress((int) $mo['id']);
            $in = min($p['awaiting_sewing'], (int) $line['daily_target']);
            // Keep a realistic balance unsewn so the order is still open.
            $out = min((int) round($line['daily_target'] * $share * mt_rand(85, 105) / 100), $p['in_sewing'] + $in, max(0, $p['planned'] - $p['sewn'] - 900));
            if ($in + $out <= 0) break;
            $slow = $o % 3 === 0;
            $logId = production_log_add(['mo_id' => $mo['id'], 'line_id' => $mo['line_id'], 'log_date' => $day($o), 'qty_input' => $in, 'qty_output' => $out, 'qty_rework' => (int) round($out * .025), 'workers' => $line['workers_planned'], 'hours' => 8,
                'target_qty' => (int) $line['daily_target'], 'downtime_min' => $slow ? mt_rand(30, 75) : 0, 'delay_reason' => $slow ? $reason : null]);
            $db->prepare('UPDATE production_logs SET created_at = ? WHERE id = ?')->execute([$day($o) . ' 17:30:00', $logId]);
        }
    }

    // Repeat breakdowns on one machine, then one machine currently down.
    if ($mc = $id('machines', 'code', 'SEW-004')) {
        foreach ([[-24, 'Needle bar jam', 95], [-13, 'Needle bar jam again', 120], [-5, 'Motor overheating', 70]] as [$o, $problem, $mins]) {
            $ins('machine_jobs', ['job_no' => next_no('machine_job', 'BRK'), 'machine_id' => $mc, 'kind' => 'breakdown', 'problem' => $problem, 'severity' => 'medium', 'reported_at' => $day($o) . ' 09:10:00',
                'status' => 'resolved', 'resolved_at' => $day($o) . ' 11:30:00', 'downtime_minutes' => $mins, 'repair_notes' => 'Repaired on the line.']);
        }
    }
    foreach ([['NDL-DB1', 'DB×1 needles (pack of 100)', 'Lockstitch', 6, 10, 950], ['BLT-V32', 'Motor V-belt', 'Lockstitch', 14, 5, 420], ['LPR-OVL', 'Overlock looper set', 'Overlock', 2, 4, 3800]] as [$code, $name, $type, $qty, $reorder, $cost])
        $ins('machine_spares', ['code' => $code, 'name' => $name, 'machine_type' => $type, 'qty_on_hand' => $qty, 'reorder_level' => $reorder, 'unit_cost' => $cost]);

    // Skills and training
    $skills = ['Collar attach', 'Sleeve attach', 'Side seam', 'Neck rib attach', 'Pocket set', 'Waistband', 'Placket make'];
    foreach (mfg_fetch("SELECT id FROM employees WHERE line_id IS NOT NULL AND status = 'active' ORDER BY id LIMIT 40") as $i => $e) {
        $ins('employee_skills', ['employee_id' => $e['id'], 'operation' => $skills[$i % count($skills)], 'level' => mt_rand(2, 5), 'efficiency_pct' => mt_rand(55, 92)]);
        if ($i % 8 === 0) $ins('training_records', ['employee_id' => $e['id'], 'topic' => 'Quality at source', 'training_date' => $day(-mt_rand(10, 80))]);
    }

    // Export shipment with a letter of credit close to expiry.
    if ($so = mfg_row("SELECT * FROM sales_orders WHERE status IN ('confirmed','partially_fulfilled') ORDER BY required_date >= :d DESC, required_date LIMIT 1", [':d' => $day(0)])) {
        $ins('shipments', ['shipment_no' => next_no('shipment', 'SHP'), 'so_id' => $so['id'], 'method' => 'sea', 'port_loading' => 'Colombo', 'port_destination' => 'Felixstowe', 'forwarder' => 'Ocean Bridge Logistics (demo)',
            'lc_no' => 'LC-26-4471', 'lc_expiry' => $day(16), 'cartons' => 180, 'gross_weight_kg' => 2150, 'volume_cbm' => 12.4, 'etd' => $day(6), 'eta' => $day(30), 'status' => 'booked']);
    }

    ai_monitor_run();
    unset($_SESSION['user']);
})();

echo "Agentic demo data ready.\n";
