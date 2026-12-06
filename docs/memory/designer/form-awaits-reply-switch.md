---
name: form-awaits-reply-switch
description: The "Waits for a reply" switch of a form, in the designer's form settings and on the panel's custom form settings; shows the rule's answer until changed; not on a content form; what a save stores
module: form_reply
---

## Where is it?
- Panel: the page's custom form settings (`includes/forms/page_form.php`), inside the "Enable Form" row under its switch: `pg_page_form_awaits_reply_row()`, switch `custom_form_awaits_reply`, the line "Submissions count as not answered until someone replies." under it (`aria-describedby`). Drawn inside an existing row so it shows and hides with the custom form type, without a row of its own in `backend.src.js`.
- Designer: the form widget's settings, row "Replies" after "Message after submission", a `.sd-cf-sb` switch on `formSettings.awaits_reply` (`_cfAwaitsReplyOn()` in `style_designer.src.js`, twin of `pg_form_awaits_reply()`).

## What does it show?
- On when the form waits (`pg_form_awaits_reply()`, `custom-form-awaits-reply.md`): before a choice, the rule's answer, on with a text area field.
- Not drawn on a content form (the blog form, a collection) nor before the 11.0.312 column (`pg_cf_awaits_reply_ready()`). The designer draws it only while `pg_cf_load_page_form_settings()` sends `awaits_reply` not null (null before the column); it sends `content_form` 1 for the blog form and `collection` for a collection.

## What does a save store?
- Panel: `pg_page_form_awaits_reply_value()` through the pure `pg_form_awaits_reply_choice($stored, $on, $has_text_area)`: a form not chosen (2) saved with the switch where its fields put it stays 2 and keeps following its fields; any other state is a choice, 1 or 0. Written only when the hidden `custom_form_awaits_reply_shown` came with the post, so a content form keeps what it holds.
- Designer: the switch, once used, sets `formSettings.awaits_reply` to 1 or 0; `pg_cf_write_form_settings()` writes the key when it is in the settings.

## What stays for every form?
- The menu's unread count and the form's list; only the unanswered counts follow the setting (`ui/submitted-forms-answered-filter.md`).

Related: docs/memory/designer/custom-form-awaits-reply.md, docs/memory/workflow/decisions-made-product-160.md
