---
name: api-sign-in-app-makes-no-gift-card
description: An app connected by sign-in cannot make a gift card by any road that marks an order paid: the one gate its API routes ask, what a call that asked none leaves waiting, whose move makes the cards
---

## Can an app connected by sign-in make a gift card by having an order paid?
- No, whichever route closes the order's invoice or records its payment. A route that would do it for an order whose gift cards wait for the payment answers 403 `moves_money_closed`, a dry run too.
- The gate is `api_orders_payment_cards_gate($order_ids, $field)` (`includes/api/resources/order_payment_refund.php`). An ERP route asks it through `erp_api_invoice_cards_gate()` (the invoice's figures as the call would leave them, `erp_invoice_paid_status()`) or `erp_api_order_invoice_cards_gate()` (redeemed gift cards that cover the new invoice).
- An application key over the REST API or MCP, a team devices session and the panel are not concerned.

## Which routes ask it?
- `orders.payment.record`, `erp.receipts.allocate` (field `allocations[n].invoice_id`), `erp.invoices.return`, `erp.orders.invoice`, `erp.waybills.invoice`, `erp.invoices.edocument.refresh` (the kuruş it gives up can close the invoice: [[remainder-edoc-lowered]]). They carry `moves_money_path` and stay tools: a call that pays no such order passes.
- `erp.receipts.create`, `erp.cheques.create`, `erp.cheques.step`, `orders.create` and the others marked `moves_money` are closed whole.
- No route matches a line of a bank statement; that is the panel's.

## What must a new route do?
- `tests/api_sign_in_gift_cards_test.php` walks the code from every declared handler to the functions that make cards. A route it finds asks the gate before `api_dry_run_stop()`, is marked `moves_money`, or is named in the test's reviewed list with why it pays no order.

## What if a call asked no gate?
- The order is paid and what else it sold opens, but no card is made: `pg_order_paid_access_open()` gives the line the mark `PG_ACCESS_WAITS_PERSON` (9999-12-29). A line that sells access beside its card waits whole.
- The staff who manage orders get one bell line an order, "Gift cards wait #…", action `gift_cards_wait` (`pg_order_gift_cards_held_notify()`), linked to the order. Like `access_waits` it has no step that closes it once the cards are sent.

## Whose move makes the cards then?
- A person's: "Send the Gift Cards Now" on View Order, or a payment recorded by a person. The buyer's visit does not. An action a person approved in the Workspace and an application key count as before.

## Why?
- A gift card is money to spend, and an app connected by sign-in moves no money (`workflow/decisions-made-product-202.md`). Architect (2026-12-25): one gate for every route, and a backstop where the cards are made.

Related: docs/memory/api/api-moves-money-path.md, docs/memory/commerce/gift-card-sent-when-paid.md
