<?php
/**
 * Changes the copilot can prepare. Nothing here writes to the ERP until a user holding the
 * action's permission approves the proposal (or has chosen "acts on its own" and holds it).
 * Every execution goes through the same engine functions the screens use.
 */

/** type => [agent, label, permission needed to execute, description, properties, required] */
function ai_action_types(): array
{
    static $t = null;
    if ($t !== null) return $t;
    $s = fn(string $d) => ['type' => 'string', 'description' => $d];
    $n = fn(string $d) => ['type' => 'number', 'description' => $d];
    $e = fn(array $v) => ['type' => 'string', 'enum' => $v];
    return $t = [
        'purchase_requisition' => ['material', 'Draft purchase order', 'purchase.create', 'Prepare draft purchase orders. Give items, or set from_shortages to cover every current shortage. Drafts still follow the normal purchase approval.',
            ['from_shortages' => ['type' => 'boolean'], 'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['material' => $s('Material code or name'), 'qty' => $n('Quantity')], 'required' => ['material', 'qty']]]], []],
        'rfq' => ['material', 'Request for quotation', 'purchase.create', 'Open a supplier request for quotation.', ['material' => $s('Material code or name'), 'qty' => $n('Quantity'), 'needed_by' => $s('YYYY-MM-DD'), 'notes' => $s('Notes')], ['material', 'qty']],
        'maintenance_job' => ['maintenance', 'Maintenance job', 'machines.report', 'Report a breakdown or book preventive maintenance.', ['machine' => $s('Machine code or name'), 'kind' => $e(['breakdown', 'preventive']), 'problem' => $s('Problem or work'), 'severity' => $e(['low', 'medium', 'high'])], ['machine', 'kind', 'problem']],
        'schedule_line' => ['planning', 'Line schedule', 'planning.manage', 'Put a manufacturing order on a sewing line, or move its current schedule (set move).', ['order' => $s('MO number'), 'line' => $s('Line code'), 'qty' => $n('Pieces (not needed when moving)'), 'start_date' => $s('YYYY-MM-DD'), 'end_date' => $s('YYYY-MM-DD'), 'move' => ['type' => 'boolean']], ['order', 'line', 'start_date', 'end_date']],
        'manufacturing_order' => ['planning', 'Manufacturing order', 'mo.create', 'Create draft manufacturing order(s) from a confirmed sales order.', ['order' => $s('Sales order number'), 'line' => $s('Line, optional'), 'start_date' => $s('YYYY-MM-DD, optional'), 'priority' => $e(['normal', 'high', 'urgent'])], ['order']],
        'task' => ['orchestrator', 'Task', '', 'Create a task for a department (delay report, follow-up, corrective action…).', ['title' => $s('Short title'), 'detail' => $s('What to do and why'), 'department' => $s('Department'), 'priority' => $e(['normal', 'high', 'urgent']), 'due_date' => $s('YYYY-MM-DD')], ['title']],
        'quality_checkpoint' => ['quality', 'Quality checkpoint', ['qc.inspect', 'qc.approve', 'planning.manage', 'mo.create'], 'Add a quality checkpoint for an order or style.', ['title' => $s('Checkpoint'), 'detail' => $s('What to inspect and acceptance criteria'), 'due_date' => $s('YYYY-MM-DD')], ['title', 'detail']],
        'sample' => ['order', 'Sample request', ['tna.manage', 'sales.create'], 'Request a sample.', ['style' => $s('Style'), 'customer' => $s('Buyer'), 'stage' => $e(['proto', 'fit', 'size_set', 'pre_production', 'production']), 'due_date' => $s('YYYY-MM-DD')], ['style', 'stage']],
        'sales_order' => ['order', 'Draft customer order', 'sales.create', 'Create a DRAFT customer order, for example from a buyer PO. Use exact SKU codes; confirm anything uncertain with the user first.',
            ['customer' => $s('Buyer'), 'customer_po_ref' => $s('Buyer PO number'), 'required_date' => $s('Delivery YYYY-MM-DD'), 'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['sku' => $s('SKU code'), 'qty' => $n('Pieces'), 'unit_price' => $n('Price, optional')], 'required' => ['sku', 'qty']]], 'notes' => $s('Notes')], ['customer', 'items']],
        'milestone_update' => ['order', 'Milestone update', 'tna.manage', 'Update a time-and-action milestone.', ['order' => $s('Sales order'), 'milestone' => $s('Milestone name'), 'status' => $e(['pending', 'in_progress', 'completed']), 'remarks' => $s('Remarks')], ['order', 'milestone', 'status']],
        'buyer_email' => ['order', 'Buyer email draft', 'customers.view', 'Draft an email to a buyer. It is never sent automatically; the user opens it in their mail app.', ['customer' => $s('Buyer'), 'subject' => $s('Subject'), 'body' => $s('Full message')], ['customer', 'subject', 'body']],
    ];
}

/** Check the input, resolve every code to an id and describe the change in plain words. */
function ai_action_prepare(string $type, array $a): array
{
    $date = function ($v, string $what, bool $required = false): ?string {
        $v = trim((string) $v);
        if ($v === '') { if ($required) throw new RuntimeException("$what is required (YYYY-MM-DD)."); return null; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !strtotime($v)) throw new RuntimeException("$what must be YYYY-MM-DD.");
        return $v;
    };
    $text = fn($v, int $max = 2000) => mb_substr(trim((string) $v), 0, $max);

    switch ($type) {
        case 'purchase_requisition':
            $items = [];
            if (!empty($a['from_shortages'])) foreach (mrp_calculate() as $r) { if ($r['shortage'] > 0) $items[$r['material_id']] = ceil($r['shortage']); }
            else foreach ((array) ($a['items'] ?? []) as $i) { $m = ai_material((string) ($i['material'] ?? '')); $q = (float) ($i['qty'] ?? 0); if ($q > 0) $items[(int) $m['id']] = ($items[(int) $m['id']] ?? 0) + $q; }
            if (!$items) throw new RuntimeException('There is nothing to order.');
            $lines = []; $total = 0;
            foreach ($items as $id => $q) {
                $m = mfg_row('SELECT p.*, s.name sup FROM products p LEFT JOIN suppliers s ON s.id = p.preferred_supplier_id WHERE p.id = :i', [':i' => $id]);
                $lines[] = fmt_qty((float) $q) . " {$m['base_unit']} {$m['name']}" . ($m['sup'] ? " from {$m['sup']}" : '');
                $total += $q * $m['avg_cost'];
            }
            return [['items' => $items], 'Draft purchase order for ' . count($items) . ' material(s)', implode("\n", $lines) . "\nEstimated value " . format_money($total)];
        case 'rfq':
            $m = ai_material((string) $a['material']); $q = (float) $a['qty'];
            if ($q <= 0) throw new RuntimeException('Enter a quantity.');
            return [['material_id' => (int) $m['id'], 'qty' => $q, 'needed_by' => $date($a['needed_by'] ?? '', 'Needed-by date'), 'notes' => $text($a['notes'] ?? '', 250)], "RFQ for {$m['name']}", fmt_qty($q) . " {$m['base_unit']} of {$m['name']}"];
        case 'maintenance_job':
            $m = ai_machine((string) $a['machine']);
            $kind = ($a['kind'] ?? '') === 'preventive' ? 'preventive' : 'breakdown';
            $sev = in_array($a['severity'] ?? '', ['low', 'medium', 'high'], true) ? $a['severity'] : 'medium';
            $problem = $text($a['problem'] ?? '', 250);
            if ($problem === '') throw new RuntimeException('Describe the problem.');
            return [['machine_id' => (int) $m['id'], 'kind' => $kind, 'problem' => $problem, 'severity' => $sev], ucfirst($kind) . " job for {$m['code']}", "{$m['code']} {$m['name']}\n$problem\nSeverity: $sev"];
        case 'schedule_line':
            [, $mos] = ai_order((string) $a['order']);
            $mo = ai_need($mos[0] ?? null, 'Manufacturing order'); $line = ai_line((string) $a['line']);
            $start = $date($a['start_date'] ?? '', 'Start date', true); $end = $date($a['end_date'] ?? '', 'End date', true);
            if ($end < $start) throw new RuntimeException('The end date is before the start date.');
            $move = !empty($a['move']); $sched = null;
            if ($move) { $sched = ai_need(mfg_row("SELECT * FROM mo_schedule WHERE mo_id = :m AND status IN ('planned','active') ORDER BY id DESC LIMIT 1", [':m' => $mo['id']]), 'A current schedule for that order'); }
            $qty = $move ? (int) $sched['qty'] : (int) ($a['qty'] ?? 0);
            if ($qty <= 0) throw new RuntimeException('Enter the quantity to schedule.');
            return [['mo_id' => (int) $mo['id'], 'line_id' => (int) $line['id'], 'qty' => $qty, 'start' => $start, 'end' => $end, 'schedule_id' => $sched['id'] ?? null],
                ($move ? 'Move ' : 'Schedule ') . "{$mo['mo_no']} to {$line['code']}", number_format($qty) . " pcs on {$line['name']}\n" . fmt_date($start) . ' to ' . fmt_date($end)];
        case 'manufacturing_order':
            [$so] = ai_order((string) $a['order']);
            $so = ai_need($so, 'Sales order');
            if (!in_array($so['status'], ['confirmed', 'partially_fulfilled'], true)) throw new RuntimeException("{$so['so_no']} is {$so['status']}; confirm it before planning manufacturing.");
            $line = !empty($a['line']) ? ai_line((string) $a['line']) : null;
            return [['so_id' => (int) $so['id'], 'line_id' => $line['id'] ?? null, 'start_date' => $date($a['start_date'] ?? '', 'Start date'), 'priority' => $a['priority'] ?? 'normal'], "Manufacturing order from {$so['so_no']}", 'Draft manufacturing order(s) for the uncovered quantities' . ($line ? " on {$line['code']}" : '')];
        case 'task':
        case 'quality_checkpoint':
            $title = $text($a['title'] ?? '', 180);
            if ($title === '') throw new RuntimeException('A title is required.');
            $p = ['title' => $title, 'detail' => $text($a['detail'] ?? ''), 'department' => $type === 'task' ? $text($a['department'] ?? '', 60) : 'Quality',
                'priority' => in_array($a['priority'] ?? '', ['normal', 'high', 'urgent'], true) ? $a['priority'] : 'normal', 'due_date' => $date($a['due_date'] ?? '', 'Due date')];
            return [$p, ($type === 'task' ? 'Task: ' : 'Quality checkpoint: ') . $title, trim($p['detail'] . "\n" . ($p['department'] ?: 'Unassigned') . ($p['due_date'] ? ', due ' . fmt_date($p['due_date']) : ''))];
        case 'sample':
            $st = ai_style((string) $a['style']); $c = !empty($a['customer']) ? ai_customer((string) $a['customer']) : null;
            $stage = in_array($a['stage'] ?? '', ['proto', 'fit', 'size_set', 'pre_production', 'production'], true) ? $a['stage'] : 'proto';
            return [['style_id' => (int) $st['id'], 'customer_id' => $c['id'] ?? null, 'stage' => $stage, 'due_date' => $date($a['due_date'] ?? '', 'Due date')], ucfirst(str_replace('_', ' ', $stage)) . " sample for {$st['name']}", ($c ? "Buyer {$c['business_name']}" : 'No buyer set')];
        case 'sales_order':
            $c = ai_customer((string) $a['customer']); $items = []; $lines = [];
            foreach ((array) ($a['items'] ?? []) as $i) {
                $sku = ai_need(mfg_row("SELECT * FROM products WHERE code = :c AND item_type <> 'material' AND is_active = 1", [':c' => trim((string) ($i['sku'] ?? ''))]), "SKU '" . ($i['sku'] ?? '') . "'");
                $q = (int) ($i['qty'] ?? 0); if ($q <= 0) throw new RuntimeException('Every line needs a quantity.');
                $items[] = ['product_id' => (int) $sku['id'], 'pack_factor' => 1, 'pack_qty' => $q, 'unit_price' => $i['unit_price'] ?? null];
                $lines[] = number_format($q) . " × {$sku['code']} {$sku['name']}";
            }
            if (!$items) throw new RuntimeException('Add at least one line.');
            $p = ['customer_id' => (int) $c['id'], 'warehouse_id' => (int) mfg_val("SELECT id FROM warehouses WHERE is_active = 1 ORDER BY type = 'finished' DESC, id LIMIT 1"), 'order_date' => app_today(),
                'required_date' => $date($a['required_date'] ?? '', 'Delivery date'), 'payment_type' => 'credit', 'customer_po_ref' => $text($a['customer_po_ref'] ?? '', 60), 'notes' => $text($a['notes'] ?? '', 500)];
            return [['order' => $p, 'items' => $items], "Draft order for {$c['business_name']}", implode("\n", $lines) . ($p['required_date'] ? "\nDelivery " . fmt_date($p['required_date']) : '') . "\nPrices come from the price list unless you may override them."];
        case 'milestone_update':
            [$so] = ai_order((string) $a['order']); $so = ai_need($so, 'Sales order');
            $t = ai_need(mfg_row('SELECT * FROM tna_tasks WHERE so_id = :s AND name LIKE :n ORDER BY seq LIMIT 1', [':s' => $so['id'], ':n' => ai_like((string) $a['milestone'])]), 'Milestone');
            $status = in_array($a['status'] ?? '', ['pending', 'in_progress', 'completed'], true) ? $a['status'] : 'in_progress';
            return [['task_id' => (int) $t['id'], 'status' => $status, 'remarks' => $text($a['remarks'] ?? '', 250)], "{$so['so_no']}: {$t['name']} → " . str_replace('_', ' ', $status), $text($a['remarks'] ?? '', 250)];
        case 'buyer_email':
            $c = ai_customer((string) $a['customer']);
            $p = ['to' => (string) $c['email'], 'subject' => $text($a['subject'] ?? '', 200), 'body' => $text($a['body'] ?? '', 4000)];
            return [$p, "Email draft to {$c['business_name']}", 'To: ' . ($p['to'] ?: '(no email on file)') . "\nSubject: {$p['subject']}\n\n{$p['body']}"];
    }
    throw new RuntimeException('Unknown action.');
}

/** Run an approved payload. Returns [message, app url]. */
function ai_action_execute(string $type, array $p): array
{
    $pdo = db();
    switch ($type) {
        case 'purchase_requisition':
            $ids = mrp_create_pos($p['items']);
            return [count($ids) . ' draft purchase order(s) created. Submit them for approval when ready.', '/purchasing/order_view.php?id=' . $ids[0]];
        case 'rfq':
            $no = next_no('rfq', 'RFQ');
            $pdo->prepare('INSERT INTO rfqs (rfq_no, material_id, qty, needed_by, notes, created_by) VALUES (?,?,?,?,?,?)')->execute([$no, $p['material_id'], $p['qty'], $p['needed_by'], $p['notes'] ?: null, current_user()['id']]);
            log_activity('rfq_create', "$no opened", 'rfq', (int) $pdo->lastInsertId());
            return ["$no opened. Record supplier quotes to compare them.", '/purchasing/rfqs.php'];
        case 'maintenance_job':
            machine_report_job($p['machine_id'], $p['kind'], $p['problem'], $p['severity'], null, null);
            return ['Maintenance job logged.', '/mfg/maintenance.php'];
        case 'schedule_line':
            if (!empty($p['schedule_id'])) schedule_reassign((int) $p['schedule_id'], $p['line_id'], $p['start'], $p['end']);
            else schedule_add($p['mo_id'], $p['line_id'], $p['qty'], $p['start'], $p['end'], 'Planned with AI copilot');
            return ['Schedule updated.', '/mfg/planning.php'];
        case 'manufacturing_order':
            $ids = mo_from_so($p['so_id'], array_filter(['line_id' => $p['line_id'], 'start_date' => $p['start_date'], 'priority' => $p['priority']]));
            return [count($ids) . ' draft manufacturing order(s) created.', '/mfg/order_view.php?id=' . $ids[0]];
        case 'task':
        case 'quality_checkpoint':
            $pdo->prepare("INSERT INTO tasks (title, detail, department, priority, due_date, source, created_by) VALUES (?,?,?,?,?,'copilot',?)")
                ->execute([$p['title'], $p['detail'] ?: null, $p['department'] ?: null, $p['priority'], $p['due_date'], current_user()['id']]);
            log_activity('task_create', $p['title'], 'task', (int) $pdo->lastInsertId());
            return ['Task created.', '/ai/tasks.php'];
        case 'sample':
            $no = next_no('sample', 'SMP');
            $pdo->prepare('INSERT INTO samples (sample_no, style_id, customer_id, stage, due_date) VALUES (?,?,?,?,?)')->execute([$no, $p['style_id'], $p['customer_id'], $p['stage'], $p['due_date']]);
            log_activity('sample_create', "$no requested", 'sample', (int) $pdo->lastInsertId());
            return ["$no requested.", '/merch/samples.php'];
        case 'sales_order':
            $id = so_save(null, $p['order'], $p['items']);
            return ['Draft order saved. Review it, then submit it.', '/sales/order_view.php?id=' . $id];
        case 'milestone_update':
            $done = $p['status'] === 'completed'; $started = $p['status'] !== 'pending';
            $t = mfg_row('SELECT * FROM tna_tasks WHERE id = :i', [':i' => $p['task_id']]);
            tna_update($p['task_id'], $p['status'], $started ? ($t['actual_start'] ?: app_today()) : null, $done ? app_today() : null, $p['remarks']);
            return ['Milestone updated.', '/mfg/tna_view.php?so=' . $t['so_id']];
        case 'buyer_email':
            log_activity('email_draft', 'Buyer email drafted: ' . $p['subject']);
            return ['Draft ready. Nothing has been sent: open it in your mail app.', 'mailto:' . rawurlencode($p['to']) . '?subject=' . rawurlencode($p['subject']) . '&body=' . rawurlencode($p['body'])];
    }
    throw new RuntimeException('Unknown action.');
}

/** Create a proposal; in 'auto' mode run it straight away when the user is allowed to. */
function ai_action_propose(array $user, string $type, array $input, ?int $conversationId, string $mode = 'ask'): array
{
    $def = ai_action_types()[$type] ?? null;
    if (!$def) throw new RuntimeException('Unknown action.');
    if ($mode === 'read') throw new RuntimeException('The user chose "Answers only": do not prepare changes.');
    [$payload, $title, $summary] = ai_action_prepare($type, $input);
    db()->prepare('INSERT INTO ai_actions (user_id, conversation_id, agent, type, title, summary, payload) VALUES (?,?,?,?,?,?,?)')
        ->execute([$user['id'], $conversationId, $def[0], $type, mb_substr($title, 0, 190), $summary, json_encode($payload)]);
    $id = (int) db()->lastInsertId();
    if ($mode === 'auto' && ai_allowed($user, $def[2])) {
        try { ai_action_decide($user, $id, true); } catch (Throwable $e) { /* the card shows the failure */ }
    }
    return ai_action_card($user, $id);
}

/** Actions with no permission of their own (tasks) belong to the person who asked, or to a planner. */
function ai_may_decide(array $user, array $action): bool
{
    $def = ai_action_types()[$action['type']] ?? null;
    if (!$def) return false;
    if ($def[2] === '') return (int) $action['user_id'] === (int) $user['id'] || user_can($user, 'planning.manage');
    return ai_allowed($user, $def[2]);
}

function ai_action_card(array $user, int $id): array
{
    $a = mfg_row('SELECT a.*, u.full_name AS requested_by FROM ai_actions a JOIN users u ON u.id = a.user_id WHERE a.id = :i', [':i' => $id]);
    if (!$a) throw new RuntimeException('Action not found.');
    $def = ai_action_types()[$a['type']] ?? null;
    $url = (string) $a['ref_url'];
    return ['id' => (int) $a['id'], 'type' => $a['type'], 'label' => $def[1] ?? $a['type'], 'title' => $a['title'], 'summary' => $a['summary'], 'status' => $a['status'], 'result' => $a['result'],
        'url' => $url === '' ? '' : (str_starts_with($url, 'mailto:') ? $url : app_url($url)), 'can_decide' => ai_may_decide($user, $a), 'requested_by' => $a['requested_by'], 'created_at' => $a['created_at']];
}

function ai_action_decide(array $user, int $id, bool $approve): array
{
    $a = mfg_row('SELECT * FROM ai_actions WHERE id = :i', [':i' => $id]);
    if (!$a) throw new RuntimeException('Action not found.');
    $allowed = ai_may_decide($user, $a);
    // The requester may always withdraw their own proposal.
    if (!$allowed && !(!$approve && (int) $a['user_id'] === (int) $user['id'])) throw new RuntimeException('You do not have permission to decide this action.');
    // Claim it first so two clicks cannot run it twice.
    $claim = db()->prepare("UPDATE ai_actions SET status = ?, decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'pending'");
    $claim->execute([$approve ? 'executed' : 'rejected', $user['id'], $id]);
    if ($claim->rowCount() !== 1) throw new RuntimeException('This action has already been decided.');
    if ($approve) {
        try {
            [$msg, $url] = ai_action_execute($a['type'], json_decode($a['payload'], true));
            db()->prepare('UPDATE ai_actions SET result = ?, ref_url = ? WHERE id = ?')->execute([$msg, $url, $id]);
            log_activity('ai_action', "Approved AI proposal #$id: {$a['title']}", 'ai_action', $id);
        } catch (Throwable $e) {
            $msg = $e instanceof RuntimeException ? $e->getMessage() : 'The change could not be applied.';
            if (!$e instanceof RuntimeException) error_log('ai_action ' . $id . ': ' . $e->getMessage());
            db()->prepare("UPDATE ai_actions SET status = 'failed', result = ? WHERE id = ?")->execute([mb_substr($msg, 0, 250), $id]);
        }
    }
    return ai_action_card($user, $id);
}

/** Turn a feasibility result into the proposals of an order plan. */
function ai_plan_proposals(array $user, array $plan, ?int $conversationId, string $mode): array
{
    $cards = [];
    $label = number_format($plan['qty']) . ' × ' . $plan['style'] . ' (delivery ' . fmt_date($plan['delivery_date']) . ')';
    $day = fn(string $d) => max($d, app_today());
    $todo = [];
    if ($plan['shortages']) $todo[] = ['purchase_requisition', ['items' => array_map(fn($s) => ['material' => $s['code'], 'qty' => $s['qty']], $plan['shortages'])]];
    $todo[] = ['task', ['title' => "Plan production: $label", 'detail' => 'Materials ready ' . fmt_date($plan['material_ready']) . '. Sewing from ' . fmt_date($plan['sewing_start']) . '. Lines: '
        . implode(', ', array_map(fn($l) => "{$l['line']} {$l['qty']} pcs", $plan['lines'])), 'department' => 'Planning', 'priority' => 'high', 'due_date' => $day(date('Y-m-d', strtotime(app_today() . ' +2 days')))]];
    $todo[] = ['quality_checkpoint', ['title' => "Pre-production and inline checks: {$plan['style']}", 'detail' => "Fabric inspection on receipt, first-bundle check, inline checks each shift and final AQL 2.5 inspection for $label.", 'due_date' => $day($plan['sewing_start'])]];
    foreach ($todo as [$type, $input]) {
        if (!ai_allowed($user, ai_action_types()[$type][2]) && $type !== 'purchase_requisition') continue;
        try { $cards[] = ai_action_propose($user, $type, $input, $conversationId, $mode); } catch (RuntimeException $e) { /* skip what cannot be prepared */ }
    }
    return $cards;
}
