---
name: old-order-breaks-hunt
description: Bug hunt (2026-12-23, #19103) of an order whose product breaks two years on: a repaired piece's parcel restarts nothing of the sale (pg_shipment_later_send()), what read clean, what was left
module: shipment_later
---

## What does a parcel sent long after the sale start?
- The shipping e-mail, SMS, push and `order.shipped`: the customer gets the new number. Nothing else.
- Such a parcel (a repaired piece, a spare part) is one recorded on an address whose goods had all left more than `PG_SHIPMENT_LATER_DAYS` (60) ago: `pg_shipment_later_send()` (`includes/fn/shipment_later.php`), read by `update_order()` before the save.
- A line marked shipped in part has goods still to leave: never "later". Checkout's estimated ship date alone and a carrier label nobody reported on yet are no shipment.

## What was fixed?
- An order never invoiced here got a sales invoice of today under "invoice on shipment".
- The review request went out, two years after the sale.
- The new parcel's arrival also stamped the old parcel as arrived that day (when it had no arrival) and announced the order's delivery: e-mail, SMS, survey. Now only the parcels behind the gap are stamped (`pg_shipment_later_ids()`), silently.
- The sale's unsent ERP invoice took the repair's ship date. A date corrected without sending anything still reaches it.

## What read clean?
- The order is found by its number, a part of it, the name and the contact's address; View Order, Print Order and the packing slip keep the form answers after the product is deleted; prices and totals are the stored ones.
- A late return is recorded with a warning, received and closed; the reorder reminder leaves out refunded goods; a fresh order still starts everything.
- Decided: a return puts nothing back in stock; no exchange; 0 as refund marks goods the order screen refunded.

## What was left?
- Issues: the return period opens again (#19173), Ctrl+K by the order's own e-mail, phone or parcel number (#19174), form answers on My Account (#19175), a second repair cannot be recorded (#19176), which address a return's e-mails use (#19177), a gift card line whose product is deleted (#19178).
- An order keeps no copy of a product's name or texts: once the product is deleted the line shows its SKU.

Tests: `tests/shipment_later_test.php`.

Related: docs/memory/commerce/shipment-write-path.md, docs/memory/erp/erp-auto-invoice.md, docs/memory/erp/erp-shipment-date-follows-order.md, docs/memory/commerce/product-review-request-email.md
