<?php
/** Sidebar navigation (grouped by the order-to-delivery flow, permission-aware).
 *  Rendered inside a closure so its loop variables never leak into the page. */
(function (array $navBadges) {
$user = current_user();
$script = $_SERVER['SCRIPT_NAME'] ?? '';
$base = rtrim(parse_url(APP_URL, PHP_URL_PATH) ?: '', '/');
$rel = substr($script, strlen($base));

// [href, label, icon, permission(s), [active path prefixes], badge key]
$sections = [
    'Overview' => [
        ['/index.php', 'Dashboard', 'layout-grid', 'dashboard.view', ['/index.php']],
        ['/ai/chat.php', 'AI Assistant', 'sparkles', [], ['/ai/chat.php']],
        ['/ai/briefing.php', 'AI Briefing', 'newspaper', [], ['/ai/briefing.php'], 'ai'],
        ['/ai/agents.php', 'AI Agents', 'bot', [], ['/ai/agents.php']],
        ['/ai/tasks.php', 'Tasks & Approvals', 'list-checks', [], ['/ai/tasks.php'], 'approvals'],
    ],
    'Sales' => [
        ['/sales/orders.php', 'Customer Orders', 'clipboard-list', 'sales.view', ['/sales/orders.php', '/sales/order_'], 'orders'],
        ['/sales/customers.php', 'Customers', 'contact', 'customers.view', ['/sales/customer']],
        ['/sales/deliveries.php', 'Dispatch', 'truck', 'delivery.view', ['/sales/deliver', '/sales/delivery_', '/warehouse/fulfilment.php'], 'pick'],
        ['/sales/shipments.php', 'Shipments', 'ship', 'delivery.view', ['/sales/shipments.php']],
        ['/sales/invoices.php', 'Invoices', 'receipt', 'invoices.view', ['/sales/invoice']],
        ['/sales/payments.php', 'Collections', 'hand-coins', 'invoices.view', ['/sales/payment']],
        ['/sales/returns.php', 'Returns & Credits', 'undo-2', 'returns.create', ['/sales/return', '/sales/credit_notes'], 'returns'],
    ],
    'Merchandising' => [
        ['/merch/buyers.php', 'Buyer Requirements', 'book-user', 'customers.view', ['/merch/buyers.php']],
        ['/merch/techpacks.php', 'Tech Packs', 'file-text', 'catalog.view', ['/merch/techpacks.php']],
        ['/merch/samples.php', 'Samples', 'swatch-book', 'tna.view', ['/merch/samples.php']],
        ['/merch/quotations.php', 'Quotations', 'file-spreadsheet', 'costing.view', ['/merch/quotations.php']],
    ],
    'Planning' => [
        ['/mfg/planning.php', 'Production Planning', 'calendar-range', 'mfg.view', ['/mfg/planning.php']],
        ['/mfg/mrp.php', 'Material Requirements', 'calculator', 'mrp.view', ['/mfg/mrp.php'], 'mrp'],
        ['/mfg/tna.php', 'Time & Action (TNA)', 'timer', 'tna.view', ['/mfg/tna'], 'tna'],
        ['/mfg/workstudy.php', 'Work Study', 'ruler', 'mfg.view', ['/mfg/workstudy.php']],
    ],
    'Production' => [
        ['/mfg/orders.php', 'Manufacturing Orders', 'clipboard-list', 'mfg.view', ['/mfg/orders.php', '/mfg/order_'], 'mo'],
        ['/mfg/cutting.php', 'Cutting', 'scissors', 'mfg.view', ['/mfg/cutting']],
        ['/mfg/scan.php', 'Bundle Scan', 'scan-line', 'mfg.view', ['/mfg/scan.php']],
        ['/mfg/production.php', 'Sewing & WIP', 'shirt', 'mfg.view', ['/mfg/production', '/mfg/lines.php']],
        ['/mfg/finishing.php', 'Finishing & Packing', 'package-check', 'mfg.view', ['/mfg/finishing.php']],
        ['/mfg/quality.php', 'Quality Control', 'badge-check', 'mfg.view', ['/mfg/quality.php', '/mfg/inspection', '/mfg/defects.php'], 'qc'],
    ],
    'Stores' => [
        ['/mfg/materials.php', 'Raw Materials', 'boxes', 'mfg.view', ['/mfg/materials.php', '/mfg/issue.php'], 'rm'],
        ['/mfg/rolls.php', 'Fabric Rolls', 'scroll', 'mfg.view', ['/mfg/rolls.php']],
        ['/mfg/issues.php', 'Material Issues', 'arrow-right-from-line', 'mfg.view', ['/mfg/issues.php']],
        ['/mfg/fg_stock.php', 'Finished Goods', 'package', 'mfg.view', ['/mfg/fg_stock.php']],
        ['/warehouse/stock.php', 'Stock & Movements', 'warehouse', 'inventory.view', ['/warehouse/stock.php', '/warehouse/product_stock.php', '/warehouse/warehouses.php', '/warehouse/movements.php', '/warehouse/transfer']],
        ['/warehouse/adjustments.php', 'Adjustments & Counts', 'clipboard-check', 'inventory.view', ['/warehouse/adjustment', '/warehouse/count'], 'stock'],
    ],
    'Purchasing' => [
        ['/purchasing/rfqs.php', 'RFQs', 'messages-square', 'purchase.view', ['/purchasing/rfqs.php']],
        ['/purchasing/orders.php', 'Purchase Orders', 'file-text', 'purchase.view', ['/purchasing/orders.php', '/purchasing/order_'], 'po'],
        ['/purchasing/receipts.php', 'Goods Received', 'package-plus', 'purchase.view', ['/purchasing/receipts.php', '/purchasing/receive.php', '/purchasing/grn_']],
        ['/purchasing/bills.php', 'Supplier Invoices', 'file-spreadsheet', 'purchase.view', ['/purchasing/bill']],
        ['/purchasing/payments.php', 'Supplier Payments', 'banknote', 'purchase.view', ['/purchasing/payment', '/purchasing/returns.php']],
        ['/purchasing/suppliers.php', 'Suppliers', 'building-2', 'suppliers.view', ['/purchasing/supplier']],
    ],
    'Product Design' => [
        ['/catalog/products.php', 'Styles & Products', 'shirt', 'catalog.view', ['/catalog/products.php', '/catalog/product_', '/catalog/categories.php']],
        ['/mfg/boms.php', 'Bills of Materials', 'list-tree', 'mfg.view', ['/mfg/bom']],
        ['/catalog/pricing.php', 'Price Lists', 'tags', 'catalog.view', ['/catalog/pricing.php']],
    ],
    'People & Plant' => [
        ['/hr/employees.php', 'Employees', 'users', 'hr.view', ['/hr/employee']],
        ['/hr/attendance.php', 'Attendance', 'calendar-check', 'hr.view', ['/hr/attendance.php']],
        ['/hr/payroll.php', 'Payroll', 'wallet', 'payroll.manage', ['/hr/payroll.php', '/hr/payslip.php']],
        ['/hr/advances.php', 'Salary Advances', 'banknote', 'payroll.manage', ['/hr/advances.php']],
        ['/hr/skills.php', 'Skills & Training', 'award', 'hr.view', ['/hr/skills.php', '/hr/training.php']],
        ['/mfg/machines.php', 'Machines', 'cog', 'machines.view', ['/mfg/machine'], 'machines'],
        ['/mfg/maintenance.php', 'Maintenance', 'wrench', 'machines.view', ['/mfg/maintenance.php']],
        ['/mfg/spares.php', 'Spare Parts', 'package-search', 'machines.view', ['/mfg/spares.php']],
    ],
    'Finance' => [
        ['/finance/expenses.php', 'Expenses', 'receipt-text', 'finance.view', ['/finance/expenses.php']],
        ['/finance/cashbook.php', 'Cash & Bank', 'landmark', 'finance.view', ['/finance/cashbook.php']],
        ['/finance/receivables.php', 'Receivables', 'hand-coins', 'finance.view', ['/finance/receivables.php']],
        ['/finance/payables.php', 'Payables', 'file-clock', 'finance.view', ['/finance/payables.php']],
        ['/mfg/costing.php', 'Production Costing', 'calculator', 'costing.view', ['/mfg/costing']],
        ['/finance/ledger.php', 'General Ledger', 'book-open', 'finance.view', ['/finance/ledger.php', '/finance/journal.php']],
        ['/finance/statements.php', 'Financial Statements', 'scale', 'reports.finance', ['/finance/statements.php']],
    ],
    'Insights' => [
        ['/reports/index.php', 'Reports', 'bar-chart-3', 'reports.view', ['/reports/']],
    ],
    'Administration' => [
        ['/users.php', 'Staff & Roles', 'user-cog', 'users.manage', ['/users.php']],
        ['/audit.php', 'Audit Log', 'shield-check', 'audit.view', ['/audit.php']],
        ['/settings.php', 'Settings', 'settings', 'settings.manage', ['/settings.php']],
    ],
];
?>
<aside class="sidebar" id="sidebar">
  <div class="brand-block">
    <div class="brutal-logo"><span class="mark">CT</span><span class="word"><?= e(APP_NAME) ?></span></div>
    <span class="brand-sub">Garment Manufacturing ERP</span>
  </div>

  <?php foreach ($sections as $heading => $items):
      $visible = array_filter($items, fn($it) => $it[3] === [] || can_any((array) $it[3]));
      if (!$visible) continue; ?>
    <div class="nav-section">
      <div class="nav-heading"><?= e($heading) ?></div>
      <nav class="nav-group">
        <?php foreach ($visible as $it):
            $active = false;
            foreach ($it[4] as $match) { if (str_starts_with($rel, $match)) { $active = true; break; } }
            $badge = isset($it[5]) ? (int) ($navBadges[$it[5]] ?? 0) : 0; ?>
          <a class="nav-item <?= $active ? 'active' : '' ?>" href="<?= e(app_url($it[0])) ?>">
            <?= icon($it[2], 18) ?><span class="nav-label"><?= e($it[1]) ?></span>
            <?php if ($badge > 0): ?><span class="nav-count" title="Needs attention"><?= $badge ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
    </div>
  <?php endforeach; ?>

  <div class="sidebar-footer">
    <div class="user-chip">
      <div class="avatar"><?= e(strtoupper(substr($user['full_name'] ?? '?', 0, 1))) ?></div>
      <div class="who">
        <div class="name"><?= e($user['full_name'] ?? '') ?></div>
        <div class="role"><?= e(role_label($user['role'] ?? '')) ?></div>
      </div>
    </div>
  </div>
</aside>
<div class="sidebar-backdrop" data-nav-close></div>
<?php })($navBadges ?? []); ?>
