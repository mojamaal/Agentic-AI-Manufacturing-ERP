<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/register.php';
register_page([
    'title' => 'Shipments & export documents', 'subtitle' => 'Bookings, ports, BL/AWB, letters of credit and customs references.', 'nav' => 'nav_sales',
    'table' => 'shipments', 'view' => 'delivery.view', 'manage' => 'delivery.manage',
    'fields' => ['so_id' => ['Customer order', 'select', OPT_ORDERS, true], 'method' => ['Method', 'select', ['sea' => 'Sea', 'air' => 'Air', 'road' => 'Road', 'courier' => 'Courier'], true],
        'port_loading' => ['Port of loading', 'text'], 'port_destination' => ['Port of destination', 'text'], 'forwarder' => ['Forwarder', 'text'], 'bl_awb_no' => ['BL / AWB number', 'text'], 'lc_no' => ['Letter of credit no.', 'text'], 'lc_expiry' => ['LC expiry', 'date'],
        'customs_ref' => ['Customs reference', 'text'], 'cartons' => ['Cartons', 'number'], 'gross_weight_kg' => ['Gross weight (kg)', 'number'], 'volume_cbm' => ['Volume (CBM)', 'number'], 'etd' => ['ETD', 'date'], 'eta' => ['ETA', 'date'], 'notes' => ['Notes', 'textarea']],
    'defaults' => ['port_loading' => 'Colombo'],
    'number' => ['shipment_no', 'shipment', 'SHP'],
    'list' => 'SELECT s.*, so.so_no, c.business_name AS buyer FROM shipments s JOIN sales_orders so ON so.id = s.so_id JOIN customers c ON c.id = so.customer_id ORDER BY s.etd IS NULL, s.etd DESC, s.id DESC',
    'columns' => ['shipment_no' => 'Shipment', 'so_no' => 'Order', 'buyer' => 'Buyer', 'method' => 'Method', 'port_destination' => 'Destination', 'bl_awb_no' => 'BL / AWB', 'lc_expiry' => 'LC expiry', 'etd' => 'ETD', 'status' => 'Status'],
    'format' => ['method' => fn($v) => e(ucfirst((string) $v))],
    'steps' => [['Booked', ['planned'], 'booked', 'delivery.manage'], ['Shipped', ['booked'], 'shipped', 'delivery.manage'], ['Arrived', ['shipped'], 'arrived', 'delivery.manage'], ['Cancel', ['planned', 'booked'], 'cancelled', 'delivery.manage']],
    'links' => fn($r) => '<a class="btn btn-secondary btn-sm" target="_blank" href="' . e(app_url('/sales/commercial_invoice.php?id=' . $r['id'])) . '">Commercial invoice</a>',
]);
