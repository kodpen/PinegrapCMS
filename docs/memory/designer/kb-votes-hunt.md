---
name: kb-votes-hunt
description: Bug hunts of "Was this helpful?" on a help article (#16101 2026-12-17, #16420 2026-12-18, #16458): what was fixed in the buttons' script, what read clean, what was left
module: kb_votes
---

## What did the hunts read?
- `includes/fn/kb_votes.php`, `kb_vote.php`, `assets/js/pg_kb_vote.js`, the bindings in `includes/fn/widgets.php`, the injection in `get_page_content.php`, the cookie's entry in `includes/fn/consent.php`, the counts on the record list (`kb-votes-helpful.md`).

## What did the first hunt fix (#16101)?
- A deleted record's answers stayed in `kb_votes`; the counts were missing on a list narrowed to a form name on several pages. Both are in `kb-votes-helpful.md` now.

## What did the second hunt fix (#16420)?
- Focus: the pressed button is hidden after the answer, so a keyboard or screen reader user dropped to the top of the page. The thank-you line (`tabindex="-1"`) takes the focus when a button had it; after a failed save the focus goes back to the button pressed.
- A record deleted, unpublished or taken off its collection after the page was opened answers 404 for good; the buttons came back with "Please try again later" forever. On 404 or 400 they stay hidden and the line says "This article no longer takes answers.".
- A link bound to a vote is drawn `role="button"` but did not answer Space; the script now presses it on Space (a real button gets its click from the browser).
- Test: `tests/kb_votes_js_test.php` runs the script in Node against a stand-in page.

## Why is the focus read before the buttons are disabled (#16458)?
- Chrome takes the focus off a `<button>` the moment it is disabled, so it fell to the body and the line never took it after 200, 404 or 500. `send()` now notes whether a vote button held the focus before disabling them; on the answer the line takes it when the focus is still on a button or on the body, never from an element the user moved to meanwhile. A link keeps the focus while disabled.
- The Node stand-in blurs a disabled `button` as Chrome does; tests cover the link and the moved-away case.

## What read clean?
- Endpoint order: method, header and values, cookie (409), rate limit, record complete and of a collection (404), store, cookie.
- Cookie: necessary in the cookie window, so refusing cookies leaves voting working; 100 ids at most (about 1.1 KB); read in the browser, so a cached page asks once.
- Language: the lines go through `lang()`, the software's language, by `core/software-text-in-site-languages.md`.
- A copied record starts with no answers; a moved record keeps them (counted by record id; `kb_votes.form_id` is read by nothing).
- List: counts escaped, one read per batch, written as numbers to an export; not sortable by design (`kb-votes-helpful.md`).
- No JavaScript: the buttons stay hidden, nothing dead shows. The line has no colour of its own, so light, dark and 390 px follow the design.

## What was left?
- The answer cannot be changed and a browser past 100 answered records may answer the oldest again: as designed (one row per answer, no IP).
- The record's own view access is not checked by `kb_vote.php` (the endpoint does not know the page), as `kb-votes-helpful.md` says.
- The Node test stands in for the page; #16458 was checked in Chromium on a sandbox.

Related: docs/memory/designer/kb-votes-helpful.md
