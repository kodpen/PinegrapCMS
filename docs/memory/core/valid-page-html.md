---
name: valid-page-html
description: Valid HTML of a page: mail links without an id, required as a bare attribute, no size or maxlength on a number field, ids in place of named anchors
---

## How is a protected mail link printed without a repeated id?
- `<script>software.output_email_link('…')</script>`, no id. Before (PR #24203) every one carried the id `software_email_link_script`, so a page with three addresses had it three times.
- `software.output_email_link()` (`frontend.src.js`) writes the link and takes its own script off the page (`document.currentScript`). A script left in the page runs again when jQuery draws that area from its HTML text (`.html($(x).html())`), and `document.write()` on a loaded page leaves it blank.
- jQuery runs a copy of an inserted script from the head, so `currentScript` is that copy (or null). The function then looks up the page's own script by its text, puts the link before it and removes that one. The copy is never removed: jQuery takes it away itself and fails when it is gone.
- A page drawn before (with the id) works with the new function, and `pg_tr_mail_links_open()` reads both forms. A new page with the old script file shows its addresses, but keeps its scripts: content copied as text then blanks the page (tried 2027-01-01). The file's `?v=` changes with it.

## How is `required` printed by the form class?
- As the bare attribute, for any value that is not empty (`'true'`, `'required'`, `true`); an empty value, `false` or `null` prints nothing.

## Which fields take `maxlength` and `size`?
- Text fields only (`liveform::takes_text_length()`): `output_field()` and `prepare()` leave them off number, date, time, range and color fields. A length written in a layout's own tag stays.
- `get_captcha_info()` still sets `maxlength` 2 for a layout whose answer box is a text field. The classic number box has `min="0" max="18"`.

## Which places to land at are ids?
- `software_comments`, `software_add_comment`, `software_watcher` and `software_allow_or_disallow_new_comments` of the classic comment block (`get_page_content.php`), as in the comments widget. A second thread on a page gets its own (`designer/comments-widget-two-forms.md`).
- Left as named anchors: `software_comment_<id>` beside each comment's `id="c-<id>"` (old links end at it), `theme_designer.php`, `interactive_page_feature` in the page form.

## Which doubled id comes from a layout?
- `captcha_submitted_answer`: the sample site's footer form (layout 472) writes it in its own HTML, so a page with a second form has it twice. A layout is the site's own and is not rewritten.

## Where is it tested?
`tests/mail_link_script_test.php`, `translate_mail_link_test.php`, `liveform_test.php`, `comment_form_own_ids_test.php`.
