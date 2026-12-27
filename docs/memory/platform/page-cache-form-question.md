---
name: page-cache-form-question
description: The built-in CAPTCHA question on a page the page cache keeps: the copy has its place, the question comes at the first touch, when a new one is given, no layout shift, without scripts
module: page_cache_forms, auth
---

## How does a page with the CAPTCHA question come from the page cache?
- `get_captcha_fields()` draws the question as ever and notes how it was printed (`pg_captcha_questions()`). In a marked site form the gate puts its place there instead (`pg_captcha_place_html()`): the same block, "The question appears when you start filling in the form." as the label, an answer box that is not required yet, no key and no fake answer.
- The gate's `captcha` reason goes only when no question issued for the page is left in it (`pg_captcha_questions_gone()`). One that `get_captcha_fields()` did not draw counts as left, so its page stays out. A classic layout's: `page-cache-classic-pages.md`.
- Turnstile and hCaptcha hold nothing of a visitor: their box stays in the copy. Staff are asked nothing, and their pages are never kept.
- The server's check is unchanged (`validate_captcha_answer()`).

## When is a question given?
- `form_values.php` takes `captcha[form:12]`, the key of the question the form holds, '' for none. A new one is given only when that key is spent, pushed out by the twenty others a session keeps, of a session that ended, or has less than ten of its sixty minutes left. A question for each call would push the session's own older ones out.
- It comes in the page's language: the script's address carries `pg_lang`.

## What does the visitor notice?
- The question stands in its place at the first touch of the form; the first one is not announced. One that replaces another empties the box and says "The question has changed. Please answer the new one." (`role="status"`).
- A press without an answer puts the focus into the box, whose label is the question, and does not wait the form's 3 seconds.
- Nothing moves: the block keeps its height and a label above its box keeps its own, with the question at its foot. Measured 0 at 360 and 1,280 px with the answer 1.5 s late. Where a theme sets the box beside its label, the box alone follows the shorter text.
- Without scripts the label says that the question comes after the button; the page is drawn afresh with it and "One more step: answer the question and press the button again."

## How many pages does it keep?
- With the CAPTCHA on as many as with it off: 2,101 of 2,197 (2026-12-27), 631 places, no copy on disk with a question or a key. Setting off: 1,155.

Tests: `tests/page_cache_forms_test.php`, `tests/page_cache_forms_script_test.php`. Related: docs/memory/platform/page-cache-site-forms.md, docs/memory/waf/form-captcha-providers.md
