<?php
/** Module tab bars. Each entry: [href, label, permission, icon, [alias scripts]] */

function nav_catalog(): void
{
    render_subnav([
        ['/catalog/products.php', 'Styles & products', 'catalog.view', 'shirt', ['/catalog/product_form.php', '/catalog/product_view.php']],
        ['/mfg/boms.php', 'Bills of materials', 'mfg.view', 'list-tree', ['/mfg/bom_form.php', '/mfg/bom_view.php']],
        ['/catalog/pricing.php', 'Price lists', 'catalog.view', 'tags'],
        ['/catalog/categories.php', 'Categories', 'catalog.manage', 'folder-tree'],
    ]);
}

function nav_customers(): void
{
    render_subnav([
        ['/sales/customers.php', 'Customers', 'customers.view', 'contact', ['/sales/customer_form.php', '/sales/customer_view.php']],
        ['/sales/customer_categories.php', 'Customer categories', 'pricing.manage', 'users-round'],
    ]);
}

function nav_sales(): void
{
    render_subnav([
        ['/sales/shipments.php', 'Shipments', 'delivery.view', 'ship'],
        ['/sales/orders.php', 'Customer orders', 'sales.view', 'clipboard-list', ['/sales/order_form.php', '/sales/order_view.php']],
        ['/sales/deliveries.php', 'Dispatch', 'delivery.view', 'truck', ['/sales/delivery_view.php']],
        ['/sales/invoices.php', 'Invoices', 'invoices.view', 'receipt', ['/sales/invoice_view.php', '/sales/invoice_create.php']],
        ['/sales/payments.php', 'Collections', 'invoices.view', 'hand-coins', ['/sales/payment_form.php']],
        ['/sales/returns.php', 'Returns & credit notes', 'returns.create', 'undo-2', ['/sales/return_form.php', '/sales/return_view.php', '/sales/credit_notes.php']],
    ]);
}

function nav_merch(): void
{
    render_subnav([
        ['/merch/buyers.php', 'Buyer requirements', 'customers.view', 'contact'],
        ['/merch/techpacks.php', 'Tech packs', 'catalog.view', 'file-text'],
        ['/merch/samples.php', 'Samples', 'tna.view', 'swatch-book'],
        ['/merch/quotations.php', 'Quotations', 'costing.view', 'file-spreadsheet'],
    ]);
}

function nav_planning(): void
{
    render_subnav([
        ['/mfg/planning.php', 'Production planning', 'mfg.view', 'calendar-range'],
        ['/mfg/mrp.php', 'Material requirements', 'mrp.view', 'calculator'],
        ['/mfg/tna.php', 'Time & action', 'tna.view', 'timer', ['/mfg/tna_view.php']],
        ['/mfg/lines.php', 'Production lines', 'mfg.view', 'factory'],
        ['/mfg/workstudy.php', 'Work study & balancing', 'mfg.view', 'ruler'],
    ]);
}

function nav_production(): void
{
    render_subnav([
        ['/mfg/scan.php', 'Bundle scan', 'mfg.view', 'scan-line'],
        ['/mfg/orders.php', 'Manufacturing orders', 'mfg.view', 'clipboard-list', ['/mfg/order_form.php', '/mfg/order_view.php']],
        ['/mfg/cutting.php', 'Cutting', 'mfg.view', 'scissors', ['/mfg/cutting_view.php']],
        ['/mfg/production.php', 'Sewing & WIP', 'mfg.view', 'shirt', ['/mfg/production_log.php']],
        ['/mfg/finishing.php', 'Finishing & packing', 'mfg.view', 'package-check'],
        ['/mfg/quality.php', 'Quality control', 'mfg.view', 'badge-check', ['/mfg/inspection_form.php', '/mfg/inspection_view.php', '/mfg/defects.php']],
    ]);
}

function nav_stores(): void
{
    render_subnav([
        ['/mfg/materials.php', 'Raw materials', 'mfg.view', 'boxes', ['/mfg/issue.php']],
        ['/mfg/rolls.php', 'Fabric rolls', 'mfg.view', 'scroll'],
        ['/mfg/issues.php', 'Material issues', 'mfg.view', 'arrow-right-from-line'],
        ['/mfg/fg_stock.php', 'Finished goods', 'mfg.view', 'package'],
        ['/merch/buyer_materials.php', 'Buyer-owned', 'mfg.view', 'hand'],
        ['/warehouse/stock.php', 'All stock', 'inventory.view', 'warehouse', ['/warehouse/product_stock.php']],
        ['/warehouse/transfers.php', 'Transfers', 'inventory.view', 'arrow-left-right', ['/warehouse/transfer_form.php', '/warehouse/transfer_view.php']],
        ['/warehouse/adjustments.php', 'Adjustments', 'inventory.view', 'clipboard-check', ['/warehouse/adjustment_form.php', '/warehouse/adjustment_view.php']],
        ['/warehouse/counts.php', 'Stock counts', 'inventory.view', 'list-checks', ['/warehouse/count_view.php']],
        ['/warehouse/movements.php', 'Movement history', 'inventory.view', 'history'],
        ['/warehouse/warehouses.php', 'Warehouses', 'inventory.view', 'building'],
    ]);
}

function nav_warehouse(): void { nav_stores(); }

function nav_purchasing(): void
{
    render_subnav([
        ['/purchasing/rfqs.php', 'RFQs', 'purchase.view', 'messages-square'],
        ['/purchasing/orders.php', 'Purchase orders', 'purchase.view', 'file-text', ['/purchasing/order_form.php', '/purchasing/order_view.php']],
        ['/purchasing/receipts.php', 'Goods received', 'purchase.view', 'package-check', ['/purchasing/receive.php', '/purchasing/grn_view.php']],
        ['/purchasing/bills.php', 'Supplier invoices', 'purchase.view', 'file-spreadsheet', ['/purchasing/bill_form.php', '/purchasing/bill_view.php']],
        ['/purchasing/payments.php', 'Payments', 'purchase.view', 'banknote', ['/purchasing/payment_form.php']],
        ['/purchasing/returns.php', 'Returns to supplier', 'purchase.view', 'undo-2'],
        ['/purchasing/suppliers.php', 'Suppliers', 'suppliers.view', 'building-2', ['/purchasing/supplier_view.php']],
    ]);
}

function nav_people(): void
{
    render_subnav([
        ['/hr/employees.php', 'Employees', 'hr.view', 'users', ['/hr/employee_form.php']],
        ['/hr/attendance.php', 'Attendance', 'hr.view', 'calendar-check'],
        ['/hr/payroll.php', 'Payroll', 'payroll.manage', 'wallet', ['/hr/payslip.php']],
        ['/mfg/machines.php', 'Machines', 'machines.view', 'cog', ['/mfg/machine_view.php']],
        ['/mfg/maintenance.php', 'Maintenance jobs', 'machines.view', 'wrench'],
        ['/mfg/spares.php', 'Spares', 'machines.view', 'package-search'],
        ['/hr/skills.php', 'Skills', 'hr.view', 'award'],
        ['/hr/training.php', 'Training', 'hr.view', 'graduation-cap'],
        ['/hr/advances.php', 'Advances', 'payroll.manage', 'banknote'],
    ]);
}

function nav_finance(): void
{
    render_subnav([
        ['/finance/expenses.php', 'Expenses', 'finance.view', 'receipt-text'],
        ['/finance/cashbook.php', 'Cash & bank', 'finance.view', 'landmark'],
        ['/finance/receivables.php', 'Receivables', 'finance.view', 'hand-coins'],
        ['/finance/payables.php', 'Payables', 'finance.view', 'file-clock'],
        ['/mfg/costing.php', 'Production costing', 'costing.view', 'calculator', ['/mfg/costing_view.php']],
        ['/finance/ledger.php', 'General ledger', 'finance.view', 'book-open', ['/finance/journal.php']],
        ['/finance/statements.php', 'Financial statements', 'reports.finance', 'scale'],
    ]);
}

function nav_reports(): void
{
    render_subnav([
        ['/reports/index.php', 'Owner summary', 'reports.view', 'layout-grid'],
        ['/reports/production.php', 'Production', 'reports.view', 'factory'],
        ['/reports/materials.php', 'Materials & wastage', 'reports.view', 'boxes'],
        ['/reports/quality.php', 'Quality', 'reports.view', 'badge-check'],
        ['/reports/profitability.php', 'Profitability', 'costing.view', 'trending-up'],
        ['/reports/sales.php', 'Sales', 'reports.view', 'bar-chart-3'],
        ['/reports/inventory.php', 'Inventory', 'reports.view', 'warehouse'],
        ['/reports/tax.php', 'Tax', 'reports.finance', 'percent'],
    ]);
}

function nav_trace(): void { /* retained for legacy pages; traceability is now through fabric rolls and manufacturing orders */ }
