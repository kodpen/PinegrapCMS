---
name: assistant-chain-order-money
description: An order marked as paid (paid) or its refund given as store credit (credit) by an assistant: rights, the amount on the card and at the press, what counts as done, mails
---

## Which actions are there, and what does each run?
- Kind `order` of `ws_change_types()`; code in `includes/workspace/change_order_money.php`, reached through the document actions (road `money` in `change_order_documents.php`), so both are tier 3: only a person's own press applies one.
- `paid`: the order screen's Payment Received, `pg_order_record_payment()`. `credit`: "Give it as store credit" of Mark refund as processed, `pg_credit_refund_cancelled_order()`. The Site Log lines are theirs.
- The shop's right alone is asked for, as the order screen asks; a part also needs the receipt's rights. A chain's reader without it sees the step's name and no figure.
- A refund sent through the payment service is `refund` (`assistant-chain-order-refund.md`), reached through the same functions.

## Which amount is applied?
- The site fills it at the proposal (`ws_order_money_fill()`): `amount` and `part` for `paid`, `amount` and `credit` for `credit`. For `paid`, an amount below the open one is a part (`assistant-chain-order-part-paid.md`) and one above it is refused; for `credit` it is only compared.
- At the press it is worked out again: `paid` under `pg_order_cancel_lock()`, `credit` under the order's refund lock (the `$shown` of `pg_credit_refund_cancelled_order()`). Another amount writes nothing and the refusal names the new one; the change is then failed, so it is proposed again.
- `part` says which payment: `payment`; `gift_card_short`, what a gift card did not cover; `receipt` and `receipt_rest`, a part and the rest that goes into a till (`assistant-chain-order-part-paid.md`). A change made for one never records the other.

## What is refused, with its reason?
- `paid`: an order never placed, one that waits for no payment, a cancelled one.
- `credit`: no customer account, nothing owed back, an unknown exchange rate, a refund attempt whose end nobody knows, and money that pays another invoice by now (the order's own screen asks to confirm that one).
- `already`, a step that counts as done: the order is paid, or its refund was given as store credit. A refund given another way is not `already`.

## Which refusals does an earlier step lift?
- `order_open` for `credit`: a chain cancels the order and then gives the credit. Where the cancellation sent the money back by itself, the step finds nothing owed and is refused.
- `order_cancelled` for `paid`: a chain restores the order and then records its payment.

## Does it pay twice?
- No: four presses at one moment on MariaDB recorded one payment and gave one store credit (confirmed 1, 2026-12-27). `tests/helpers/order_money_press_run.php` presses in processes of their own.

## What does the card say?
- The order screen's own question for `paid` (`pg_order_payment_question()`, `fn/order_part_payment.php`, read by `view_order.php` too), and what takes it back (`ws_order_document_way_back()`).
- That a mail goes, only when the write itself will send one (`ws_order_money_mails()`); no mail step is needed beside it.
- A chain with store credit asks once more before it starts, with the amount (`ws_change_chain_money()`, `assistant-chain-money-ahead.md`); a change of its own does not.

## Which functions can another action call?
- `ws_order_money_plan()` (pure), `ws_order_money_read()` (the order now), `ws_order_money_write()` (the write, with the amounts shown), `ws_order_money_moved_text()`.

Tests: `tests/workspace_change_order_money_test.php`.

Related: docs/memory/workspace/assistant-chain-order-refund.md, docs/memory/workspace/assistant-chain-order-documents.md, docs/memory/workspace/assistant-chain-apply.md, docs/memory/commerce/store-credit-refunds.md
