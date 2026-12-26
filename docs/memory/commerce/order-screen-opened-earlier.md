---
name: order-screen-opened-earlier
description: View Order saved or refunded from a screen opened earlier (#17897, #17898): the "_was" fields, tracking_numbers_shown, refunded_was, what a refused save draws again, forms without the fields
module: order_opened_earlier
---

## What were the symptoms?
- A save from an order opened earlier, with nothing changed, deleted the tracking number a colleague, a carrier label or the tracking import had recorded meanwhile, and emptied the dates and the shipped quantity. The order counted as not shipped and typing the number again mailed the customer twice (#17897).
- Two people who opened the same order each refunded the same 40.00: the second passed the check on what was left and the customer got 80.00. A return's refund after one from the order screen did the same (#17898).

## What does Save write now?
- Each shipping field has a hidden `<field>_was` with what is stored as the screen is drawn (`pg_order_opened_field()`): ship and delivery date (`Y-m-d`), tracking numbers, each parcel's carrier, each shipped quantity.
- `pg_order_opened_save_request()` (`includes/fn/order_opened_earlier.php`, pure) builds the address's `update_order()` request from what was changed: no date keys while both dates were left alone (one changed: the other goes back as stored, as the two are written together), no tracking keys while no number or carrier was, only the lines whose quantity was.
- Numbers (`pg_order_opened_merge_numbers()`): what is stored now, plus what was typed, less what was taken out. One removed meanwhile is not added again; a spelling or carrier corrected meanwhile stays. Other spaces or hyphens make no other parcel (`order-save-ship-lock.md`).
- A field changed on the screen is written as posted, also when somebody changed it meanwhile. No conflict message.
- "Mark as shipped" sends its numbers through the same `pg_order_opened_tracking_request()`.

## How is only a shown number removed?
- The request carries `tracking_numbers_shown`, the numbers the screen was opened with; `update_order()` hands them to `pg_shipment_prune()` as `$shown`, which removes only among those. Without the key every number left out is removed: the API, the bulk action, the imports and the Workspace are as before.

## What does a refused save, or another form's refusal, draw?
- A field left alone shows what is stored now, a changed one what was typed, and every `_was` is what is stored now. The Refund window and Cancel post none of the shipping fields: they are drawn from the database. Before, they came back empty after a refused refund and the next Save removed the numbers.

## How is a refund held to the figure its screen showed?
- The Refund window and a return's refund card post `refunded_was`, the order's refunded amount. `pg_order_refund_moved_error()` (`includes/fn/payments.php`), asked under the payment refund lock before any money moves, refuses with the amount refunded meanwhile; the screen opens again with the current figures.
- For a return it is the `refunded_was` option of `pg_return_refund()` (code `changed`). An amount of 0 only marks the return and is not compared.
- A return refund proposed in the Workspace sends the figure of its proposal (`workspace/assistant-return-refund-moved.md`). Not compared: `POST /returns/{id}` (the caller names the amount). A cancelled order's store credit refund and "Mark refund as processed" are held by the order's refund status.

## And "Mark as shipped" from an older screen?
- Refused when a line's stored shipped quantity is not the one its box was drawn with (`pg_order_opened_shipped_older()`): an address sent in part stays offered, so the second of two presses would mail twice.

## And a form opened before the update?
- Without `_was` or `refunded_was` it is written as posted.

Tests: `tests/order_opened_earlier_test.php`.

Related: docs/memory/ui/edit-page-opened-earlier.md, docs/memory/commerce/shipment-write-path.md, docs/memory/commerce/order-refunded-amount-writes.md
