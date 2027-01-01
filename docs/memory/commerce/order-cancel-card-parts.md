---
name: order-cancel-card-parts
description: What the Cancel Order box, the notice after it and the cancellation e-mail say of the gift card and store credit part, in the order's currency; one function, pg_order_cancel_parts()
module: order_cancel_parts
---

## Does a cancel put money back on a card?
- No (`order-cancel-gift-cards.md`), and the texts say so: the operator returns the amounts to the cards, or gives everything still owed as store credit under "Mark refund as processed".

## Which function works the parts out?
- `pg_order_cancel_parts($owed, $cards, $refunded, $today, $now)` (pure); `pg_order_cancel_parts_of($order)` reads the cards. Amounts are minor units of the order's currency.
- `gift_card` and `store_credit` (the card has a `user_id`) add up to `cards`, the gift card part of `pg_order_cancel_refund_owed()`. After a return the last cards are trimmed first, as in the site log line.
- `closed`: of it, on cards expired (`expiration_date`, `expires_at`) or deleted. `provider`: of it, on Givex cards.
- `refunded`: given back before the cancel, `refunded_amount` plus the card part a return gave back.

## Who reads it?
- `pg_order_cancel_parts_lines($parts, $money, $before)`: the box (`$before` true), the notice after the cancel, the Refund Pending banner, and the Orders list's row Cancel (`cancel_order.php`).
- The box's store credit line appears only where the dialog will offer it: a customer account and a known rate. Where the payment is voided it names the cards' part alone (`pg_order_cancel_credit_owed()`), which the voided order goes on owing (`order-cancel-void-beside-cards.md`).
- `pg_order_cancel_parts_mail_html()`: the cancellation e-mail's rows "Refunded before the cancellation", "Gift card part still to be returned", "Store credit part still to be returned". An order with none of them gets the same mail as before.
- The e-mail's "Payment refunds are processed manually" follows the cancel's payment step, not these parts, and the card sentence stands on the customer's cancel form too ([[customer-cancel-refund-sentence]]).
- Every door cancels through `process_order_cancellation()`, so all send this e-mail; a marketplace order sends none.

## Which figures stay in base money?
- The site log line (what each card gives back in its own money) and bulk Cancel Selected's notice, a sum over orders.

## What was the symptom? (PR #18607, #18433)
- The box and the e-mail named no card part, and the notice said $55.00 beside a screen saying €49.50.

Test: `tests/order_cancel_parts_test.php`. Related: docs/memory/commerce/order-cancel-box-effects.md, docs/memory/commerce/order-cancel-gift-cards.md
