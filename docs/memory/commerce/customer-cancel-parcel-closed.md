---
name: customer-cancel-parcel-closed
description: A parcel closed for pickup closes the customer's own cancel (reason parcel_ready); what counts as closed, what staff read before they cancel, what goes back to the stock
module: customer_order_cancel, pack_parcels
---

## When does a closed parcel close the customer's cancel? (#24161)
- Architect (2027-01-01): once a parcel of an order fetched from the shop is closed, as with a bought label; staff can cancel. Before, the parent who had fetched the shirts of a set could cancel the whole order, as nothing records parts of a set handed over.
- Reason `parcel_ready`, behind `handed_over`, by `pg_pack_order_pickup_closed()`. The order page, the post of `cancel_order.php` and every other caller of `pg_customer_order_cancel_answer()` follow. A return refused there as not sent names the shop, not the cancel.
- One closed parcel of several closes the whole order, a delivery to another address in it too: there is no part cancel.

## What is "closed"?
- `order_packs.status` packed (1), at an address whose shipping method names a stock location ([[stock-locations-pickup]]). A plain method that is only called "Pickup" is not known as one.
- A short pack (2) is not: it waits to be finished, no label is made for it either, and the customer may still cancel.
- A pack that is open (0), or a short one opened again with "Finish the pack", gives the button back. No screen opens a packed one again.
- The parcel must still hold something that is not told as sent (`pg_pack_rows_closed()`): after "Mark as shipped" the reason is `handed_over`, and staff read nothing of a parcel.

## And an order sent by post?
- Not changed: packed without a label, the customer may cancel until the label is bought or the parcel leaves. The box is still in the shop then.

## What do staff read before they cancel?
- "A parcel of this order was closed for pickup. What is in it goes back to the stock." (`pg_order_cancel_pickup_line()`): in View Order's cancel box, on the assistant's change card, and as `pickup_note` in the API's dry run of a cancel. The second sentence falls away where nothing goes back.
- The Orders list's Cancel and Cancel Selected ask their own short question and do not say it.

## What is the limit?
- Goods already fetched but told nowhere count as units that have not left: a staff cancel puts them back in the stock. Staff correct the stock by hand.

Tests: `tests/customer_order_cancel_test.php`, `tests/pack_parcels_test.php`, `tests/order_cancel_effects_test.php`. Walked on a sandbox: each state of a pack, the order page, a posted cancel, the cancel box, the API, the card's words.

Related: docs/memory/commerce/customer-cancel-nothing-given.md, docs/memory/commerce/pick-pack-parcels.md, docs/memory/commerce/order-cancel-box-effects.md
