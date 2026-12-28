---
name: assistant-invoice-read-order-waits
description: An assistant's read of a sales invoice (read_module, read_record, a job, Claude) says when its order waits for the payment (order_waiting), so no till is asked for (#22300, #22406)
---

## What does the read of an invoice say of its order's payment?
- `read_module` kind `invoices`, a list or one: a row whose order waits for its payment starts with `order_waiting`, the order's tag, and the answer with one `order_waiting_note`: propose the order's action `paid`, ask for no till or bank account.
- "Waits" is `pg_order_payment_received_offered()`, the question that refuses the payment on the invoice's card (`assistant-chain-payment-order.md`), so the read and the refusal cannot differ.
- Only a sales invoice that is a draft, issued or partly paid; a return, a cancelled and a paid one say nothing.
- `read_record` of an invoice says the same two (#22406): the model opened the invoice there, read nothing of the order and asked for the till.
- Code: `ws_erp_payment_orders_told()` in `includes/workspace/change_erp_payment.php`, run by `ws_ai_module_reads_read()` before the answer is measured, one query for all orders of the page, and by `ws_ai_record_present()` through `ws_erp_payment_record_told()`, for an invoice alone.

## How does each way of reading one invoice say it?
- `read_record` of the built-in assistant and of a flow's job: as `read_module`.
- The text a job's turn about one record begins with (`ws_ai_record_text()`): the order, and a note that the turn changes this record alone, so the assistant says where the payment is recorded and proposes no order, which the turn would refuse.
- Claude's record route: `order_waiting` is the tag, or the text `true`; the tag needs `orders:read` on the key that asks, not on Pinegrap AI's application. Its note says to put the change among the answer's changes, as Claude has no `propose_change`.

## What does a person without the right to orders get?
- `order_waiting` is `true`, without a tag, and the note says the payment is recorded on the order's screen by someone with the right to orders. Nothing is proposed and no till is asked for.

## Why can the order be proposed without being read?
- `propose_change` takes only an id a tool gave. `ws_ai_rt_seen()` notes the tag in `order_waiting` as read, beside the row's own, for `read_module` and `read_record`, a job's too.

## Why in the read and not in the instructions?
- The rule stood in the instructions as a last half sentence, and in five of five tries the model read the invoice, then the tills, and asked. What it reads last weighs more, and the instructions have no room.

## Where is it not said?
- In a side read (`read_aside`), which only adds up and answers, in the Site API's own invoice, and in the details `search_records` puts beside a record it found, which are its fields alone.

Tests: `tests/workspace_change_erp_payment_test.php`, `tests/workspace_ai_record_tags_test.php`.

Related: docs/memory/workspace/assistant-chain-payment-order.md, docs/memory/workspace/workspace-ai-read-module.md, docs/memory/workspace/assistant-chain-order-money.md
