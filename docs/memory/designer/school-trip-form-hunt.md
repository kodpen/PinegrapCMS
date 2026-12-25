---
name: school-trip-form-hunt
description: Bug hunt of a school trip (a designed form with a signature and a fee, from the parents' phones to the refund): what was fixed, what read clean, what was left
---

## What story did the hunt follow?
- A school plans a trip for sixty children: parents answer a designed form with a permission to sign and a fee to pay, the school follows who has answered, reminds the rest, moves the date, refunds a child who drops out and deletes the records at the year's end.
- On a sandbox (2026-12-23): a fee form of the designer with offline payment, a classic form with a signature, a phone of 390 px, five parents' records, then the Submitted Forms screen, cancel, refund, restore and delete.

## What was fixed (#19076)?
- Deleting a submitted form left its signature's drawing in `files` and on disk: `pg_submitted_form_delete()` asked what else names the file while the record's own `form_signatures` row still did. The row now counts as one that goes (`$leaving_uses` of `pg_record_files_owned()`). Erasure and the form submissions rule name signature files themselves and were right.
- The Export, the answer columns and the field filter of Submitted Forms read a signature as empty: its row holds only the file's id. `pg_submitted_form_answer_text_sql()` gives the file's name, so signed records are told from unsigned ones; the filter finds an upload by its file's name too. The import fills no signature from a file.
- The Payment column and the Unpaid filter went by `forms.paid_at`, which a cancellation or refund never changes. `pg_form_payment_ended_sql()` reads Refunded or Cancelled from the fee order; a part refund stays Paid, a restored order reads as before.

## What became an issue?
- #19106: after Back a field shown by a rule stays hidden while its answer is back, and the form is refused for it.
- #19107: Edit Submitted Form, the widgets' `paid` field and the API's `paid` went by `forms.paid_at` alone; fixed in #19560 (`custom-form-fee-ended.md`).
- #19108: a submission typed in by staff for a form with a fee has no payment to record (decision).

## What read clean?
- Two children sent one after the other from one phone; a conditional field; no sideways scroll at 390 px.
- A finger-drawn signature kept over a refused form and a turned phone; after Back the pad is empty and says so.
- A payment left half way: the record is saved, its order opens from the panel, and the abandoned-cart pass passes over it (a fee order has no `order_date`).
- The receipt of an offline fee, Record an offline payment, the order's cancel and restore.

## What was left?
- Not in the product: a closing date or a limit of places for a form, one form with both a signature (classic forms) and a fee (designed forms), a message to those who have not answered or paid.
- Drawings left by records deleted before the fix stay in the File Manager.
- Two copies of one fee form open in two tabs share one open payment per session; the return from a payment page then meets the later one (read in the code, no payment service was reached).
- Card payment, the reminders' sending and the Workspace's flows were not run.

Related: docs/memory/designer/form-payment-step-hunt.md, docs/memory/designer/signature-fields-hunt.md, docs/memory/designer/custom-form-payment-staff.md
