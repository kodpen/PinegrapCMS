---
name: page-cache-site-forms
description: The site form (custom form widget) on a page the page cache keeps: its token, drawn time and drawing's key are fetched at the first touch, a typed form keeps its key, one record after Back (PR #21804)
module: page_cache_forms
---

## How does a page with a site form come from the page cache?
- `_render_system_widget_custom_form()` marks its form `form:<page id>`. The copy holds no token, no `pg_form_issued` (drawn time) and no `pg_form_drawing` (the drawing's key); `form_values.php` gives them (`pg_form_values_given()`).
- Not marked: a form with a fee, the staff view. A form whose fields are not printed as `pg_cf_issued_field()` prints them keeps its token, so its page stays out; so does a page with more than ten kinds of form, the most one call asks for.
- The built-in CAPTCHA question is left out of the copy too: `page-cache-form-question.md`.
- A signed-in person's page carries no mark (`pg_form_values_mark()`), so it is the same letter for letter with the setting on and off.

## Which time counts for the bot check?
- The moment the values were given, never the copy's age. The script waits until 3 seconds have passed from the time the form carries.
- A form that fails its own check (`checkValidity()`) is not held: it says at once what is missing. A site form is `novalidate`, so the browser does not check it before the script sees the press.

## What does a form somebody types in keep?
- The drawing's key is written into an empty field only and then stays. The drawn time stays until the server would refuse it as old (a day, less 20 minutes). New values after ten minutes, Back or a tab shown again bring the token alone.
- A new key under a typed form would make a second record of a repeated send.

## Why is a form sent again after Back one record?
- Back draws the page afresh, as the session is personal by then. The script writes the key into `history.state.pgFormDrawing` at the form's place on the page, the shape `pg_cf_drawing_field()` reads.
- `pg_kept` is no answer in `pg_form_sent_once_key()`: the page drawn afresh does not have it.
- `pg_kept` is the form's last field. Behind the token it made Chromium take the drawn page for another form and restore nothing that was typed: it knows a form by its first named fields.

## What does a browser without scripts get?
- `custom_form.php` asks `pg_form_values_again_site()` before the token: the page drawn afresh with what was typed, "One more step: press the button again."; the line also names the file to choose again and the question to answer. Nothing is stored.
- The second press within 3 seconds is refused as too fast, as on any drawn form: a script that posts twice must not pass the check.

## How many pages does it add? (measured 2026-12-26, CAPTCHA off)
- Of 2,197 pages: 1,155 with the setting off, 1,656 with the site form, 2,101 with the cart form as well. The plan's trial said 2,103: it counted two pages whose form has a fee (Courses, Cafe), which are always drawn. 3 more site forms stand on calendars.
- The sitemap loses events that are over: measured on the next day the same sites gave 2,098 of 2,194.

Tests: `tests/page_cache_forms_test.php`, `tests/page_cache_forms_script_test.php`. Related: docs/memory/platform/page-cache-form-values.md, docs/memory/designer/custom-form-sent-once.md
