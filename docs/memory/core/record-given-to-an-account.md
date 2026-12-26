---
name: record-given-to-an-account
description: A submitted form without an account is given to one by staff (Account card of Edit Submitted Form, give_to_user_id of the API): who may, what goes with it, what stays, the refusals
module: record_sender_give
---

## Why can staff give a record to an account?
- With "Do not say whether an address has an account" on, a guest's order joins the account of its address and the records its products make name none. Nobody could put that right: the screen only knew a sender leaving.
- Architect (2026-12-26): a record without an account shows "No account" on Edit Submitted Form with a way to give it to one account: a deliberate press, never a default, and nothing is sent to the account's owner.

## Who may, and to which account?
- Whoever manages the form's records, and only an enabled account they may open (`pg_can_open_user()`), checked again on the locked row at the write. A User-role forms manager opens no account: the card says that somebody else can give it.
- The choice searches as the users list does (`user_search_action.php`); no id is typed. The card posts a form of its own, so Save never gives a record.
- A record whose account was deleted counts as one without.

## What does the account get?
- What a record it sent has: `forms.user_id` is read by every reader each time (own lists, files, item views, one answer per member, export and erasure).
- The contact: the account's own, when the record has none or one with the account's proven address that is no account's (a guest order makes such a contact). Another person's stays.
- The support request made from the record, when its address is one the account has proven.
- It follows the record's public threads as a sender does (`pg_record_sender_follow()`).

## What stays as it was?
- The order and its customer, a fee order, earlier e-mails, the IP address, the points and the bookings. No webhook, bell or e-mail.

## When is it refused?
- `taken`: it has an account. One UPDATE decides, so of two people the second is refused and nothing is overwritten (sandbox, MariaDB, four requests at once, four rounds, 2026-12-26: one won each time).
- `waits`: a paid form keeps a membership or folder for the account of its address. The payer's link gives them with the record, and only while the record has no account (`form_paid_link.php`). Once staff gave them by hand, the record can be given.

## Where is it said?
- Site Log with who and which account; the audit trail line `given` on the record (the account's id, not its name); "Given to the Account" in the screen's Summary, read from that line.

## What do the other doors do?
- API and MCP: `give_to_user_id` of `forms.submission_update`, under `forms:write`; refused, nothing of the call is written. `sender_given` in the answer, `detail.sender` in a dry run.
- The assistant's change of a form, a flow, a bulk edit and an import do not give.

Tests: `tests/record_sender_give_test.php`.

Related: [[record-leaves-its-account-whole]], [[record-address-change-sender]], [[form-record-says-no-account]]
