---
name: translation-plain-text-mails
description: Plain-text e-mails in the site translation (#19172): a form sender's copy, an order receipt's subject, header, footer; how field names and lines survive; mails left in the site's language
module: form_mails, order_completion, custom_form
---

## Which plain-text e-mails are translated?
- The sender's copy of a custom form (`submitter_email_body`), also of a form an order line creates. Offered under Forms while that e-mail is on and plain text (`pg_tr_form_mail_body_segments()`).
- An order receipt's subject and, for a plain-text receipt, its Header and Footer (`pg_tr_receipt_segments()`). They are texts of the checkout page (owner type `page`), read from the settings row that answers for it (`pg_order_checkout_page_row()`); a page without a visual design is not read.
- Before, only the form's subject was offered; the body went out in the site's language, and the receipt's texts were drawn with `pg_tr_text()` but never offered.

## How is a body stored and drawn?
- Whole, as one `text` string (`pg_tr_plain_segments()`), never cut as HTML, and drawn with `pg_tr_text()` on the stored text before any field is filled in. A changed body is another string: pending again, sent as written until it is translated.
- A body left empty is written from the fields' labels, in the sender's language (`pg_cf_email_body_or_default()`).

## What keeps a field name whole?
- `pg_tr_token_patterns()` (`engines.php`): `^^any name^^` with its format, `{var:1}`, and in a text with a field in a block the marks `[[`, `]]`, `||`. `pg_tr_result_check()` refuses a translation that changed or lost one (`placeholders`). Names with a space or a letter outside a-z were not protected before.
- Lines: a plain text is split at its line breaks for the engines that take runs; Google gets them as `<br class="pg-line">`, since it is sent HTML, where a line break is a space.

## Which plain-text mails are not translated?
- The administrator's e-mail of a form: the site's language on purpose (`pg_staff_lang()`).
- The form e-mails sent when staff or an application completes a record (`pg_send_custom_form_notifications()`) and the record names no contact: subject and body as written. With a contact they are drawn in that person's language (`pg_outside_mail_lang()`).
- A product's plain-text gift card e-mail (`gift_card_email_subject`, `gift_card_email_body`): neither is offered nor drawn, its HTML page is. Open.
- Reminders, memberships and the other mails the software words itself go through `lang()`.

Tests: `tests/translate_plain_text_mails_test.php`.

Related: docs/memory/designer/custom-form-mails.md, docs/memory/core/content-translation-overview.md, docs/memory/core/content-translation-result-check.md
