---
name: assistant-chain-order-documents
description: An order's documents proposed by an assistant (order actions invoice, edocument, waybill, unbill, return_inv): rights, what each runs, what is refused, found documents, lifts, what the card says
---

## Which actions are there, and what does each run?
- Kind `order` of `ws_change_types()`; code in `includes/workspace/change_order_documents.php`. Every one runs `erp_order_flow_run()`, the function of the order screen's own buttons, and only while the screen would offer it.
- `invoice`: the order's sales invoice, numbered at once. `edocument`: that invoice sent as e-Invoice or e-Archive, or a draft at the provider handed to the tax office. `waybill`: the paper delivery note, for one address (`address_id`) where the order has several.
- `unbill`: cancels the invoice of a cancelled order. `return_inv`: a return invoice for everything still left on the invoice, when the order is cancelled and its invoice can no longer be cancelled, or when all of it was refunded. On an invoice shared by several orders `unbill` is always refused and `return_inv` takes this order's lines alone (`invoice-several-orders-screens.md`).
- A refunded order that is not cancelled gets no `unbill`: the order's flow offers it a return invoice only. A refund of part of the money does not say what came back, so `return_inv` refuses it and points at the return form.
- An e-Delivery Note is never proposed: `can_now` says so and names the paper note.

## Whose right is asked for?
- Two rights, the order kind's own (the shop's) and the ERP's (Paraşüt's own documents and the label ask for the shop's alone: `assistant-chain-order-label-restock.md`; so do `paid` and `credit`: `assistant-chain-order-money.md`): `ws_order_documents_right_refusal()`, at the proposal, on the card and again at the press. With the ERP off it says that.
- Only a person's own press writes one: an application, a tier that applies by itself, "Apply all" and a job are refused (`ws_order_document_is()` beside `ws_change_person_only()` in `changes.php`; tier 3, `ws_change_tier()`).

## What if the document is there already?
- At the proposal it is refused with the document's number. One that appears later (the ERP invoicing by itself at payment or shipping, a colleague, a second press) is found at the press: in a chain the step is done and names that document, a card of its own says it is there. Nothing is issued twice; two presses at one moment were tried on a running site.

## Which refusals does an earlier step lift?
- `ws_order_document_plan()` (pure) gives a refusal its key: `order_cancelled`, `order_open`, `no_invoice`, `waybill_turn`, and `already`, which nothing lifts.
- `update` lifts `order_cancelled` and `order_open`, `invoice` lifts `no_invoice` (so its e-document can follow), `waybill` lifts `waybill_turn` (the next address's note).

## How does a step name what it made?
- `erp_order_flow_run()` returns `made` (`type` invoice or waybill, `id`) for each step that writes or sends one, and `invoice_return` is a step of it (`erp_order_flow_return_rest()`, `erp/order_flow_returns.php`). The order screen does not read `made`.
- A change applied on its own keeps it too, and its card links it: `assistant-card-made-document.md`.
- The chain and the decision name it by tag, which shows a number only to who may open the ERP. A sent e-document says "sent to the provider, waiting".

## What does the card say before the press?
- `ws_order_document_way_back()`: an issued invoice keeps its number and is never deleted, an e-Invoice at the tax office is only taken back by a return, a paper note is cancelled on its own screen. The invoice's number and what is left on it stand before it, through `ws_erp_money_out()`.

Test: `tests/workspace_change_order_documents_test.php`.

Related: docs/memory/workspace/assistant-chain-apply.md, docs/memory/erp/erp-order-documents-flow.md, docs/memory/erp/erp-order-cancel-and-refund.md
