---
name: erp-order-documents-flow
description: The order screen's documents card (includes/erp/order_flow.php): the four documents, step states, the one Next button, and why a step only calls its own screen's function.
---

## What does the card show?
- `erp_order_flow_card()` on `view_order.php` (`#erp_order_documents`): the order's invoice, its e-document (e-Fatura or e-Arşiv, `erp_order_flow_edoc_kind()` from `erp_edoc_invoice_expected_kind()`), the delivery note and its e-Delivery Note, each with where it stands. A cancelled or refunded order adds the reverse steps (erp-order-cancel-and-refund.md).
- `erp_order_flow_state($order_id)` → steps with state `done | ready | waiting | blocked | unavailable | later`, a reason, links, and `next`. Without a provider the two e-document steps are not drawn (unless this order's documents went through one before).

## How does a step run?
- `erp_order_flow.php` (POST, token, ERP gate) → `erp_order_flow_run($order_id, $action)`. Actions (`erp_order_flow_actions()`): `invoice`, `edoc_send`, `edoc_submit`, `edoc_poll`, `waybill`, `ewaybill`, `invoice_cancel`.
- Each step calls the same function its document screen calls, with the same gates (`erp_invoice_from_order()`, `erp_edoc_invoice_send/submit/poll()`, `erp_waybill_create()`, `erp_edoc_waybill_send()`). A new step is a new function there plus a branch here; the card never decides anything a document screen does not.
- Only a step the card offered runs: a stale page gets "This step is not available for the order any more".

## Which order do the steps follow?
- `next` is the first unfinished step that can run; a blocked step stops the chain. A document waiting for GİB does not hold the delivery note back (the answer can take hours). Nothing runs by itself; every step is a click (the automatic invoice reuses the invoice step: erp-auto-invoice.md).
- The invoice step warns, and stays offered, when the contact card's tax number is not the account's (erp-order-tax-number-difference.md).
- The invoice step is blocked before a number is spent when the provider would refuse the buyer (`erp_edoc_account_missing()` on the account the invoice goes to or would open, see below); the e-document step shows missing fields, the send gate or the date order and links to the repair on the invoice (`#edoc_fix`, `#edoc_date`; erp-edoc-send-readiness.md).
- A delivery note written before the invoice is tied to it when the invoice is issued, and its ship date and carrier fill the invoice's empty fields: the invoice writer does it (`erp_order_invoice_take_waybill()` in `erp_invoice_from_order()`), so Invoice an Order, the API and the till tie it too; until PR #12714 only this card did, and the note read not invoiced (`tests/erp_order_invoice_waybill_test.php`).
- No driver sends e-Delivery Notes yet, so with a provider that step reads unavailable.

## Which account does the invoice step check?
- `erp_order_flow_invoice_buyer()`: the invoice's own account once it exists, before that `erp_order_invoice_account_id()` (the order's account, else the contact's; the writer's rule), picked by `erp_order_flow_invoice_account_id()`.
- Not `orders.erp_account_id`: only the invoice writer, an on-account checkout and a counter sale fill it, so a returning customer's web order holds 0 until it is invoiced; the check was skipped and the provider refused the e-document (fixed in #1363).
- A new customer's first order has no account yet: the step checks the fields the invoice would open it with (`erp_account_data_for_contact()`: the contact card, gaps from the billing block, as `erp_account_for_contact()` saves them), unsaved; before, the gap showed only at the e-document step (#1369). The repair is the account form filled in the same way, `add_erp_account.php?contact_id=N&order_id=M` ("Open an Account", `erp_order_flow_buyer_card()`, `tests/erp_order_flow_test.php`), not the contact card: it has no district (foreign buyers), its street brings the whole address, and it needs the contacts right.
- GİB's registered-name lookup is skipped (a network call). Only İşbaşı can then hold back an invoice that would pass: a listed VKN, no company, a one-word name.
- The other steps (e-document kind, reverse steps) and the state's `account` keep the invoice's account, else `orders.erp_account_id`.
