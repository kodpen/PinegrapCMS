---
name: form-single-opt-in-resubscribe
description: A signed-in visitor's sign-up through a single opt-in form: the group's opt_in row 1 again after leaving, contacts.opt_in switched on for a mailing list, consent_log
module: form_subscription
---

## What does a single opt-in form do for someone who left the list?
- Architect (2026-12-02), after the newsletter bug hunt #12917: a signed-in visitor who left the list on the e-mail preferences screen and signs up again through the list's own form is subscribed again.
- Conditions (`pg_fs_resubscribe()`, pure): the form's double opt-in switch is off, it names the group, the visitor is signed in and the contact is their own (not filled in for somebody else), the contact's `opt_in` row for the group is 0, and a form that asked the opt-in question got a yes (`pg_form_contact_part()`).
- Writes (`pg_fs_resubscribe_write()`, called by `pg_form_contact_part()` before the contact joins its groups, `form-join-after-yes.md`): the row set to 1 and a `consent_log` row `email` / `group:<id>` / `granted` / source `form`, through the helpers `pg_fs_confirm()` uses (`pg_fs_group_opt_in_writes()`, `pg_fs_granted_event()`).

## What happens to contacts.opt_in?
- Owner (2026-12-24): a sign-up to a list is consent (`workflow/decisions-made-product-330.md`, #19688). `pg_fs_sign_up_opts_in()` (pure, over `pg_email_preferences_answer()`): the group is a mailing list (e-mail subscription on), the contact is the signed-in visitor's own, and the form did not ask the opt-in question itself (that answer stands). First join and sign-up again alike.
- `pg_fs_opt_in_write()` writes 1 to that contact only when it was 0, with one `consent_log` row `email` / `marketing` / `granted` / source `form`. Other contacts of the address and the contact's other lists stay as they are.
- Before, the member joined the list, read a thank-you and was never mailed: a campaign asks for both.

## What does it leave alone?
- A bounce or complaint block stays: an unconfirmed form proves no mailbox (`pg_fs_confirm()` lifts it because the signed link does).
- A double opt-in form still holds the group until the link is pressed (`form-double-opt-in.md`). A form that does not name the list does not touch the row. A missing row or a row of 1 writes nothing. A visitor not signed in gets a new contact, which has no row.
- A failed write is logged with `error_log()` and stops nothing: the submission is stored already.

## What did it fix?
- Before, the contact joined the group again (or was in it already) but its row stayed 0, so no list mail came, while a visitor not signed in got a new contact and the mail.

## Tests?
- `tests/form_subscription_test.php`: `test_form_subscription_resubscribe_decision`, `test_form_subscription_group_opt_in_writes`, `test_form_subscription_granted_event`; `tests/email_preferences_list_tick_test.php`.

Related: docs/memory/core/form-join-after-yes.md, docs/memory/core/form-double-opt-in.md, docs/memory/core/consent-log-writers.md, docs/memory/core/email-campaign-send-opt-out.md
