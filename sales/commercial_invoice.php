<?php
/** Printable commercial invoice / packing summary for a shipment. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_permission('delivery.view');
$s = mfg_row('SELECT s.*, so.so_no, so.customer_po_ref, c.business_name, c.address, c.city, p.destination_country, p.incoterm
    FROM shipments s JOIN sales_orders so ON so.id = s.so_id JOIN customers c ON c.id = so.customer_id LEFT JOIN buyer_profiles p ON p.customer_id = c.id WHERE s.id = :i', [':i' => input_int($_GET, 'id')]);
if (!$s) redirect('/sales/shipments.php');
$items = mfg_fetch('SELECT p.code, p.name, i.qty - i.qty_cancelled AS qty, i.unit_price * (1 - i.discount_pct / 100) AS price FROM sales_order_items i JOIN products p ON p.id = i.product_id WHERE i.so_id = :s AND i.qty > i.qty_cancelled ORDER BY p.code', [':s' => $s['so_id']]);
$total = array_sum(array_map(fn($i) => $i['qty'] * $i['price'], $items));
$val = fn(?string $v) => e($v ?: '—');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Commercial invoice <?= e($s['shipment_no']) ?></title>
<style>body{font:13px/1.5 "Segoe UI",sans-serif;color:#111;margin:36px;max-width:900px}h1{font-size:20px;letter-spacing:.08em}table{width:100%;border-collapse:collapse;margin:14px 0}td,th{border:1px solid #999;padding:5px 8px;text-align:left;vertical-align:top}.num{text-align:right}@media print{button{display:none}body{margin:0}}</style></head>
<body>
<button onclick="window.print()">Print or save as PDF</button>
<h1>COMMERCIAL INVOICE</h1>
<table>
  <tr><td width="50%"><b>Exporter</b><br><?= e(setting('company_name', APP_NAME)) ?><br><?= e(setting('company_address', '')) ?></td><td><b>Consignee</b><br><?= e($s['business_name']) ?><br><?= e(trim($s['address'] . ' ' . $s['city'])) ?><br><?= e((string) $s['destination_country']) ?></td></tr>
  <tr><td>Reference: <?= e($s['shipment_no']) ?><br>Date: <?= e(fmt_date(app_today())) ?><br>Order: <?= e($s['so_no']) ?> · Buyer PO: <?= $val($s['customer_po_ref']) ?></td>
      <td>Incoterm: <?= $val($s['incoterm']) ?><br>L/C: <?= $val($s['lc_no']) ?><br>Customs ref: <?= $val($s['customs_ref']) ?></td></tr>
  <tr><td>Shipped by: <?= e(ucfirst($s['method'])) ?> · <?= $val($s['forwarder']) ?><br>BL / AWB: <?= $val($s['bl_awb_no']) ?></td><td>From <?= $val($s['port_loading']) ?> to <?= $val($s['port_destination']) ?><br>ETD <?= $s['etd'] ? e(fmt_date($s['etd'])) : '—' ?></td></tr>
</table>
<table><thead><tr><th>SKU</th><th>Description</th><th class="num">Quantity</th><th class="num">Unit price</th><th class="num">Amount</th></tr></thead><tbody>
<?php foreach ($items as $i): ?><tr><td><?= e($i['code']) ?></td><td><?= e($i['name']) ?></td><td class="num"><?= number_format($i['qty']) ?></td><td class="num"><?= e(format_money((float) $i['price'])) ?></td><td class="num"><?= e(format_money($i['qty'] * $i['price'])) ?></td></tr><?php endforeach; ?>
<tr><th colspan="2">Total</th><th class="num"><?= number_format(array_sum(array_column($items, 'qty'))) ?></th><th></th><th class="num"><?= e(format_money($total)) ?></th></tr>
</tbody></table>
<p>Cartons: <?= (int) $s['cartons'] ?> · Gross weight: <?= e((string) ($s['gross_weight_kg'] ?? '—')) ?> kg · Volume: <?= e((string) ($s['volume_cbm'] ?? '—')) ?> CBM</p>
<p style="margin-top:60px">Authorised signature: ______________________</p>
</body></html>
