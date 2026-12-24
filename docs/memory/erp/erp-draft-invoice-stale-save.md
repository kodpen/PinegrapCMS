---
name: erp-draft-invoice-stale-save
description: Two people on one Draft Invoice: a save or an issue from a screen opened before another save is refused once, what was typed stays, a second press replaces; the digest it compares
---

## What happens when somebody else saved the draft while it was open?
- Save Draft and Issue the Invoice are refused once: nothing is saved, no number is taken, what was typed stays on the screen, and the message links to the saved draft in a new tab. A second press replaces the saved draft knowingly, as on Edit Quote (`lead-to-sale-hunt.md`).
- Before, the second save wrote the whole draft from its old screen: the first person's added line and changed price were gone and nobody was told.

## How is it known?
- The form posts `draft_was`, `erp_invoice_draft_digest()` of the draft it was opened on: the header fields and line fields the form writes. Totals, the account's copy, row ids and times are left out, so somebody's save that changed nothing holds nobody.
- `erp_invoice_draft_save()` compares it (`$data['stored_was']`) under the draft's row lock, before it writes, and reads the lines with `FOR UPDATE`: a plain read in a transaction begun earlier would see the old lines.
- A form that comes back for another reason (a bad date) keeps the digest it was sent with; only this refusal hands out the new one. Taking a new one each time would let a change made in between pass unseen.
- A caller that gives no digest (the API, which has `If-Match`; a form opened before the update) saves as before.

## What if the draft was issued meanwhile?
- The screen goes to the issued invoice, as before, and now says that the press saved nothing. The text also reads right after a double press of Issue the Invoice.

## What is not held?
- Delete Draft from an old screen: it asks for a confirmation, but does not say that the draft changed.
- Edit Purchase Order has the same fault: issue #19045.

Tests: `tests/erp_draft_invoice_stale_save_test.php`.

Related: docs/memory/erp/erp-manual-invoice-draft-issue.md, docs/memory/ui/two-people-one-record-hunt.md
