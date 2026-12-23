---
name: assistant-return-refund-moved
description: A return refund an assistant proposed is refused at Apply when the order was refunded meanwhile (#18117): from_refunded, refunded_was, the other store kinds checked
---

## What was the symptom?
- An order of 100.00 with a received return: a refund of 40.00 was proposed, a colleague refunded 40.00 from the order screen, the card was applied. The return was still "received" and 60.00 was left, so the customer got 80.00.

## How is it held now?
- `ws_ai_store_record_of()` reads the order's refunded amount with a return (`__order_refunded`). `ws_change_item_kept()` (`includes/workspace/change_moves.php`) keeps it on the proposal's `amount` field as `from_refunded`.
- At Apply `ws_change_write_return()` takes it from the change in hand (`ws_assist_up_in_hand()`, `ws_ai_store_refunded_was()`) and gives it to `pg_return_refund()` as `refunded_was`. That refuses under the payment refund lock before the payment service is called.
- The card ends as failed with the refund's own words (how much was refunded meanwhile), not as out of date. The return stays "received", so the refund can be proposed again; the new card keeps the new figure.

## What is not compared?
- An amount of 0, which only marks the return, and a card kept without `from_refunded` (proposed before the update): applied as before.
- The figure is read when the proposal is stored. A refund made between the assistant's reading of the return and that moment is not seen.
- The API's dry run of an apply does not ask the writer, so it does not tell this refusal.

## Do the other kinds that move money or stock have the fault?
- No. A stock count, an order's status and a commission's status are fields with a column: `ws_change_apply_record_check()` refuses them as out of date. An order's cancel decides from what was refunded by then: a partly refunded order's payment is never voided, its rest is flagged.
- A gift card's delete is refused once anything was spent from it (`balance = amount` in the DELETE); a new gift card and a cart quote are laid on no figure.

Tests: `tests/workspace_ai_store_kinds_test.php`.

Related: pinegrap-ai-store-writes.md, workspace-change-moves.md, docs/memory/commerce/order-screen-opened-earlier.md, docs/memory/commerce/order-returns-refund.md
