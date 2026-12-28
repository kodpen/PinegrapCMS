---
name: assistant-chain-payment
description: Money received against an invoice as the assistant proposes it (erp_invoice, action payment): which function it runs, what it asks the person, how one payment is stored once, how it is taken back
---

## What does the action do?
- `payment` of the kind `erp_invoice`: what "Record a Receipt" does when opened from an invoice, through `erp_post_receipt()` (`includes/erp/cash.php`). Its code is `includes/workspace/change_erp_payment.php`, loaded where a payment is proposed, drawn or applied; `change_erp_invoice.php` branches into it.
- One function lays it out for the proposal, the card and the press: `ws_erp_payment_laid()`. The card's rows are read from the stored proposal, so an applied card keeps its figures.
- Who hears of the card without seeing it (the assistant, a later turn, a second reader, an application) gets the same rows from `ws_erp_payment_told()`; field by field they read a till's number and a euro amount with the site's sign.
- Sales invoices only. Money going out (`direction` payment) has no action.

## What does it ask instead of guessing?
- The till or bank account, always, even when there is one: the refusal lists those the receipt's screen offers for the invoice's currency, with their ids. The amount, with what is open.
- A currency other than the invoice's is never converted. An amount above the open one is refused; the screen would leave the rest on the account.
- Filled in and shown: today, the till's usual method, "Invoice <number>", the rate recorded for the day. The rate, its day and its source are kept with the card and posted as they are, whatever is recorded later.
- Cash rounded up to the coin is no sum above the open amount: `erp_cash_rounding_exact()` tells, and the card names the difference.

## The invoice of an order?
- Allowed as on the receipt's screen, but where the order itself waits for its payment: `assistant-chain-payment-order.md`.

## Who may?
- The ERP right with write and the cash right (`$viewer['erp_cash']`), asked at the proposal, on the card (hidden without it) and at the press. Tier 3 and `ws_change_document_is()`: a person's press alone, never "Apply all", a job or an app.

## How is one payment stored once?
- Two equal part payments both fit into what is open, so the open amount alone does not stop the second press. The card keeps the open amount it was drawn on; `erp_post_receipt()` takes it as `expected_open` and compares it under the invoice's row lock, else it rolls back.
- So a second card proposed before the first was pressed is refused after it and is proposed again. Two parts in one chain are laid on each other, see below.

## As a step of a chain?
- `create`, `issue`, `payment` on `step:1`. The invoice is not written yet, so `ws_erp_payment_invoice_to_be()` builds its total from the create step, and day, method and rate are filled in there. What is missing is asked for before anything is written.
- On a draft that exists the refusal has the key `not_issued`, which an issue step before it ends. The description waits for the number.
- When the open amount differs at the press, the chain stops, the card says what changed (or why the part no longer fits) and "Try again" records on the new amount, at the rate of the card: `ws_erp_invoice_relaid()`. The same holds for an order paid meanwhile: the card then says to check first that the payment is not recorded already.
- Part payments of one invoice in one chain, on an invoice that exists or on `step:1`: each is laid on what the ones before it leave open (`ws_erp_payment_chain_left()`, handed on as `chain_paid`), and parts over the open amount are refused at the proposal. A part that was skipped leaves the later one to "Try again" (#22465: the second part was refused as changed for ever).

## How is it taken back?
- On the receipt's own screen, "Cancel the Receipt": reversing rows, and the invoice opens again. The card links the receipt and says so before the press; it has no "Undo".

Related: docs/memory/workspace/assistant-chain-payment-order.md, docs/memory/workspace/assistant-chain-invoice.md, docs/memory/workspace/assistant-chains-census-payments.md
