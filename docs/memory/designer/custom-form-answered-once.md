---
name: custom-form-answered-once
description: "If User has already submitted form in the past, then show" (custom_form_pages.return_type) on the classic page, a designed form and the post: when it counts, drafts, staff, what the second post gets
---

## What does the setting do?
- Page Properties of a classic form and the Custom Form Settings of a designed one offer three choices: Custom Form, Message, Page (`custom_form_pages.return_type` = `custom_form` / `message` / `page`, with `return_message`, `return_page_id` and the classic page's alternative page for a contact group).
- A signed-in visitor who sent the form before gets the message or is taken to the page instead of the form. A visitor who is not signed in is never recognised.
- One pure function decides for the classic page, the designed form and `custom_form.php`: `pg_cf_answered_before()` (`includes/fn/custom_form.php`).

## When does it count?
- Only with something to show: Message with a text, Page with a page that is on the site and not in the Recycle Bin. Otherwise the form is drawn.
- Why: every form the designer created before this rule carries `message` with an empty text (`pg_cf_ensure_form_page()`), so the designed forms of a running site go on as they were. New designer forms are written with `custom_form`.

## Which records count as sent?
- Only `forms.complete = 1` of that page with the visitor's own `user_id`. A draft saved for later (`complete = 0`) is not an answer, and a staff edit writes `last_modified_user_id`, never `user_id`, and adds no record.

## Who still sees the form?
- Someone who comes from the panel (`?from=control_panel`), the page in edit mode and the editor's Preview.

## What happens to a second post?
- `custom_form.php` stores nothing and leads the visitor to the message or the page the draw shows. The same drawing sent twice still ends on its confirmation (`form_sent_once.php`), before this rule.
- Before, neither the designed form nor the post read the setting: a designed form was drawn again and a second record was stored.

Related: docs/memory/designer/custom-form-overview.md, docs/memory/designer/custom-form-render.md
