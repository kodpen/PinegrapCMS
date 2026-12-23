---
name: page-form-refused-switches
description: After a refused save of Create or Edit Page the switches kept outside the type's table come back as set: Waits for a reply, WhatsApp, calendars, form list views, old address (#18006)
---

## What was the symptom?
- "Waits for a reply", "WhatsApp Message to Submitter" with its lists, the calendars of a calendar page and the form list views of a directory went back to their stored value after a refused save. Whoever corrected the name and saved again stored the old settings without noticing (issue #18006).

## How are they drawn now?
- `pg_page_form_redraw_type_properties()` hands the stored post to `pg_page_form_redraw_post()`, which `pg_page_form_type_fields()` reads as `$posted`.
- `pg_page_form_redraw_box($posted, $field, $stored, $shown)`: as posted when the field `$shown`, posted whenever the form drew the box, is there (`type` by default, the hidden `custom_form_awaits_reply_shown` for "Waits for a reply"); else as stored. An unticked box is not posted.
- `pg_page_form_redraw_directory_links()`: the ticked form list views with their name and subject field.
- `pg_whatsapp_form_redraw_choice()`: the WhatsApp card, with the values of the chosen template.
- "Support Request" has its own holder (`pg_support_form_redraw()`).
- "Send visitors of the old address here" (Edit Page) comes back off when it was switched off.

## A new switch outside the type's table?
- Draw it through `pg_page_form_redraw_box()`; one whose column `pg_page_form_type_properties_from_post()` returns needs nothing.

## Where are the tests?
- `tests/page_form_redraw_test.php`, `tests/whatsapp_forms_test.php`.

Related: docs/memory/ui/page-form-refused-save.md, docs/memory/platform/whatsapp-form-messages.md, docs/memory/workspace/support-form-request.md, docs/memory/designer/form-awaits-reply-switch.md
