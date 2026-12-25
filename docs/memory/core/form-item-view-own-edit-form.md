---
name: form-item-view-own-edit-form
description: An edit form written by hand on a form item view page counts as offering its fields; where it may stand, how it is told, and the Site Log line of a refused field
module: record_page_own_form
---

## Where may an edit form written by hand stand?
- In any text the page itself is drawn from: its designed body or style (desktop or mobile), its layout, a page, common, designer, dynamic, ad or login region, a shared component or widget, a designed pop-up, the style's or page's own scripts, a running experiment's variant.
- `pg_own_form_page_texts()` (`includes/fn/record_page_own_form.php`) puts those together in the order of `get_page_content.php` without running any code of the site. A new kind of region added there is added here too.

## Which form counts, and which of its fields?
- A `<form>` that posts to `edit_submitted_form.php` (its action, or a button's `formaction`), holds the hidden `form_item_view_page_id`, or has no address and is named by a script that names `edit_submitted_form.php`. Not one that names another page's number.
- Its controls named by a field's id: `name="12"`, `12[]`, `rows_12`; also those tied to it by `form="…"`.
- A script (or `on…` attribute) that names `edit_submitted_form.php` offers the ids written in it: `append('12', …)`, `{'12': …}`, `'12='`, a `<form>` it writes.
- A control in no such form offers nothing, wherever it stands; neither does `^^name^^` outside the layout, where it is printed as plain text.

## Which hand-written forms are not told?
- Fields sent by a linked `.js` file, names put together by code (`name="<?= $id ?>"`, a loop), markup a dynamic region includes or reads from elsewhere, controls in no form that a script gathers, a form on another page.
- What to do on a site: write the field's id in the form, or name the field in the page's layout (`^^name^^`).

## What does the Site Log say of a refused field?
- One line with the page and the fields' labels, never a value, when the sent answer differs from the stored one (`pg_submitted_form_sends_change()`, `pg_submitted_form_refused_line()`). A field sent back unchanged writes nothing, and the save goes on.
- A page and field is named once a day: `pg_form_refused_to_log()` keeps the day's `page:field` keys in the `form_refused_today` row of `config_text` (2,500 at most, started anew each day).

## What is the visitor told of a refused field?
- One sentence, "Some answers could not be changed.", with no field and no reason, on every save that refuses a changed answer, also when the log line was written before (`pg_form_refused_sentence()`).
- It is one of the save's warnings, and `get_page.php` puts it at the top of the next page when that page does not print it (another page of the site, the payment page): `pg_form_refused_said()`, after the page cache took its copy. Said once.
- A visitor's form without `send_to` leads back to the record's page, as the panel's list refuses a visitor.

## Are staff held by what the page offers?
- No: whoever may edit the form's records saves every field, also from the record page.

## Is a required rows field asked where the page does not offer it?
- No: `pg_coll_rows_screen_check()` leaves out the fields in `$not_offered`, as the other required fields are.

Tests: `tests/submitted_form_page_offers_test.php`; `tests/form_refused_answers_test.php`; `tests/design_template_edit_form_test.php` reads every shipped template, backup and the install baseline.

Related: docs/memory/core/form-item-view-offered-fields.md
