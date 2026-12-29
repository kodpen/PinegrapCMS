---
name: assistant-chain-return-money
description: A return's return invoice (return_inv) and its refund given as store credit (method credit) by an assistant: rights, figures on the card, no second one, order in a chain
---

## Which changes are there, and what does each run?
- Kind `return`; code in `includes/workspace/change_return_money.php`, loaded where one of the two is met. Both are tier 3: only a person's own press applies one.
- Store credit: `update` with `status` `refunded`, `method` `credit` and `amount`. It runs `pg_return_refund()`, "Refund the Money" with store credit ticked; the reckoning and its refusals are `fn/store_credit_refunds.php`, which an order's `credit` uses too.
- `return_inv` takes no field. It runs `erp_invoice_return()` (`includes/erp/returns.php`) with the return's lines, dated today, as the invoice's Return screen does.

## Whose right is asked for?
- Store credit: the shop's right, as the return's screen. `return_inv`: the shop's and the ERP's (`ws_order_documents_refused()`).
- The card's invoice figures are worked out for each reader and shown only with the ERP's right. The change row keeps a fingerprint of them, never an amount.

## Which amount is applied?
- Store credit: the card's field `credit` is what the customer gets, the bonus included, in the base currency. The site fills it (`ws_return_credit_fill()`); the press works it out again and another amount gives nothing, with the new amount in the refusal.
- `return_inv`: lines, quantities, tax and totals come from `erp_return_build_kept()`, the builder of the write. When what is left of the invoice changed since the proposal, nothing is issued (`ws_return_invoice_moved()`).

## What is refused, with its reason?
- No method named: "Choose how the money goes back: driver, credit or manual." It is asked, never guessed.
- Store credit: no customer account, an unknown exchange rate, a refund whose end nobody knows, more than is left, money that pays another invoice by now (the return's own screen asks to confirm that one).
- `return_inv`: a return not refunded, an unclear refund, no issued invoice, nothing left on it, a locked period, lines that cannot be matched for certain.

## How does a return get no second return invoice?
- The register keeps no link from a return invoice to a return. `pg_return_invoice_found()` (`fn/return_invoice_found.php`, which the return's refund and its Exchange card ask too) tells it by the lines of the return invoices written since the return was opened; what stays unclear is sent to the invoice's own screen.
- It is asked again at the press, under the return's refund lock. In a chain a return that has its own counts as done (`already`); two such steps for one return are refused.

## Which place does it take in a chain?
- After the step that refunds the return: until then its card says that the amounts are worked out again. A return opened in the same chain takes neither: it is not received yet.
- The return invoice is offered as a PDF like the other documents a chain made.

## What does an assistant read first?
- A return's read has `can_now.store_credit` and, for a reader with the ERP's permission, `can_now.return_invoice`: possible, or why not.

Tests: `tests/workspace_change_return_money_test.php`.

Related: docs/memory/workspace/assistant-chain-order-money.md, docs/memory/workspace/assistant-chain-order-documents.md, docs/memory/commerce/store-credit-refunds.md
