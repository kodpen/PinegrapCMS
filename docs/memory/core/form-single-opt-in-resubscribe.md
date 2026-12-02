---
name: form-single-opt-in-resubscribe
description: A signed-in visitor who left a mailing list and signs up again through its single opt-in form is subscribed again: the group's opt_in row 1, consent_log granted, contacts.opt_in untouched
module: form_subscription
---

## What does a single opt-in form do for someone who left the list?
- Architect (2026-12-02), after the newsletter bug hunt #12917: a signed-in visitor who left the list on the e-mail preferences screen and signs up again through the list's own form is subscribed again.
- Conditions (`pg_fs_resubscribe()`, pure): the form's double opt-in switch is off, it names the group, the visitor is signed in and the contact is their own (not filled in for somebody else), and the contact's `opt_in` row for the group is 0.
- Writes (`pg_fs_resubscribe_write()`, called after the group loop of `custom_form.php`): the row set to 1 and a `consent_log` row `email` / `group:<id>` / `granted` / source `form`, through the helpers `pg_fs_confirm()` uses (`pg_fs_group_opt_in_writes()`, `pg_fs_granted_event()`).

## What does it leave alone?
- `contacts.opt_in` (the person's "all e-mail off") is never set: it is not asked there, as with the double opt-in confirmation.
- A bounce or complaint block stays: an unconfirmed form proves no mailbox (`pg_fs_confirm()` lifts it because the signed link does).
- A double opt-in form still holds the group until the link is pressed (`form-double-opt-in.md`). A form that does not name the list does not touch the row. A missing row or a row of 1 writes nothing. A visitor not signed in gets a new contact, which has no row.
- A failed write is logged with `error_log()` and stops nothing: the submission is stored already.

## What did it fix?
- Before, the contact joined the group again (or was in it already) but its row stayed 0, so no list mail came, while a visitor not signed in got a new contact and the mail.

## Tests?
- `tests/form_subscription_test.php`: `test_form_subscription_resubscribe_decision`, `test_form_subscription_group_opt_in_writes`, `test_form_subscription_granted_event`.

Related: docs/memory/core/form-double-opt-in.md, docs/memory/core/consent-log-writers.md, docs/memory/core/email-campaign-send-opt-out.md
