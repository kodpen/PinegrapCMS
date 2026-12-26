---
name: form-welcome-mail-at-confirmation
description: What a press on the double opt-in link mails: the commercial "joined a contact group" mail of the account or membership, and the form's own commercial "custom form submitted" mail
module: form_join_mail, form_submitted_mail, form_subscription, mail
---

## When does the welcome mail of an account or a membership go?
- `pg_form_join_mail_make_up()` (`includes/fn/form_join_mail.php`), at the press that switches the e-mail on: the contact joined the registration or membership group at the send, still at 0, so the commercial "joined a contact group" mail is made then. One mail a press: the list's own, else the registration group's, else the membership group's. The join is not announced again.

## How is "this form gave it" known?
- A form of the contact with double opt-in, sent or paid within the link's 7 days (and of the link's group, when it has one): with auto-registration, its account is not older than the send; with a membership, the contact's member id is the form's reference code.
- The contact must still be in the group. A mail made before for the same group is not made again, nor one for an address the group already mails (`pg_contact_group_joins_once()`).
- `create_auto_email_campaigns()` takes `purpose`: `commercial` here, as a transactional profile was heard at the send.

## Which submissions bring their form's commercial mail at the press?
- `pg_form_submitted_mail_due()` (`includes/fn/form_submitted_mail.php`, pure): the contact's complete submissions of a form with double opt-in and the link's group, sent within `pg_fs_ttl()`, not held. A `g=0` link: the form whose quiz was not passed and whose e-mail question got a yes.
- None for: a no to the form's question, a group opted out of, a record staff typed in or asked the confirmation for later, a record whose fee is owed (its campaigns start at the payment). A paid record counts from its payment.
- Never twice: judged by a campaign of that profile to that address since the submission (`pg_form_submitted_mail_made()`), under a `GET_LOCK`. An opt-in that was on at the send had its mail then. Two submissions of one form before one press bring one mail.
- It runs after the answer (`pg_form_submitted_mail_later()`): a mail that fails is logged and the press keeps its page. The list's welcome mail goes as well, as with single opt-in.

## Tests?
- `tests/form_join_mail_test.php` (SQLite), `tests/form_submitted_mail_test.php`.

Related: docs/memory/core/double-opt-in-yes-at-confirmation.md, docs/memory/core/form-double-opt-in.md
