---
name: custom-form-choice-mail
description: "Send the answer by choice" in the designer's Custom Form Settings: an address for each choice of a form field, where it is kept, how it follows a renamed choice, what a save sends
module: custom_form
---

## What is it?
- A part of Custom Form Settings under "Notification email" (`partHtml()` of `assets/js/pg_choice_mail.js`, `window.PGChoiceMail`, in the designer's bundle before the core), drawn while the page's own form has a field with choices. Each field folds its choices; each choice has a box for one address or several with commas. The decision: `workflow/decisions-made-product-329.md`.
- Whoever picks a choice, the answer goes to its addresses too, each address once; the notification address goes on as before (`custom_form.php`, `mail.php`).
- Without a notification address they are written to as well: a save keeps `administrator_email` on while a choice of the form has an address (`pg_cf_write_form_settings()`; they got nothing), and "This form notifies nobody" is not said (`any()`).
- A widget showing another page's form lists that form's addresses to read, with the page's name. Edit Field shows the address of each choice and changes nothing.

## Where are the addresses kept?
- In `form_field_options.email_address`, with the page's form. None is in the tree, a design export or a template (`pg_dtc_tokenize_form()` drops `choice_mail`). The editor gets them where it gets the notification address (`pg_cf_load_page_form_settings()`, key `choice_mail`).

## How does an address follow its choice?
- The editor holds it by the choice's element: `p.choiceMail.at['<widget>:<_id>']` says what the choice was when read, `formSettings.choice_mail_to` what was typed since. `saveState()` reads them before the first change (`bindAll()`).
- The Options panel leaves a choice its element's `_id` (`cid` in `_sdReadChoices()`, `_sdWriteChoices()`): for check boxes the boxes stay and take the ids of the choices they now hold. So a rename, a removal and undo carry the right address. The bulk editor matches by `same()`, the twin of `pg_cf_same_choices()`.
- A choice moved by cut and paste is found by its text; a duplicated field or a new choice starts without an address.

## What does a save send?
- For every choice: `field`, `value`, `label`, `from` (its value and label when read, null for a new one), `was` and `mail` (`send()`). `pg_cf_choice_mail_apply()` hands them to the writer once a page and save.
- `pg_cf_choice_mail_merged()` takes out what the editor took out and adds what it added to what is stored now: an address changed elsewhere meanwhile stays beside the new one, never overwritten by the older.
- What is typed or renamed while a save runs belongs to the next save (`p.choiceMail.sent`).

## Which addresses are refused?
- The field screen's check (`validate_email_address()`), and more characters for one choice than the column holds (`pg_cf_choice_lengths()`: 255). The box says so and the stored list stays; the server refuses the same with a warning. The classic field screen refuses the save (`pg_field_form_long_choice()`: 255 for the addresses, 1,000 for the label and the value); it stored the list cut in the middle of an address.

## Left out
- A choice's upload folder and pick list target: kept (`custom-form-choice-settings.md`), not settable in the designer.

Tests: `tests/designer_choice_mail_test.php`, `tests/custom_form_choice_settings_test.php`, `tests/form_widget_mail_settings_test.php`.

Related: docs/memory/designer/custom-form-settings-shortcut.md, docs/memory/designer/custom-form-choice-settings.md
