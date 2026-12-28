---
name: assistant-chain-invoice
description: The invoice kind an assistant proposes (draft, issue, e-document, e-mail): its rights, what each action runs, what is refused, what the card says before the press
---

## Which actions has the invoice kind, and what does each run?
- `erp_invoice` in `ws_change_types()`, its code in `includes/workspace/change_erp_invoice.php` (#21827), loaded where it is used. Sales invoices only: no return, no purchase.
- `create`: `erp_invoice_draft_save()`, fields read as a quote's are. `issue`: `erp_invoice_issue()`. `edocument`: `erp_edoc_invoice_send()`, or `erp_edoc_invoice_submit()` for a document waiting at the provider. `email`: `erp_mail_invoice_send()`, with the PDF. `payment`: `assistant-chain-payment.md`.
- Series, currency, rate, tax and rounding are the ERP's own; `ws_erp_invoice_built()` runs the save's own line arithmetic, so the card shows the amounts the row will have.
- Right: `erp` with write; tier 3, so a person presses, never an app or the assistant itself. The kind is offered only while the ERP module is on.
- A chain is `create`, then `issue`, `edocument`, `email` on `step:1`; each also stands alone on an existing invoice.

## What is refused before the press?
- What the ERP function refuses, asked in its order (`ws_erp_invoice_issue_refusal()`): passive account, buyer fields, locked period, no rate, credit limit. An issue refusal takes no number.
- A line at 0: the invoice's screen asks about it, so it is issued there. A tag of a person or record in the mail's text: the customer reads it.
- In a chain, what can never work here (no provider, no sender address) is refused before anything is written (`ws_erp_invoice_never()`).
- Keys of `ws_erp_invoice_read()`: `not_issued`, ended by an issue step (`lifts`); `already`, taken as done by a chain and refused on a single card.

## How is a second issue or a second mail made impossible?
- The card keeps the digest of the draft it showed (`erp_invoice_draft_digest()`); `erp_invoice_issue(…, $digest)` compares it under the row lock, where the status is read too. Two presses, two cards or an edit in between: one issues, the others are refused. (tried 2026-12-27)
- `email` keeps the address and the last mail it knew; `ws_erp_invoice_email()` compares them under a `GET_LOCK` per invoice. (tried 2026-12-27)
- A draft changed between two steps, or an address changed before the mail, stops the chain; the card then shows the new amount or address and "Try again" goes on with it (`ws_erp_invoice_relaid()`, #22465). An invoice mailed meanwhile stays stopped.

## And the mail the site sends by itself?
- With automatic invoice mails on, the issue card warns of it, and an `email` step after it counts as done: the customer is not mailed twice. An earlier mail sent by hand is only a warning.

## What does the card say about undoing?
- Draft: no number yet, changed or deleted on its own screen. Issue: no way back; taken back with a cancellation or a return invoice. E-document and e-mail: not taken back by a press.
- After a send the provider never answered (a stalled row, or the driver's `send_lost`) the card refuses and names the invoice's own screen: a second send could write a second document, and a card cannot say that somebody looked at the provider.

## Where does a further invoice action go?
- A reminder or the like gets a file of its own, as the payment has, asked for from branches here: its refusal in `ws_erp_invoice_read()`, its sentences in `ws_erp_invoice_words()`, its warning in `ws_erp_invoice_warning()`; then the action in the catalogue.
- The sentences reach `lang()` through a variable, which `tools/check_lang.php` does not see: `tests/workspace_change_erp_invoice_test.php` asks for their Turkish.
- An ERP function called from the Workspace may use files only the ERP screens load: issuing needs `hours_list.php` and `stock_measure.php`, required in `ws_erp_invoice_issue()`. Without them it died after the invoice was issued.

Related: docs/memory/workspace/assistant-chain-order-documents.md, docs/memory/workspace/assistant-chains-census-invoices.md
