---
name: assistant-chain-order-refund
description: Money of an order refunded through its payment service by an assistant's change (refund): amounts on the card, the press, an unclear or refused answer, the ERP's lines, what it cancels
---

## What does it run?
- Action `refund` of the kind `order`, code in `includes/workspace/change_order_refund.php`, reached from `change_order_money.php` (road `money`). Tier 3: only a person's own press applies it. The shop's right alone, as "Refund" on the order screen asks.
- `pg_order_refund_plan()`, `pg_order_refund_send()` and `pg_order_refund_follow()` as that screen: its Site Log line, its audit line (so `ws_change_audit_target()` gives none), its e-mail. No mail step beside it.

## Which amounts does the card hold?
- `amount`: a part when the person named one, otherwise all that is left. `left`: what could be refunded when the change was made. The site fills both (`ws_order_money_fill()`).
- `cancel_booking`: only when the whole amount goes back and a booking rests on the order; on unless said otherwise.
- At the press `left` is worked out again under the order's refund lock, which stays held until the service has answered. Another figure, from another refund or a changed total, sends nothing and names the new one, also where the part would still fit.

## What is refused, with its reason?
- A cancelled or never placed order, a service without keys or a payment without a transaction, nothing left, a refund whose end nobody knows, a site without the attempts' table, money that pays another invoice by now (the order's own screen asks to confirm it).
- No earlier step of a chain lifts one of these. The money of an order that is to be cancelled goes back with its cancellation.

## And with the ERP on?
- The order screen refunds by lines alone there (`pg_order_refund_lines_needed()`), so all lines that are left go back together and the amount is theirs. A part is refused: it is chosen by lines on the order's screen. After an invoiced order's refund the answer asks for the return invoice.

## What does a bad answer do?
- Unclear: the step fails, the chain stops, and the text says the money may have gone, that nothing is sent again, and to open the order. The open attempt (`order-refund-attempts.md`) refuses every further refund until it is settled there.
- Refused: the words of a cancelled order whose money did not go back, from `ws_order_money_left()` (`change-order-cancel-money.md`): the amount to give back by hand, and where. Pressing again may send it.
- Both put the service's own words last: `ws_ai_changes.error` keeps 255 characters.
- A request that died in the step: the chain does not run it again.

## What follows a full refund?
- The order is cancelled by `pg_order_refund_follow()` (when: `commerce/order-refund-cancels.md`), so `refund` lifts `order_open` for a later step (`lifts` of `ws_change_types()`). The answer names the units put back, the contact group, the booking, the subscriptions, and a mail that did not go.
- The card names before the press the subscriptions that end with the order, the answer what gift cards and store credit paid and is still to be returned (#24230).

## Does it pay twice?
- No: two processes at one moment sent one refund, the whole and a part (confirmed 1, 2026-12-27), `tests/helpers/order_money_press_run.php`.

## Which functions can another action call?
- `ws_order_refund_facts()`, `ws_order_refund_plan()` (pure), `ws_order_refund_write()` (with the amounts shown), `ws_order_refund_failed_text()`, `ws_order_refund_told()`; load them with `ws_order_refund_load()`.

Tests: `tests/workspace_change_order_refund_test.php`.

Related: docs/memory/workspace/assistant-chain-order-money.md, docs/memory/commerce/order-refund-attempts.md, docs/memory/commerce/payment-unclear-answers.md
