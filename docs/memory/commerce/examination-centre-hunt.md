---
name: examination-centre-hunt
description: Bug hunt of an examination centre (2026-12-29): dates in two halls, a school's order for its pupils, admission papers, two markers, results at one hour, certificates; fixed, read clean, left
---

## Which story was walked?
A centre that holds language and trade examinations: event tickets with a product form per piece (candidate, school, birth date, a note on extra time), a resit as a second product, an application programme for the marks, a course for the certificate, a Data table with formulas.

## What was fixed?
- The ticket, the door list and guests.csv name the candidate, not the school or the payer: `event-ticket-guest-name.md`.
- `IF(Average>=6.5,1,0)` and `ROUND(6.44,1)` on a site with a decimal comma: `../workspace/workspace-calc-numbers.md`.

## What was found and left as an issue, its file held by another PR?
- #23244: a certificate's "Print or save as PDF" and "Check" buttons are white on a pale page: `certificate.css` reads `--bs-primary`, which Bootstrap 6 does not define. The pages without the panel's look take `--bs-primary-base` or `--bs-primary-bg`.
- #23245: a figure typed into a Data table's Number column with more decimals than it keeps (none by default) is rounded, and the screen only says "The cell was saved."

## What was walked and clean?
- An event page with two fees at 1440 and 390; an order of 25 pupils, its receipts and tickets; "Full" and the waiting list's mail; the ticket moved to another date or cancelled; one pupil returned by name with the refund mail.
- The door at 390: valid, shown twice, another hall, unknown, the line dropped; the list on a phone, printed and as a CSV; the search with Turkish letters.
- "Edit the answers" of View Order: the corrected name is on the order and the door list at once.
- Two outside reviewers by link: the blind sheet hides name, e-mail and phone, neither sees the other's marks; "Needs consensus", Settle, the preview and four result mails, each with its own name.
- The certificate and its public check with ş, ğ, İ; after a change of name both show the new one under the same code.
- Read only: a deleted account's course progress goes, and its code then says that no certificate has it; a decision changed after its mail asks for a new send.

## What is left, and is no fault?
- The same pupil twice in one order gives no notice.
- "Fewer pieces" on an unpaid order voids the last tickets; the pupil cannot be picked.
- The note on extra time is on the order and the return screen, not at the door nor in guests.csv.
- Taking a certificate back is "Reset progress".

## What did the second walk find? (2026-12-29, no fault)
- Objection form: an application programme gives it the last day. A form left open and sent after it is refused with the programme's own text, nothing saved. The programme opens only with a round, its end and criteria whose weights make 100.
- Another member's results: the submission's address, its page and the member's own list show nothing of it, the staff list answers 403, signed out goes to the sign-in.
- "Visitors by kind": sold and returned tickets by examination add up; people checked in were not tried.
