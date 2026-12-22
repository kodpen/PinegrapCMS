---
name: edit-page-type-opened-earlier
description: Edit Page saved from a form opened earlier keeps the page type a colleague gave the page, with its settings; an untouched setting of the same type is kept; what is still posted (#18013)
---

## What was the symptom?
- One person made a page a Custom Form and saved its settings. Another, whose form was opened before that, saved a new title: the old type came back and the form's settings were deleted (issue #18013).

## What does the save do now?
- The type goes together with its settings. Untouched on the screen but another one now (`pg_page_form_type_moved()`): the page keeps its type, layout type and settings, and nothing posted for the old type is written or checked, also not a setting typed on the old form. No message says so.
- A type chosen on the screen is written as posted.
- Same type: `pg_page_form_type_stored_fields()` names each column of the type's table as its field (`<type>_<column>`) with the value the form draws, so an untouched setting keeps what is stored now. Only columns this user's form posts: hook code never reaches a role that may not see it.
- "Waits for a reply" is compared as it is drawn (the rule's answer until somebody chooses).

## What is still written as posted?
- What a type keeps beside its own table, while the type is the same: the calendars of a calendar page, the form list views of a directory, a form's "WhatsApp Message to Submitter" and "Support Request".
- The designer's Page Type pane posts no `_was` fields; it refuses a changed type (409).

## Where are the tests?
- `tests/page_form_opened_earlier_test.php`.

Related: docs/memory/ui/edit-page-opened-earlier.md, docs/memory/ui/page-form-refused-save.md, docs/memory/designer/form-awaits-reply-switch.md
