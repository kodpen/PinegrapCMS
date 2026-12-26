---
name: assistant-chain-order-label-restock
description: An order's shipping label (order action label), the stock of a cancelled order (restock, restock_sent) and Paraşüt's own invoice and waybill proposed by an assistant: rights, cost, unclear carrier
---

## What does the action `label` do?
- Kind `order`; `includes/workspace/change_order_label.php`. Makes the label of one address with `pg_shipment_label_create()`, the write of the order screen's Create Label. Its lock and `asked` row keep two presses from buying two labels (tried with two at one moment: one call to the carrier).
- An address may be left out only when the order has one; with several the refusal lists them as "id (name, city)" and the model is told to ask the person which.
- It is refused where the screen refuses it. What the screen asks a person to confirm (asked before, cash on delivery, refunded before sending, proof waits) is refused here and sent to the order's screen.
- A label that is there already gives `already` with its tag; `update` (status) lifts `order_cancelled`.

## What if the carrier does not answer?
- The refusal says the service did not tell whether the label was made; the `asked` row stays, the next press does not ask the carrier again and says a second label may be charged for.

## What does the label's card say?
- `ws_order_label_warning()`: which service and address, that it may charge, that the customer is not told (making a label mails nobody; marking as shipped does), and whether the label can be cancelled on the order's screen or only in the service's own panel.

## Whose right is asked for?
- `ws_order_document_road()` gives an action's road: `label`, `parasut` or `erp`. The first two ask for the shop's right alone, as their screens do; `erp` for the ERP's too. Read at the proposal, on the card and at the press.
- All are tier 3 and a person's press only: no application, tier, job or "Apply all".

## What is the tag `<#label:id>`?
- A record kind (`refs.php`) of a row of `shipment_labels`: an active one opens `shipment_label.php`, any other the order. Without the shop's right it shows no number and no link.

## How does a cancel say what becomes of the stock?
- Fields `restock` (units not sent, true when left out) and `restock_sent` (sent units, false when left out), only with `status` cancelled; `includes/workspace/change_order_restock.php`. They start as the Cancel window's switches and use its words (`pg_order_cancel_stock_switches()`).
- `ws_order_restock_fill()` writes a switch into the proposal only when it has units, so the card shows it. A flow's or job's cancel that did not name them keeps the cancel's own default (`ws_order_restock_unasked()`).
- The write is `process_order_cancellation()`, which runs once an order: lines already back are not put back twice.
- An order's Edit fields in the Workspace draws both, under status Cancelled.

## What about a site whose documents are Paraşüt's own?
- When `parasut_order_documents_in_erp()` is false, `invoice` and `waybill` run `parasut_create_invoice()` and `parasut_create_shipment()` with the checks of the order's buttons (`change_order_parasut.php`); `edocument`, `unbill` and `return_inv` stay the ERP's. The label and Paraşüt files are loaded where the road leads to them, never by `bootstrap.php`; the Paraşüt one brings `includes/fn/parasut.php`.
- Paraşüt writes one delivery note for the whole order: `address_id` is refused. Its record is no record here, so the line names the order.
- An earlier try with no answer is said on the card: Paraşüt is searched first. There is no way back but in Paraşüt.

Tests: `tests/workspace_change_order_label_test.php`, `tests/workspace_change_order_restock_test.php`, `tests/workspace_change_order_parasut_test.php`.

Related: docs/memory/workspace/assistant-chain-order-documents.md, docs/memory/commerce/order-cancel-stock.md, docs/memory/workspace/workspace-order-ship-change.md
