<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_permission('settings.manage');

$pdo = db();
$fields = [
    'company_name' => 'text', 'company_address' => 'text', 'company_phone' => 'text', 'company_email' => 'text', 'tax_name' => 'text', 'tax_no' => 'text',
    'currency_symbol' => 'text', 'allocation_policy' => 'policy', 'expiry_warning_days' => 'int', 'expiry_critical_days' => 'int',
    'credit_include_open_orders' => 'bool', 'flag_overdue_customers' => 'bool', 'max_rep_discount_pct' => 'pct', 'po_approval_threshold' => 'money',
    'invoice_match_tolerance_pct' => 'pct', 'std_labour_rate_hour' => 'money', 'overhead_rate_hour' => 'money', 'fabric_wastage_alert_pct' => 'pct',
    'epf_employee_pct' => 'pct', 'epf_employer_pct' => 'pct', 'etf_pct' => 'pct', 'ot_multiplier' => 'money', 'working_days_month' => 'int', 'working_hours_day' => 'int', 'apit_slabs' => 'text', 'min_order_margin_pct' => 'pct', 'so_prefix' => 'code', 'po_prefix' => 'code', 'grn_prefix' => 'code', 'dn_prefix' => 'code', 'inv_prefix' => 'code',
];
$current = [];
foreach ($pdo->query('SELECT setting_key, setting_value FROM settings') as $row) $current[$row['setting_key']] = $row['setting_value'];

if (is_post() && input($_POST, 'section') === 'ai') {
    verify_csrf();
    $base = rtrim(input($_POST, 'base_url'), '/');
    if ($base !== '' && !preg_match('#^https?://#', $base)) { flash('error', 'The API address must start with https://'); redirect('/settings.php#ai'); }
    $changes = [
        'effort' => in_array(input($_POST, 'effort'), AI_THINKING, true) ? input($_POST, 'effort') : 'low',
        'base_url' => $base,
        'memory' => ['enabled' => isset($_POST['memory_enabled'])] + ai_config()['memory'],
    ];
    // The key is write-only: blank keeps the stored one.
    if (input($_POST, 'api_key') !== '') $changes['api_key'] = input($_POST, 'api_key');
    if (isset($_POST['clear_key'])) $changes['api_key'] = '';
    ai_config_save($changes);
    log_activity('settings_update', 'AI copilot settings changed');
    flash('success', 'AI settings saved.');
    redirect('/settings.php#ai');
}

if (is_post()) {
    verify_csrf();
    $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE setting_value = :v2');
    $changes = [];
    foreach ($fields as $field => $type) {
        $value = match ($type) {
            'bool' => isset($_POST[$field]) ? '1' : '0',
            'pct' => (string) max(0, min(100, input_float($_POST, $field))),
            'money' => (string) max(0, input_float($_POST, $field)),
            'int' => (string) max(0, input_int($_POST, $field)),
            'policy' => in_array(input($_POST, $field), ['fefo', 'fifo'], true) ? input($_POST, $field) : 'fifo',
            'code' => strtoupper(preg_replace('/[^A-Z0-9]/i', '', input($_POST, $field))) ?: ($current[$field] ?? 'DOC'),
            default => input($_POST, $field),
        };
        if (($current[$field] ?? null) !== $value) $changes[] = $field . ': "' . ($current[$field] ?? '') . '" → "' . $value . '"';
        $stmt->execute([':k' => $field, ':v' => $value, ':v2' => $value]);
    }
    if ($changes) log_activity('settings_update', 'Changed settings — ' . implode('; ', $changes));
    flash('success', $changes ? 'Settings saved.' : 'No changes to save.');
    redirect('/settings.php');
}
$v = fn($k, $d = '') => e($current[$k] ?? $d);
$chk = fn($k, $d = '0') => ($current[$k] ?? $d) === '1' ? 'checked' : '';

$pageTitle = 'Settings';
require __DIR__ . '/includes/header.php';
page_header('Settings', 'Company details, costing rates, payroll rules, credit control and approval rules.');
?>
<form method="post">
  <?= csrf_field() ?>
  <div class="grid grid-2">
    <div class="card">
      <h3 class="mb-4">Company details</h3>
      <div class="form-group"><label>Company name</label><input class="form-control" type="text" name="company_name" value="<?= $v('company_name') ?>" maxlength="150"></div>
      <div class="form-group"><label>Address</label><input class="form-control" type="text" name="company_address" value="<?= $v('company_address') ?>" maxlength="255"></div>
      <div class="form-row">
        <div class="form-group"><label>Phone</label><input class="form-control" type="text" name="company_phone" value="<?= $v('company_phone') ?>" maxlength="30"></div>
        <div class="form-group"><label>Email</label><input class="form-control" type="email" name="company_email" value="<?= $v('company_email') ?>" maxlength="150"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Tax name</label><input class="form-control" type="text" name="tax_name" value="<?= $v('tax_name', 'VAT') ?>" maxlength="20"></div>
        <div class="form-group"><label>Tax registration no.</label><input class="form-control" type="text" name="tax_no" value="<?= $v('tax_no') ?>" maxlength="40" placeholder="Printed on invoices"></div>
        <div class="form-group"><label>Currency symbol</label><input class="form-control" type="text" name="currency_symbol" value="<?= $v('currency_symbol', 'Rs.') ?>" maxlength="10"></div>
      </div>
      <h3 class="mb-4 mt-4">Document numbering</h3>
      <div class="form-row">
        <div class="form-group"><label>Sales order</label><input class="form-control mono" type="text" name="so_prefix" value="<?= $v('so_prefix', 'SO') ?>" maxlength="8"></div>
        <div class="form-group"><label>Delivery note</label><input class="form-control mono" type="text" name="dn_prefix" value="<?= $v('dn_prefix', 'DN') ?>" maxlength="8"></div>
        <div class="form-group"><label>Invoice</label><input class="form-control mono" type="text" name="inv_prefix" value="<?= $v('inv_prefix', 'INV') ?>" maxlength="8"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Purchase order</label><input class="form-control mono" type="text" name="po_prefix" value="<?= $v('po_prefix', 'PO') ?>" maxlength="8"></div>
        <div class="form-group"><label>Goods receipt</label><input class="form-control mono" type="text" name="grn_prefix" value="<?= $v('grn_prefix', 'GRN') ?>" maxlength="8"></div>
      </div>
    </div>
    <div class="grid">
      <div class="card">
        <h3 class="mb-4">Manufacturing &amp; costing</h3>
        <div class="form-row">
          <div class="form-group"><label>Standard labour rate (LKR / worker-hour)</label><input class="form-control" type="number" step="0.01" min="0" name="std_labour_rate_hour" value="<?= $v('std_labour_rate_hour', '160') ?>"><div class="form-hint">Used when a line has no employees to average.</div></div>
          <div class="form-group"><label>Overhead rate (LKR / worker-hour)</label><input class="form-control" type="number" step="0.01" min="0" name="overhead_rate_hour" value="<?= $v('overhead_rate_hour', '95') ?>"><div class="form-hint">Applies factory overhead to each order.</div></div>
        </div>
        <div class="form-group"><label>Minimum order margin (%)</label><input class="form-control" type="number" step="0.5" min="0" max="100" name="min_order_margin_pct" value="<?= $v('min_order_margin_pct', '20') ?>"></div>
        <div class="form-group mb-0"><label>Fabric wastage alert (% over plan)</label><input class="form-control" type="number" step="0.5" min="0" max="100" name="fabric_wastage_alert_pct" value="<?= $v('fabric_wastage_alert_pct', '3') ?>"></div>
      </div>
      <div class="card">
        <h3 class="mb-4">Payroll (Sri Lanka)</h3>
        <div class="form-row">
          <div class="form-group"><label>EPF employee %</label><input class="form-control" type="number" step="0.1" min="0" max="100" name="epf_employee_pct" value="<?= $v('epf_employee_pct', '8') ?>"></div>
          <div class="form-group"><label>EPF employer %</label><input class="form-control" type="number" step="0.1" min="0" max="100" name="epf_employer_pct" value="<?= $v('epf_employer_pct', '12') ?>"></div>
          <div class="form-group"><label>ETF %</label><input class="form-control" type="number" step="0.1" min="0" max="100" name="etf_pct" value="<?= $v('etf_pct', '3') ?>"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label>Overtime multiplier</label><input class="form-control" type="number" step="0.1" min="1" name="ot_multiplier" value="<?= $v('ot_multiplier', '1.5') ?>"></div>
          <div class="form-group"><label>Working days / month</label><input class="form-control" type="number" min="1" max="31" name="working_days_month" value="<?= $v('working_days_month', '26') ?>"></div>
          <div class="form-group"><label>Hours / day</label><input class="form-control" type="number" min="1" max="24" name="working_hours_day" value="<?= $v('working_hours_day', '8') ?>"></div>
        </div>
        <div class="form-group mb-0"><label>APIT monthly slabs</label><input class="form-control mono" type="text" name="apit_slabs" value="<?= $v('apit_slabs') ?>" placeholder="upTo:rate%, …, *:rate%"><div class="form-hint">Enter the current Inland Revenue table. Left empty, no APIT is deducted.</div></div>
      </div>
      <div class="card">
        <h3 class="mb-4">Credit control &amp; approvals</h3>
        <label class="check mb-2"><input type="checkbox" name="credit_include_open_orders" <?= $chk('credit_include_open_orders', '1') ?>> Count confirmed, not-yet-invoiced orders towards a customer’s credit exposure</label><br>
        <label class="check mb-3"><input type="checkbox" name="flag_overdue_customers" <?= $chk('flag_overdue_customers', '1') ?>> Flag credit orders from customers who have overdue invoices</label>
        <div class="form-row">
          <div class="form-group"><label>Max discount a sales rep can give (%)</label><input class="form-control" type="number" step="0.5" min="0" max="100" name="max_rep_discount_pct" value="<?= $v('max_rep_discount_pct', '5') ?>"><div class="form-hint">Beyond this, the order needs a Sales Manager’s approval.</div></div>
          <div class="form-group"><label>Purchase orders need approval from (LKR)</label><input class="form-control" type="number" step="1000" min="0" name="po_approval_threshold" value="<?= $v('po_approval_threshold', '500000') ?>"><div class="form-hint">0 = never. Orders at or above this value go to Accounts for sign-off.</div></div>
        </div>
        <div class="form-group mb-0"><label>Supplier invoice match tolerance (%)</label><input class="form-control" type="number" step="0.1" min="0" max="100" name="invoice_match_tolerance_pct" value="<?= $v('invoice_match_tolerance_pct', '1') ?>"><div class="form-hint">Invoices within this % of the goods received are marked “matched”; others are flagged for review.</div></div>
      </div>
    </div>
  </div>
  <div class="form-actions"><button type="submit" class="btn btn-primary btn-lg"><?= icon('save', 16) ?> Save settings</button></div>
</form>

<?php $ai = ai_config(true); ?>
<form method="post" class="card mt-4" id="ai">
  <?= csrf_field() ?><input type="hidden" name="section" value="ai">
  <h3 class="mb-4"><?= icon('sparkles', 17) ?> AI copilot</h3>
  <div class="form-row">
    <div class="form-group"><label>Gemini API key</label><input class="form-control mono" type="password" name="api_key" autocomplete="new-password" placeholder="<?= $ai['api_key'] ? 'Saved. Leave blank to keep it' : 'Not set: data mode' ?>">
      <?php if ($ai['api_key']): ?><label class="check"><input type="checkbox" name="clear_key"> Remove the saved key</label><?php endif; ?></div>
    <div class="form-group"><label>Model</label><input class="form-control mono" type="text" value="<?= e(AI_MODEL) ?>" readonly></div>
    <div class="form-group"><label>Thinking level</label><select class="form-control" name="effort"><?php foreach (AI_THINKING as $k): ?><option value="<?= $k ?>" <?= $ai['effort'] === $k ? 'selected' : '' ?>><?= ucfirst($k) ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="form-group"><label>API address (optional)</label><input class="form-control" type="url" name="base_url" value="<?= e($ai['base_url']) ?>" placeholder="https://generativelanguage.googleapis.com"></div>
  <label class="check mb-3"><input type="checkbox" name="memory_enabled" <?= $ai['memory']['enabled'] ? 'checked' : '' ?>> Long-term memory with TencentDB Agent Memory (start it with <code>npm start</code> in the memory-gateway folder)</label>
  <div class="form-hint mb-3">With a key set, questions and the records needed to answer them are sent to Google’s Gemini API. Create a key in Google AI Studio. The key is stored in config/ai.local.json, which is not committed.</div>
  <button type="submit" class="btn btn-primary">Save AI settings</button>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
