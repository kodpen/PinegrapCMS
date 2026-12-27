---
name: erp-e-document-guards
description: What stops a cancel under a send in flight and a hand-over to GİB of a cancelled invoice, and why the invoice screen prints a provider's refusal to cancel.
---

## Can an invoice be cancelled while its send is in flight?
- No. `erp_edoc_invoice_cancellable()` refuses a row at `sending` with no `edoc_external_id` that is not stalled (`erp_edoc_invoice_send_stalled()`): "The document is being sent right now; open the invoice again in a minute and cancel it then." A stalled one goes on to the driver, which looks for what the stopped try left.
- Why: both drivers answer "nothing there" for a row without an id, so the invoice was cancelled here, and the send then wrote its draft onto the cancelled row (bug hunt erp-edoc-send-cancel, 2026-12-04).

## When is a draft at the provider handed to GİB?
- `erp_edoc_invoice_submit_refusal($invoice)` (pure) is the one gate: the hand-over itself, the invoice screen's Hand to GİB button and the invoice list's bulk hand-over ask it. It refuses a row without provider or id, a draft or cancelled invoice, and `sent` / `accepted`.
- A cancelled invoice's draft is deleted on the provider's own screen; the refusal says so.

## What does the invoice screen say when the provider will not take a document back?
- The reason of `erp_edoc_invoice_cancellable()` (an e-Invoice that has gone: the buyer's return invoice takes it back; a send in flight) is printed under a disabled Cancel the Document button, as the period lock's is. Before, the button disappeared without a word.

## What does İşbaşı's status question answer when the invoice's record cannot be read?
- `erp_edoc_isbasi_poll_list_read()` (pure): when `GET invoices/{id}` failed (not a 404) and the outgoing list has no row for the invoice, the question fails with İşbaşı's words. It used to answer `sent`: a draft lost its Hand to GİB button, and a refused hand-over, which reads the record back to judge itself, was reported done.

## What does Cancel answer for an İşbaşı e-Archive past the cancellation window?
- On the press, `erp_edoc_isbasi_cancel_invoice()` reads the record it already fetches: `erp_edoc_isbasi_earchive_window_closed()` (pure; e-Archive, `eStatus` 10, not cancelled, `isCancellable` false) refuses with the way out, the consumer's signed return section recorded with Return an Invoice. Before, it sent the operator back to İşbaşı's screen, which no longer cancels it: a loop (#13155).
- The screen's offer reads no record (quota), so its note only says that when İşbaşı no longer offers Cancel the window has passed and the return section applies.

## What is still open?
- The screen still offers Cancel past the window: disabling it before the press needs the window's start and length decided (`erp-edoc-cancel-paths.md`, `docs/erp_malimusavir_sorulacaklar.md`), or a record read per screen open.

Related: erp-edoc-send-and-cancel.md, erp-edoc-cancel-paths.md, erp-isbasi-poll-documents-screens.md

## What holds two hand-overs of one invoice at once?
- `erp_edoc_invoice_submit()` takes a named lock of the invoice without waiting (`erp_start_lock('edoc_submit', $id, 0)`), reads the row after it and calls the driver in `erp_edoc_invoice_submit_now()`. The second request is refused with a sentence. Screens, the bulk action, the order's flow and the Site API all pass here (#21889). Before, both read `created` and both reached the provider.
- The lock goes with the database connection, so a process that dies leaves none.
- The e-Delivery Note has its own (`erp_waybill_addresses_send()`); no driver sends one yet (`send_waybill`).
