---
name: content-translation-form-settings
description: Which settings of a custom form page are translated (title, button label, confirmation, "answered already" message, sender e-mail) and how an Edit Page save sends them
module: translate
---

## Which settings of a form are translated?
- `pg_tr_form_owner_segments()` (`includes/translate/content.php`, owner type `form`): the title, "Submit Button Label", the confirmation message, the message a member reads who answered the form already (`custom_form_pages.return_message`), the sender's e-mail subject and its plain-text body, then the fields.
- The e-mail to the staff is not among them: the staff read the site's language.

## What was wrong before?
- The button's label and the "answered already" message were never collected. The page would have drawn their translation, so a form in German had German questions over a "Gönder" button.
- Edit Page wrote the form's settings and opened no "Translate on save" job (now it does, by `pg_tr_owner_auto_saved()`): a changed title or message stayed in the source language until a scan or the save of a field.

## What is still left out?
- The button labels of the other classic page types that have one (`submit_button_label` of the billing, shipping, affiliate sign-up and "Email a Friend" pages) are not collected.

## Tests?
- `tests/form_page_texts_translated_test.php`.

Related: docs/memory/core/content-translation-owner-save-jobs.md, docs/memory/core/content-translation-uses.md
