---
name: custom-form-finished-later
description: A site form saved for later and finished by its sender gives and charges what one sent in one go does, once; what "once" is read from, the fee, staff's finish, what is left out
module: form_finish, form_gives
---
# A form finished in a second sitting

## What does the finish by the sender give?
- What a form sent in one go gives: contact fields, the group (double opt-in held as usual), membership, volunteer application, consent rows. Submitted Date becomes the day of the finish (#20327).
- Before, only the e-mails, campaigns and the programme entry followed; the promised group and membership never came, and a fee was never asked.
- `pg_form_gives()` (`includes/fn/form_gives.php`) runs all of it for both doors: `custom_form.php` and `pg_form_finish()` (`includes/fn/form_finish.php`, from `edit_submitted_form.php`). A new gift goes in there. The answers are read as stored at the finish (`pg_form_finish_answers()`).

## And the fee?
- Architect (2026-12-25): its sender's finish works the fee out from the answers as they stand, at today's price, refuses an amount as Submit does, writes the one order and leads to the payment alone on the form's page (`pg_form_finish_pay()`), which the classic page draws too. A second press finds the same order.
- The contact is written at once; what the form gives and the e-mails wait for the payment, as after Submit (`custom-form-fee-gives.md`).
- Staff's finish (Edit, the list, Publish) writes an unpaid offline order, as Add Submitted Form (`typed-submission-fee.md`). The API's `complete` writes none.
- Records finished before this have no order and show no Payment: nothing tells them from ones sent before the form had a fee.

## Who is the sender?
- `forms.user_id`, saving on the site's record page. A forms manager is staff, also on a record of their own: they give nothing and the date stays, as does another registered user or the record's form editor.

## How is "once" known without a column?
- From `audit_log` lines of type `submitted_form`, labelled with the reference code: `finished` (the sender's), and `update` with `complete` for every other status change (`pg_form_status_keep()`: Edit, the list, designer Publish, API, Workspace). A new door that changes `forms.complete` calls it.
- `pg_form_finish_given()`: given when a `finished` line exists or the first status change took a complete record back (it was sent in one go). A draft staff completed and took back was given nothing, so its sender's finish gives.
- The fee alone is asked again of a record whose unpaid order was ended when its account left it (line `fee_order_ended`, `core/record-leaves-its-account-whole.md`).
- A record taken back before the lines were kept: its `form_submited` bell row, or a contact with its reference code as member number.
- The `finished` line is written first; without it nothing is given.

## Where is the day of the first save?
- In the `finished` line (Audit Trail) and as "First Saved" on Edit Submitted Form's Summary, as long as the audit trail keeps its lines.

## What of the first sending's session?
- Runs at the finish: the browser tie and first touch of the visitor journey, the ad services' Lead, the address's limit a day (over it nothing is mailed or set up: `waf/form-limit-mail-held.md`), "filled in for somebody else", the quiz's pass rule.
- Refused: somebody who became a member since the save, with the sentence of the site form; the draft stays.
- Kept from the save: `?connect_to_contact=false` (line `saved_for_later`).
- Not run: an account of its own (the sender is signed in), the visit's "form submitted" mark and the page experiment's goal (they belong to the visit that drew the form).

Tests: `tests/form_finish_test.php`.
Related: docs/memory/designer/custom-form-quiz-gives.md, docs/memory/core/application-entry-paths.md, docs/memory/core/form-double-opt-in.md
