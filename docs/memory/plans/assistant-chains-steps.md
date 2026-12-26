---
name: assistant-chains-steps
description: What each step of the assistant chains plan holds: the engine, the card, an order's documents, label, money, PDFs, the census, many orders, the API routes
priority: 7
---

Plan: `plans/assistant-chains.md`. Functions named here: found in code 2026-12-26, read again before use.

## CHN1 and CHN2, the engine?
- CHN1: the two columns, in the baseline too, run twice on a dev database; readers of a chain's steps in order and of the step that runs next.
- CHN2: `propose_change` and `workspace.changes.propose` take `chain`: the changes in order. Refused: one step, more than eight, a kind that is a person's alone, a bulk card, steps on unrelated records.
- A step refused now only by what an earlier step of the chain lifts is accepted and marked as waiting on it; the action's entry lists which refusals it lifts. Every other refusal is told to the assistant, which says it in words and leaves the step out.
- Applying: the chain's rows are locked, one step a request, each checked again first. After a failure "Try again from here" checks again and goes on; "Leave the rest" closes the rest.
- The result is one locked line under the answer: each step's record as its tag (`<#invoice:12>`), a failed step with its reason.
- A reader for the assistant: what can be done to this order now and why not, from `erp_order_flow_state()`.
- "The last order" and an order by number are found with the reader the assistant has; when two fit it asks with the question card.

## CHN3, the card?
- `plans/assistant-chains-screen.md`: one card, drawn by the shared card script, in every assistant window, the Studio's Assistant tab and under a channel answer. Screen check with that file's list.

## CHN4 and CHN5, an order's documents?
- Actions of `order`: `invoice`, `edocument`, `waybill`, `unbill` (cancel the invoice of a cancelled or refunded order), `return_inv`. All through `erp_order_flow_run()`, which is made to return the ids of what it made.
- Each asks for the ERP's right itself: the order kind's own right is the shop's alone.
- Told on the line before the press: an issued invoice keeps its number and is never deleted; an e-Invoice handed to the tax office cannot be cancelled; sending ends later, so the result says "sent, waiting".
- With the ERP set to invoice by itself at payment or shipping, a later invoice step finds the invoice made and gives it.
- No provider sends an e-delivery note from the ERP today: the assistant says so and proposes the paper note.
- CHN5: action `label` through `pg_shipment_label_create()` for one address; a tag `label` that opens the label; `restock` on a cancel, starting as the Cancel window starts it. A site whose documents are Paraşüt's own (`parasut_order_documents_in_erp()` false) gets the same two actions through `parasut_create_invoice()` and `parasut_create_shipment()`, with the checks its buttons run.

## CHN6 to CHN10?
- CHN6 (poll 566): store credit through `pg_credit_refund_cancelled_order()`, refund through `pg_order_refund_plan()`, `pg_order_refund_send()`, `pg_order_refund_follow()`; paid through `pg_order_record_payment()`. Never applied without a press; an unclear answer of the payment provider stops the chain and says the money may have gone.
- CHN7: under the result a "PDF" link for each invoice, delivery note and label, opened through the document's own screen and its right. In a channel a tick "Put the PDFs in this channel", off, with the line that every member will be able to open them; ticked, each file is posted under the answer.
- CHN8: `workspace/assistant-chains-census.md`: for each area of `plans/assistant-chains-list.md`, the screen's function, what it refuses, whether it can be called without the screen. With it the chains of a return and of a quote (issue, e-document, e-mail to the customer).
- CHN9: a bulk kind for orders (invoice, delivery note, label, shipped): a card of rows, each row applied alone, failures listed with their reason.
- CHN10: `erp.invoices.edocument.send` and its state, cancelling a label.
