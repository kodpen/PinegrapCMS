---
name: page-cache-form-values
description: How the page cache keeps a page with a marked form: setting page_cache_forms, mark data-pg-values, the script that fetches the token at the first touch, pg_kept, the way without scripts (PR #21718)
module: page_cache_forms
---

## How does a page with a form come from the page cache?
- Its renderer marks the form with `pg_form_values_mark('<kind>')`. `pg_page_cache_apply()` empties the marked forms' token (`pg_page_cache_forms_taken()`), adds the field `pg_kept` and the script, then counts the token as ever: one left anywhere keeps the page out, and a page kept out is sent as drawn.
- A form is touched only when it posts to a script of its kind in the software folder and holds one token field as `get_token_field()` prints it. Anything else stays, so the page stays out.
- `assets/js/pg_form_values.js` asks `form_values.php` when a form is first touched and fills every form of the page.

## Which setting?
- Owner (2026-12-26): on on every site whose page cache is on, old and new, so that a site gains without doing anything. Its switch is "Keep Pages with a Form" (Site Settings, Features, Speed), for a site whose own script reads the token out of a form.
- The `config_text` row `page_cache_forms`: no row is on, 0 is off, 1 is turned on again. No migration: a site that updates has no row. Turn it with `pg_page_cache_forms_save()`, which raises the generation; a row written by SQL leaves the old copies until their lifetime ends.
- Off (or the page cache off): no mark is printed, no page changes, and `form_values.php` answers 404.
- The kinds: `cart` (the token alone), its forms: `page-cache-cart-forms.md`; `form:<page id>`, the site form: `page-cache-site-forms.md`.
- A signed-in person's page gets no mark: it is never kept.

## What does the script do?
- It holds a press after the browser's own validation and before any other script (capture on window), then `requestSubmit()` with the same button. Past 0.4 s `pg_send_once.js` says it is being sent (event `pg-send-held`).
- Values are old after 10 minutes, after Back from the browser's history and when the tab is shown again. What a site form keeps then, and its 3 seconds: `page-cache-site-forms.md`.
- On a first visit it asks only once `page_view.php` has answered (`window.pgPageView`, 3 s at most): both start the session, and with two at once the answer that came last was the visit's session, the token the other's. The message was refused ("Something Went Wrong") and lost (#22443).
- A form with a button named `submit` keeps its own `submit()`: the property cannot be replaced, and trying stopped the script before Back and the shown tab were watched (#22443).
- A call that fails (10 s, 403, 429, 500) sends the form with an empty token: the way without scripts.

## What does a form's script do for a browser without scripts?
- Before `validate_token_field()`: `$again = pg_form_values_again($form, $back)`, and when it is not '' a `Location` to it. What was typed is kept (`pg_upgrade_keep_post()`: no password, no card) with "One more step: press the button again."
- A script with a page of its own (Add to Cart) asks `pg_form_values_kept_post($_POST, $_GET, $_SERVER)` alone and draws it with a fresh token and without `pg_kept`.
- Both act only on an empty token beside `pg_kept` from this host's own page. Every other post goes on to today's refusal.
- A browser that sent no cookie at all is sent to the page with `pg_again=1`, which no copy answers: without cookies the copy would come back, say nothing, and ask for ever.

## What changed in the gate?
- `pg_page_cache_personal_reasons()` keeps every reason; `pg_page_cache_personal()` still gives the first.
- A pending CAPTCHA question without `software.liveforms` is anonymous.

Tests: `tests/page_cache_forms_test.php`, `tests/page_cache_forms_script_test.php`. Related: docs/memory/platform/page-cache-form-values-address.md, docs/memory/platform/page-cache-gate.md
