---
name: store-credit-refunds
description: Refunds given as store credit (2026.11.0): the return refund's credit method, the cancelled order's refund dialog, the bonus setting, what is written, the mails
module: store_credit_refunds
---

## Where can a refund become store credit?
- The return's Payment Refund card (`view_return.php`): method `credit` beside driver and manual, offered when the order has a customer account (`pg_credit_refund_possible()`: the user exists, `pg_credit_ready()`). A guest order cannot. A cancelled counter sale: its buyer's account.
- A cancelled order that still owes money (`refund_status` manual_required, failed, pending): the "Mark refund as processed" dialog of `view_order.php` offers "Give it as store credit" for the same customers; the amount is `pg_order_cancel_refund_owed()['total']` (payment money left and the gift card part), not typed.
- The external API gives a cancelled order's refund as store credit too (`api/api-order-payment-and-refund.md`); its refund of a return keeps `driver` and `manual` (any other method is a 422); `OrderReturn.refund.method` and the event's `refund_method` read `credit` for a credit refund.

## What does the bonus do?
- Settings › Ecommerce › Gift Cards & Rewards: "Bonus on refunds given as store credit" (%), the `config_text` row `credit_refund_bonus` (`pg_credit_refund_parse_bonus()`: dot number, 2 decimals, capped at 100; '' = none, the default).
- The card holds `pg_credit_refund_card_amount($amount, $percent)` = amount + `pg_percent_of(amount, percent)`. The bonus is on the card only: the refunded amount, `order_refunds` and the ERP see the refund without it.
- Only payment money earns the bonus (owner decision B, #7017): money gift cards or store credit paid comes back without it. `pg_credit_refund_card_amount_on($amount, $bonus_base, $percent)` puts it on at most `$bonus_base`; `pg_credit_refund_issue()` takes that base as its fifth argument.
- Cancelled order: `pg_credit_refund_cancel_card_amount($owed, $percent)`, base `owed['payment']`, used by `pg_credit_refund_cancelled_order()` and the dialog of `view_order.php` (the amount shown is the amount written). Return: base the payment part of `pg_return_refund_split()`, `min(amount, plan['remaining'])` (payment money not refunded yet; `orders.total` has the gift card part taken off already).

## What is written?
- Return (`pg_return_refund()`, method `credit`, amount > 0): under the return lock, after the move to `refunded`, `pg_credit_refund_issue()` writes a card (kind `refund`, never expiring, reason naming the return and order, issued by the staff member); no card → back to `received`, code `credit`.
- Then as every refund: `orders.refunded_amount += ` its payment part, `order_refunds` type `return_credit` for that part and `return_gift_card` for the rest (`gift-card-part-owed.md`), `transaction_id` = card id, `order_returns.refund_method = 'credit'`, `refund_reference` = card id, points taken back, audit line, `order.return.refunded` with `refund_method` `credit`; the ERP hand-off as for any refund.
- Cancelled order (`pg_credit_refund_cancelled_order()`): `refund_status` → `refunded` guarded by the owing states (a second click finds nothing), then the card; no card, status back. `refund_reference = 'store_credit:<card id>'` (`pg_credit_refund_reference()`, read back by `pg_credit_refund_card_id()`; the banner links the card).
- Then `refunded_amount += min(amount, payment part)` and the `order_refunds` rows from `pg_credit_refund_cancel_rows()`: type `credit` for the payment part, `return_gift_card` for the gift card part (`transaction_id` card id), one activity line. ERP: `erp/erp-cancelled-order-store-credit.md`.

## What does the customer get?
- Return: the refund mail (`pg_return_refund_mail_body()`, `credit` set) adds "added to your account as store credit of <card amount>" instead of the payment sentence.
- Cancelled order: `pg_credit_refund_cancel_mail_body()`, the order number, the refund and the card amount.

## Tests?
- `tests/store_credit_refunds_test.php`: bonus parser, card amount with and without the bonus (rounding, cap), the bonus base and the cancelled order's split, reference, both mails.
