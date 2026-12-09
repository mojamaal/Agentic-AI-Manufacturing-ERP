<?php
/**
 * The specialist agents. One orchestrator answers; a specialist is a named set of
 * tools, working instructions and proactive checks (see monitor.php) that it can work with.
 */
function ai_agents(): array
{
    return [
        'orchestrator' => ['Orchestrator', 'sparkles', 'Coordinates every specialist and combines their findings.', ''],
        'order' => ['Order & Merchandising', 'clipboard-list', 'Buyer orders, milestones, samples and approvals, buyer requirements, document intake.',
            'Track milestones and buyer approvals. When a buyer PO or tech pack is attached, extract the fields, list every value you are unsure of, and ask for confirmation before preparing a record.'],
        'costing' => ['Costing', 'calculator', 'Cost estimates, quotations, estimated versus actual cost and margin.', 'Show the cost build-up and the margin against the company minimum.'],
        'material' => ['Material', 'boxes', 'Stock, shortages, fabric rolls, purchasing and suppliers.', 'Always compare requirement with free stock and open purchase orders, and check lead times against need dates.'],
        'planning' => ['Production Planning', 'calendar-range', 'Capacity, line schedules and delivery feasibility.', 'State the SMV, efficiency and working-day assumptions behind any capacity figure.'],
        'cutting' => ['Cutting', 'scissors', 'Cutting progress, fabric consumption and variance.', ''],
        'sewing' => ['Sewing', 'shirt', 'Line output, efficiency, downtime and bottlenecks.', ''],
        'quality' => ['Quality', 'badge-check', 'Inspections, defects, DHU, rework and corrective action.', 'DHU is defects per hundred units inspected.'],
        'workforce' => ['HR & Workforce', 'users', 'Attendance, skills, overtime and line staffing.', 'Share only what the question needs about named people.'],
        'maintenance' => ['Maintenance', 'wrench', 'Machine breakdowns, preventive maintenance and spares.', ''],
        'finance' => ['Finance', 'landmark', 'Profitability, cash, receivables and payables.', 'Separate booked accounting figures from planned or estimated ones.'],
        'dispatch' => ['Dispatch & Export', 'ship', 'Packing readiness, shipments and export documents.', ''],
        'insights' => ['Business Intelligence', 'bar-chart-3', 'Trends, comparisons and management summaries.', ''],
    ];
}
