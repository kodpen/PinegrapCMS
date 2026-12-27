---
name: assistant-chains-census-returns
description: Census of assistant chains, returns: open, approve, return label, received, stock back, refund, return invoice, the mails; the functions, their refusals and what the return kind lacks
---

Read in code on 2026-12-26, not tried: findings, not rules. Paths are under `pinegrap/`; functions without a file are in `includes/fn/returns.php`.

## What holds for every line?
- Screens `view_return.php`, `add_return.php`; right `validate_ecommerce_access()`. The model functions stand without the screen, ask no right themselves and answer `ok`, `error`, `code`.
- Kind `return` (`includes/workspace/ai_store_kinds.php`): right `ecommerce`, actions `create`, `update` and `label`, tier 3, `ask_always`; writer `ws_change_write_return()` calls the functions below.
- `status_was` refuses a return moved meanwhile. Received, closed, given back and sent back mail nobody.

## Accept: open it?
- "Record the Return Request": `pg_return_staff_record()`, over `pg_return_create()`. Refuses an unpaid order, one neither complete nor exported, no reason, no lines left. Quantities and a late return: `pg_return_staff_asked()`. Kind: there (`create`, `assistant-chain-return-open-label.md`).
- The customer is mailed only when ticked. Undo: close it.

## Accept: approve or reject?
- `pg_return_staff_move()` to `approved` or `rejected`; a rejection needs a note, an approval too when there is no return code and no address. Mails the decision unless `notify` is false. No way back but closing. Kind: there; it cannot leave the mail out.
- Without the goods: `pg_return_waive_goods()`, kind: there (`without_goods`).

## Accept: the return label?
- "Create Return Label": `pg_return_create_label()`, over `pg_shipment_label_create_for_return()` (`includes/fn/shipment_labels.php`). Needs an approved return, no active label and a carrier service that is on; an unclear earlier answer refuses until confirmed. The service may charge.
- Always mails the code when one came, so approval and label make two mails.
- Way back: `pg_shipment_label_cancel()` with the label's id (`pg_shipment_label_return_rows()`), on the order's screen; the cancelled code stays on the return. Kind for the label: there (`label`); none for its cancel.

## Received: the goods and the stock?
- `pg_return_staff_move()` to `received`, stock in the same transaction (`pg_return_stock_move()`, `includes/fn/returns_stock.php`). Kind: there (`goods`); without `goods` no stock moves.
- Said later: `pg_return_stock_save()` moves the difference only, so a repeat is harmless. No kind.

## Received: the refund?
- "Refund the Money": `pg_return_refund()`, method `driver`, `manual` or `credit`. Refuses a return not received, a cancelled order, an amount over what is left, `refunded_was` moved. `unclear`: the money may have gone. Mails the customer unless `notify` is false. No way back.
- Kind: there (`refunded`) with `driver` and `manual`; no store credit, and money that pays another invoice is sent to the screen.

## Received: the return invoice?
- "Create the Return" in `add_erp_return.php`: `erp_invoice_return()` (`includes/erp/returns.php`) with the invoice and its lines' quantities. Issued at once; refuses a draft, a cancelled invoice, more than is left, a locked period. No mail. It moves stock only where the invoice did.
- From an order: the `return_inv` action, everything left on the invoice of a cancelled or fully refunded order (`assistant-chain-order-documents.md`).
- Right: the ERP's (`validate_erp_access()`), not the shop's.
- Way back: Cancel on `edit_erp_invoice.php`, first `erp_edoc_invoice_provider_cancel()`, then `erp_invoice_cancel()`; the second alone leaves the document at the provider.

## The customer's mail that asked for it?
- Kind `mail_reply` (`includes/workspace/ai_ws_kinds.php`): a draft, or with `send` the mail at once through `ws_mail_reply_send()` (`includes/workspace/mail_reply.php`). It holds no return or order.

Related: docs/memory/workspace/assistant-chains-census.md, docs/memory/workspace/assistant-return-refund-moved.md
