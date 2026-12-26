---
name: form-welcome-mail-at-confirmation
description: The commercial "joined a contact group" mail of an account or a membership a form with double opt-in gave is made at the press on the confirmation link, one mail a press
module: form_join_mail, form_subscription, mail
---

## When does the welcome mail of an account or a membership go?
- `pg_form_join_mail_make_up()` (`includes/fn/form_join_mail.php`), at the press that switches the e-mail on: the contact joined the registration or membership group at the send, still at 0, so the commercial "joined a contact group" mail is made then. One mail a press: the list's own, else the registration group's, else the membership group's. The join is not announced again.
- A commercial "custom form submitted" profile makes no mail for such a form.

## How is "this form gave it" known?
- A form of the contact with double opt-in, sent or paid within the link's 7 days (and of the link's group, when it has one): with auto-registration, its account is not older than the send; with a membership, the contact's member id is the form's reference code.
- The contact must still be in the group. A mail made before for the same group is not made again, nor one for an address the group already mails (`pg_contact_group_joins_once()`).
- `create_auto_email_campaigns()` takes `purpose`: `commercial` here, as a transactional profile was heard at the send.

## Tests?
- `tests/form_join_mail_test.php` (SQLite).

Related: docs/memory/core/double-opt-in-yes-at-confirmation.md, docs/memory/core/form-double-opt-in.md
