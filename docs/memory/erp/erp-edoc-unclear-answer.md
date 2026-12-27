---
name: erp-edoc-unclear-answer
description: A send or a hand-over to GİB that ended without an answer is asked about before it runs again: how it is known, the mark on the invoice row, who may confirm (#21890)
---

## When is the last send unclear? (`erp_edoc_invoice_send_unclear()`)
- The row stands at `sending` without a provider id for over 15 minutes (`erp_edoc_invoice_send_stalled()`: the process died), or the driver's `send_lost` says its last create got no answer (İşbaşı, from `erp_edoc_log`, kept 30 days).
- Paraşüt has no `send_lost`: its next send looks for the record the lost one may have written (erp-parasut-send-failures.md). A stalled row is asked about there too.

## When is the last hand-over to GİB unclear? (`erp_edoc_invoice_hand_over_unclear()`)
- `erp_edoc_invoice_submit()` writes the mark `[?]` to `edoc_error` before it calls the driver, and the status stays `created`. An answer replaces it; an `unclear` one is written behind it (`[?] <the provider's words>`). So a time-out and a process killed in the middle leave the same mark.
- The mark is not written over: a row it cannot be written to is not handed over.
- Ask After the Status that is answered clears it (the poll writes `edoc_error`): the provider has then said where the document stands.
- `edoc_error` is shown through `erp_edoc_invoice_last_message()`, never read raw: it puts a sentence in the mark's place. A new screen that prints the column uses it.

## Who asks, and who may confirm?
- `erp_edoc_invoice_send()` and `erp_edoc_invoice_submit()` refuse an unclear invoice themselves, with where to look and what to do. `erp_edoc_invoice_unclear_confirm($id)` before the call is the yes; it holds for that request alone and is not kept on the row.
- Only two places can say yes: the invoice screen (Send, Move to today and send, Hand to GİB: the first press asks, a page opened earlier is refused) and the Site API (`confirm_unclear`, with and without `hand_over`).
- The bulk action skips such an invoice with the reason; the order's e-document step is blocked with the reason and a link to the invoice, so an assistant is told the same.
- The hand-over that follows a fresh send in the same press (`erp_edoc_autosend`) is not asked about: the draft is a moment old.

## Why ask and not look by itself?
- İşbaşı has no question that finds an invoice by the store's own number, and a hand-over makes a legal document that is taken back only at GİB. A person looks; the store never guesses.

## What about the e-Delivery Note?
- `erp_waybill_addresses_send()` has its own path and no driver sends one (`send_waybill`): nothing to ask yet.

Related: docs/memory/erp/erp-edoc-send-and-cancel.md, docs/memory/erp/erp-e-document-guards.md, docs/memory/api/api-edocument-and-label-cancel.md
