---
name: assistant-chains-census-invoices
description: Census of assistant chains, a quote accepted and an invoice without an order: draft, issue, e-document, e-mail, cancel; the functions, their refusals and what the kinds lack
---

Read in code on 2026-12-26, not tried: findings, not rules. Paths are under `pinegrap/`.

## What holds for every line?
- Right: `validate_erp_access()`; forms that write also ask `write`. The `erp_*` functions ask no right, run without the screen and answer `success`, `error`. The log line is the screen's own.
- Kinds: `erp_quote` (create, `invoice`) and `erp_invoice` (draft, issue, e-document, e-mail: `assistant-chain-invoice.md`). A quote's invoice is not yet continued by those steps in one chain; editing, deleting and cancelling an invoice have no kind.

## A quote: written, mailed, accepted?
- Write: `erp_quote_save()` (`includes/erp/quotes.php`); kind: there, at most 100 lines.
- Accept, reject, open again, cancel: `erp_quote_set_status()`. Refuses a move that cannot follow; an invoiced quote moves no more. Mails nobody. Way back: `open`. No kind.
- E-mail: `erp_quote_mail_send()`, at once with the PDF; the address is never filled in for the caller. The guest link is put together by the screen: `erp_quote_link_issue()`, the mail, then `erp_quote_link_revoke()` or `erp_quote_link_drop()`. No kind.

## Quote to invoice?
- `erp_quote_to_invoice()` makes a draft. Refuses a rejected, cancelled or invoiced quote, but not an open one: a chain asks for acceptance itself. Way back: delete the draft. Kind: there.

## A draft from words?
- `erp_invoice_draft_save()` (`includes/erp/invoice_manual.php`) with header and lines; `erp_invoice_create_manual()` drafts and issues in one transaction. The screen's reader `erp_invoice_form_read()` needs the form object: a step builds the data as `ws_change_erp_quote_data()` does for a quote.
- A draft has no number, posting or mail. Way back: `erp_invoice_draft_delete()`, drafts only.

## Issue?
- `erp_invoice_issue()`: number, account and stock in one transaction. Refuses a passive account, buyer fields the provider needs, no lines, a locked period, no rate, the credit limit; a line at 0 is asked about (`zero_price`).
- It announces `erp.invoice.created`, and `erp_mail_auto_consider()` (`includes/erp/mail.php`) may queue the customer's mail; with a provider it waits for acceptance. No way back but cancelling.

## The e-document?
- `erp_edoc_invoice_send()` (`includes/erp/edoc/service.php`): with `ERP_EDOC_AUTOSEND`, the default, the same call hands it to the tax authority; otherwise `erp_edoc_invoice_submit()` does. `erp_edoc_invoice_poll()` asks the state.
- Refuses: no provider, not a sale, a draft, already sent. It answers before acceptance, so a chain cannot wait for it in one press.

## The e-mail?
- `erp_mail_invoice_send()`: at once, no way back. Refuses a draft, a cancelled or a purchase invoice. After the automatic mail it writes a second time: a step reads `erp_document_mails` first.

## Cancel an issued invoice?
- Composed inline in `edit_erp_invoice.php`: receipts and returns refuse, then `erp_edoc_invoice_provider_cancel()`, then `erp_invoice_cancel()` (`includes/erp/returns.php`). The second alone leaves the document at the provider. Final; it keeps its number.

Related: docs/memory/workspace/assistant-chains-census.md, docs/memory/workspace/assistant-chains-census-payments.md
