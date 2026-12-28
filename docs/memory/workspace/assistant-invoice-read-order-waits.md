---
name: assistant-invoice-read-order-waits
description: Pinegrap AI's read of invoices says when the invoice's order waits for its payment (order_waiting, order_waiting_note), so it proposes the order's action paid and asks for no till (#22300)
---

## What does the read of an invoice say of its order's payment?
- `read_module` kind `invoices`, a list or one: a row whose order waits for its payment starts with `order_waiting`, the order's tag, and the answer with one `order_waiting_note`: propose the order's action `paid`, ask for no till or bank account.
- "Waits" is `pg_order_payment_received_offered()`, the question that refuses the payment on the invoice's card (`assistant-chain-payment-order.md`), so the read and the refusal cannot differ.
- Only a sales invoice that is a draft, issued or partly paid; a return, a cancelled and a paid one say nothing.
- Code: `ws_erp_payment_orders_told()` in `includes/workspace/change_erp_payment.php`, run by `ws_ai_module_reads_read()` before the answer is measured. One query for all orders of the page.

## What does a person without the right to orders get?
- `order_waiting` is `true`, without a tag, and the note says the payment is recorded on the order's screen by someone with the right to orders. Nothing is proposed and no till is asked for.

## Why can the order be proposed without being read?
- `propose_change` takes only an id a tool gave. `ws_ai_rt_seen()` notes the tag in `order_waiting` as read, beside the row's own.

## Why in the read and not in the instructions?
- The rule stood in the instructions as a last half sentence, and in five of five tries the model read the invoice, then the tills, and asked. What it reads last weighs more, and the instructions have no room.

## Where is it not said?
- In a side read (`read_aside`), which only adds up and answers, and in the Site API's own invoice.

Tests: `tests/workspace_change_erp_payment_test.php`, `tests/workspace_ai_record_tags_test.php`.

Related: docs/memory/workspace/assistant-chain-payment-order.md, docs/memory/workspace/workspace-ai-read-module.md, docs/memory/workspace/assistant-chain-order-money.md
