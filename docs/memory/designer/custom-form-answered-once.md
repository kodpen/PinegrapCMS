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

- The form's own page as the page counts as nothing to show. A form that stands on the page it leads to draws nothing there, so the page never leads to itself.
- The editor's save writes a Message without a text and a page that is gone back to `custom_form`; the settings are read the same way, so an older designer form shows "Custom Form".

## Which records count as sent?
- Only `forms.complete = 1` of that page with the visitor's own `user_id` (`pg_cf_answers_where()`). A staff edit writes `last_modified_user_id`, never `user_id`, and adds no record.
- A record whose fee was never paid (`forms.paid_at` 0) does not count, also once its order is cancelled: the visitor can send the form again and pay (#19635, PR #19706). A fee paid and refunded goes on counting.
- A draft saved for later (`complete = 0`) is no answer for the message, for a designed form or for the post. The one exception is the classic page with Page chosen: a draft leads to that page too, as it always did, because running sites continue a draft from a form item view there.

## Who still sees the form?
- Someone who comes from the panel (`?from=control_panel`), the page in edit mode, the editor's canvas and Preview.
- The post lets a second record of the same person through only with edit access to the form's folder and the panel's mark; the mark alone is not enough.

## What happens to a second post?
- `custom_form.php` stores nothing and leads the visitor to the page chosen, or back to the form's own address, where the message stands in place of the form. The same drawing sent twice still ends on its confirmation (`form_sent_once.php`), before this rule.
- Before, neither the designed form nor the post read the setting: a designed form was drawn again and a second record was stored.

## Where is it set on a designed form?
- Custom Form Settings, under "Message after submission". `return_page_id` may hold an unsaved tab (`tab:<key>`), which the save turns into an id, and it travels with design templates and a site migration as the other page ids do.
- Test: `tests/custom_form_answered_test.php`.

Related: docs/memory/designer/custom-form-overview.md, docs/memory/designer/custom-form-render.md
