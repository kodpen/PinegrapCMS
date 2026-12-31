---
name: custom-form-fee-gives
description: What a form with a fee gives (membership, group, folder, key code, volunteer application), it gives when the payment is recorded: where it waits, to whom and how it is given once
module: form_gives, form_payments, form_finish
---

## When does a form with a fee give?
- What a form with a fee gives, it gives when the payment is recorded (architect, 2026-12-25). Until then the contact gets its answers and consent; a new account may be opened, holding nothing of the form.
- That is membership and its end date, start pages, contact group, registration and membership group, private folder, key code, volunteer application.
- A fee of 0 or a form without a fee gives at the send. A refund takes nothing away by itself.
- What the fee's product gives by its own settings is the order's part, not the form's.

## Where does it wait?
- In the record's own column `forms.gives_waiting` (TEXT, JSON; NULL while nothing waits), owner (2026-12-25). `pg_form_gives()` with `fee_owed` writes it; `pg_form_gives_keep()` is the one writer, `pg_form_gives_kept()` the one reader. No audit line carries it.
- It holds setting ids, days and flags as they stood at the send (quiz rule, offer's eligibility and the open volunteer programmes decided then: one paused since still gets the application) and the time of keeping; no name, address or answer.
- It is part of the record: in the personal data export, emptied on a record an erasure keeps, not shown by the API.
- A group, offer, folder or start page deleted since the send is left out; other changes do not matter.
- A record with nothing in it gives nothing when paid.

## How do staff see that the giving broke off?
- The column is emptied after the giving (for a known address sent signed out it keeps the account's part, see docs/memory/core/form-paid-link.md), so a paid record that still has it was not given. Staff read "The fee is paid, but the sender did not get what this form gives." in their copy and under "Access" until account and contact have the folder and membership (`pg_form_account_gift_missing()`).
- When the column could not be written at the send, only the Site Log tells it.

## What if the offer is off or over, or the folder left behind?
- Only that part is left out. A mark stays in the column (`offer_off`, `folder_left`), and staff read what was not given and why (`pg_form_account_not_given_line()`).
- The folder is not named: its name is the note's or conversation's (docs/memory/platform/left-folder-rights.md).

## How is it given, and once?
- `pg_form_gives_paid()`, called only by `pg_form_payment_mark_paid()` behind the UPDATE that sets `forms.paid_at` from 0, before `form.paid` and the e-mails. A second message or press finds no row to mark.
- Group, key code and volunteer application of a known address sent signed out are given; its membership and folder wait for the link.
- To the account and the contact the record holds (`forms.user_id`, `forms.contact_id`), never to who is signed in. Days count from the payment's day; the key code is made then.
- A record sent before its contact number was today's holder's (`core/contact-number-since.md`) writes and makes no contact; the account gets its folder, the key code is made.
- A contact that is a member already keeps its number and a later or open end (`pg_form_membership_after_payment()`).
- Double opt-in: the link is mailed at the payment, so the group waits for both.
- Marketing e-mail refused between the send and the payment stays refused.

## And an offer for new contacts?
- A contact only unpaid submissions of the form made does not count as known (`pg_cf_quiz_address_known()`); of several such submissions paid later, one brings a key code.

## What of a draft staff complete?
- Its fee order is unpaid; the payment gives to the sender of the draft (`pg_form_finish_staff_keep()`). A draft staff typed in gives nothing, as Add Submitted Form: `forms.user_id` is the typist's (`pg_form_finish_typed_by_staff()`).

Tests: `tests/form_gives_paid_test.php`.
Related: docs/memory/designer/custom-form-payment.md, docs/memory/designer/custom-form-finished-later.md, docs/memory/core/form-account-told-by-mail.md
