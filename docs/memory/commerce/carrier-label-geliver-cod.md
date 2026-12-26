---
name: carrier-label-geliver-cod
description: Geliver cash on delivery (Kapıda Ödeme, productPaymentOnDelivery): a COD order's unpaid remainder collected on its first label, lira only, no label without a collecting offer
module: shipping
---

## How is a cash-on-delivery order sent?
- `$shipment['collect']` (minor units, set by `pg_shipment_label_collect()`): a COD order's unpaid remainder, ERP receipts taken off (`commerce/cash-on-delivery.md`), on the order's first outbound label; 0 for a return label, a paid order, any other order, or while another address had its active outbound label first (collected once). A label for a parcel sent again collects when the returned one was the first. PR #16918.
- Above 0: `productPaymentOnDelivery: true` (Geliver then brings collecting offers only) and `order.totalAmount` = the amount collected, `round(collect / 100, 2)`. 0: no collection, `totalAmount` the address total as before.
- Refused before any request: a currency other than TRY/TL ("Geliver collects cash on delivery in Turkish lira only…"). No collecting offer: nothing bought, "Geliver made no cash-on-delivery offer…".
- The answer's `collect` reaches `pg_shipment_label_open()`; the order screen's result line adds "The carrier collects {amount} on delivery." Covered by unit tests only: Geliver cannot be reached from a sandbox.
- The owner's decision 4316 and the architect's rules of message 4345 are in `workflow/decisions-made-product-258.md`. Which order is COD: `cash-on-delivery.md`.

Related: docs/memory/commerce/carrier-label-geliver.md, docs/memory/commerce/cash-on-delivery.md
