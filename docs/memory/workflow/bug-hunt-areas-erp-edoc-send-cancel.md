---
name: bug-hunt-areas-erp-edoc-send-cancel
description: The bug hunt in the ERP's outgoing e-documents (2026-12-04): send, hand-over to GİB, status question, cancel; three faults fixed (PR #13156), one issue, what is clean and left
---

## Which area was it?
- `includes/erp/edoc/service.php`, `registry.php`, `isbasi.php`, the cancel and status parts of `parasut.php`, the send, hand-over, status, repair and cancel actions of `edit_erp_invoice.php`, the bulk e-document actions of `erp_invoices.php`, the order card's e-document step (`includes/erp/order_flow.php`). The incoming side was hunted before (`bug-hunt-areas-erp-edoc-incoming.md`).

## What was fixed? (PR #13156)
- İşbaşı's status question answered `sent` when the invoice's own record could not be read and the outgoing list did not carry it: a draft lost its Hand to GİB button, and a refused hand-over was reported done (`erp_edoc_isbasi_poll_list_read()`).
- An invoice could be cancelled while its send was in flight, and the draft the send then wrote onto the cancelled row could still be handed to GİB from the invoice, the bulk action or the order card (`erp_edoc_invoice_submit_refusal()`, the `sending` refusal in `erp_edoc_invoice_cancellable()`).
- The invoice screen dropped Cancel the Document without a word when the provider would not take the document back; the reason now stands under a disabled button, inside the sticky button bar (the period lock's note had overlapped the form while scrolling).
- Where each lives now: `erp/erp-e-document-guards.md`.

## What was read and found clean?
- Two sends at once: the claim on status, id and `updated_at` makes one; the stalled send after 15 minutes; a failed send keeps a written record's id.
- The readiness lists (`party_missing`, `document_missing`) feed the screen, the order card and the send alike; the final-consumer number only for the walk-in account or a person; carrier checks in the repair form.
- Move to today: lock, another year's number, foreign currency, a return all refuse it.
- İşbaşı body: withholding cards per code and rate, exemption code per line, ISTISNA / TEVKIFAT types, foreign currency with its rate, the payment date alone.
- Cancel paths against `erp/erp-edoc-cancel-paths.md`: draft deleted, unsent cancelled, e-Invoice refused (return), e-Archive through Paraşüt's API with `cancellable_until`.

## What is left?
- İşbaşı e-Archive past the cancellation window: Cancel is still offered, in a loop (issue #13155, needs the window decided).
- A failed send writes `error` without an `erp.invoice.edoc_changed` event or an activity line; whether a failure is announced is not decided.
- Two hand-overs of one draft at once (two tabs) both reach the provider; İşbaşı's answer to the second is read back, so the row ends right.
