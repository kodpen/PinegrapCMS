---
name: erp-shipment-date-from-facts
description: Which day an ERP invoice, delivery note or e-document states as the day of dispatch: only an address whose goods left has one; an unsent order's estimate is never taken
---

## Which day does a document made from an order state as the day of dispatch?
- Only an address whose goods left has one (`erp_order_shipment_day()`, `includes/erp/order_bridge.php`), by the order screen's own reader (`pg_order_view_address_shipping()`, `commerce/order-shipped-from-facts.md`). Of several addresses, the first that left.
- A parcel that left names its day (`shipped_at`, the first of several). A bought label's is the carrier's first report on it (`commerce/label-parcel-day-left.md`).
- Units recorded as sent without such a parcel: the address's ship date, when it has come.
- An order nobody has sent gives no day, however long checkout's estimated `ship_tos.ship_date` has passed. Before #20017 the invoice carried that estimate and the e-document sent it.

## Which orders have a ship date that is no estimate?
- A marketplace's (its import writes the date when the marketplace says the parcel left) and a counter sale's: it stands without a parcel. A marketplace address counts though `complete` is 0; before, its invoice got no day until the parcel arrived.
- Services and downloads alone have no address and no day.

## What does an e-document say while the day is empty?
- Paraşüt and İşbaşı send the issue date in its place (Turkey's internet sale note asks for a day). No other country's document reads the field; the invoice and its PDF leave it empty. A delivery note offers today.

## When does an invoice written before the goods left take the day?
- When they go: a saved order, a marketplace poll, ShipWorks, a carrier's first report on a label (`pg_shipment_correction_invoice_follow()`), while no provider has the document.
- An older invoice that copied the estimate keeps it until then; the real day replaces it, unless a delivery note states that same day.

Related: docs/memory/erp/erp-shipment-date-follows-order.md, docs/memory/commerce/order-shipped-from-facts.md, docs/memory/commerce/units-to-send.md
