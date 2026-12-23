---
name: edit-page-type-opened-earlier
description: Edit Page and the Page Type pane, opened earlier: a type a colleague set is kept with its settings, and so is each untouched setting, list or card of the same type (#18013, #18120)
---

## What was the symptom?
- One person made a page a Custom Form and saved its settings. Another, whose form was opened before that, saved a new title: the old type came back and the form's settings were deleted (issue #18013).

## What does the save do now?
- The type goes together with its settings. Untouched on the screen but another one now (`pg_page_form_type_moved()`): the page keeps its type, layout type and settings, and nothing posted for the old type is written or checked, also not a setting typed on the old form. No message says so.
- A type chosen on the screen is written as posted.
- Same type: `pg_page_form_type_stored_fields()` names each column of the type's table as its field (`<type>_<column>`) with the value the form draws, so an untouched setting keeps what is stored now. Only columns this user's form posts: hook code never reaches a role that may not see it.
- "Waits for a reply" is compared as it is drawn (the rule's answer until somebody chooses).

## And what a type keeps beside its own table?
- The calendars of a calendar page, the form list views of a directory, a form's "WhatsApp Message to Submitter" and "Support Request": each is one setting of several fields. `pg_page_form_type_groups()` names its fields as the form draws them now; the form carries them as JSON in `<group>_was` (`calendar_view_calendar_was`, `wa_form_card_was`), and `pg_page_form_keep_groups()` sets an untouched group to what is stored now.
- Ticked boxes are compared as a set; a directory's ticked list view with its name and subject field.
- One field changed on the screen: the whole list or card is written as posted, over what a colleague changed in it. A form without the `_was` field saves as before.
- A list choice that is gone (a deleted form field, a mailbox no longer offered) is drawn as not chosen, so `_was` carries it empty (`pg_whatsapp_form_drawn_fields()`, `pg_support_form_drawn_fields()`).
- A new list or card outside the type's table: add it to `pg_page_form_type_groups()`; a list's group is the name of its boxes without `_<id>`.

## And the designer's Page Type pane?
- The same `_was` fields and the same two functions (`pg_page_type_pane_request()`); a changed type is refused (409).
- After a save the pane draws its fields again (`_sdPageTypeLoad(true)`): with the old `_was` values, setting a field back to its first value would read as untouched.

## Where are the tests?
- `tests/page_form_opened_earlier_test.php`.

Related: docs/memory/ui/edit-page-opened-earlier.md, docs/memory/ui/page-form-refused-save.md, docs/memory/designer/form-awaits-reply-switch.md
