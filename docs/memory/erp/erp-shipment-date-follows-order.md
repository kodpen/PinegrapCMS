---
name: erp-shipment-date-follows-order
description: A corrected Ship Date of an order reaches its unsent ERP invoice (Shipment Date); when it is kept, what the invoice, View Order and the delivery note say, "Use the order's date"
---

## When does the invoice take the order's new ship date?
- When an order's Ship Date is saved (`update_order()`: View Order, Mark as shipped, bulk actions, import, API, Workspace) or a marketplace poll fills it (`mp_order_mark_dates()`), `erp_invoice_ship_date_follow()` (`includes/erp/invoice_ship_date.php`) looks at the order's standing invoice.
- The packing screen writes parcels, not the order's ship date; ShipWorks and a carrier's update bring the day a parcel left ([[erp-shipment-date-from-facts]]).
- It writes `erp_invoices.shipment_date` when the invoice has no date, or holds the date the order had just before the save. A date moved to a day to come, or cleared, empties it when no parcel names its own day.
- The order's date is always `erp_order_shipment()`'s: with several addresses the first one that left. An invoice of several orders takes the day all of them say ([[invoice-several-orders-waybills]]).
- Only while no provider has the document (`erp_edoc_invoice_party_editable()`), and never on a cancelled invoice, a return or a delivery note.
- The kept PDF is replaced, the activity log says from what to what. Before (#18586) the invoice kept the first date and no screen said so.

## When is it not overwritten?
- When the date comes with a parcel sent over 60 days after the goods, a repaired piece say (`commerce/old-order-breaks-hunt.md`).
- When the invoice holds any other date. No screen and no API call types this field: such a date came from a delivery note (`erp_waybill_write_back()`) or from a ship date corrected before this rule, and the row does not say which.

## What do the screens say then?
- The invoice: both dates, and "Use the order's date" (`erp_action` `ship_date_order`). View Order's documents card says the same on its Invoice step.
- An invoice whose e-document went, a cancelled one and a delivery note keep their date; one line on their own screen gives the order's date of today (a sent invoice's on View Order too). It says "now", not "was changed": the row does not say which.
- No line while nothing of the order has left.

## Does a locked period stop it?
- No, as for the buyer and carrier completed on an unsent invoice: the lock guards amounts and the invoice's own date, neither moves.

Related: docs/memory/erp/erp-vuk-509-fields.md, docs/memory/erp/erp-waybill-per-address.md
