---
name: mail-single-sends
description: Single e-mails (order cancellation, gift card error, Sage error, chat notice, form notifications): queued with a source, and the subject each gets when none is filled in
module: mail
---

## Why is a single e-mail queued?
- Sent in the request, it makes the person wait on the mail server (a bulk cancel once per order) and a refused one is lost (#18247). So `'queue' => true` with a `source`, whose kind Communication › Sends filters by.
- `order:<id>`: the order's cancellation, "Gift card error" and "Recurring profile error" (Sage) to the store. `form:<id>`: a record's e-mails sent from the panel. `system`: "New site chat message" to the operator.
- None of these callers read the answer of `email()`: no notice, stamp or log line says the e-mail went. The site log line of the fault itself is written before it.

## Which stay direct?
Those whose sender reads the answer on the screen: `mail-single-server-down-hunt.md`.

## Which subject does an e-mail get when none was filled in? (#18478)
- A form's e-mails: the form's name, `pg_cf_form_mail_subject()`, on all three paths: the submit (`form_mails.php`), the order's forms (`order_completion.php`) and the panel's notifications (`pg_send_custom_form_notifications()`). The sender's copy in the language of the visit (`pg_tr_text()`), the staff's as the form is named.
- A product's e-mailed page without a title: `lang('Product Information')`, the customer's language.
- The store's and the operator's own notices: `pg_log_lang()`, the software language, whatever language the visitor reads.

Tests: `tests/mail_single_sends_test.php`, `tests/site_mails_as_read_hunt_test.php`.

Related: docs/memory/core/mail-refused-kept.md, docs/memory/core/site-mails-as-read-hunt.md
