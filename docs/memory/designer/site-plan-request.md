---
name: site-plan-request
description: The plan of pages of the "Describe it" start (SB3): the designer/site_plan action, what it sends, the answer's pages and theme and their checks, the drafts it reports, the limits
module: site_plan
---

## Where is it?
- `designer/site_plan` (`includes/panel/designer.php`, designers only, in the page cache's read-only list) calls `pg_site_plan_request()` (`includes/fn/site_plan.php`). One `pg_ai_chat()` call; nothing is written on the server. Rules: `site-from-brief.md`; the brief: `describe-start.md`.

## What does it take and send?
- `brief` as an array or JSON, checked by `pg_site_plan_input()` with `pg_site_brief_check()`: a brief with a mistake is refused with its first field's words.
- Or `text` and `name` (the Assistant tab, `site-run-from-assistant.md`): `pg_site_brief_from_text()` makes the brief (the site's name, else the design's; the stored purpose's pages), checked the same; the answer's `plan.brief` is the brief asked with, `plan.run` the kit and capabilities ready for the run (`pg_site_plan_run()`).
- System rules: one page per page of the brief, in its order, none added; name, address, purpose, 3 to 8 sections in words, menu; the theme as the five questions' keys (looks, type feels, rooms listed); the shared writer rules; the JSON shape last. User: the brief as JSON. Temperature 0.5.

## How much room does the answer get?
- `max_tokens` is `pg_site_plan_room()` of the brief's pages: `PG_SITE_PLAN_ROOM_PAGE` (600) a page plus `PG_SITE_PLAN_ROOM_BASE` (1,500), never under `PG_SITE_PLAN_ROOM_LEAST` (4,000), at most `PG_SITE_PLAN_PAGES` counted: 1 page 4,000, 6 pages 5,100, 12 pages 8,700.
- Before (#12546) it was 4,000 for any brief: 12 pages could be cut at the limit and fail on every try.

## What comes back?
- `plan.pages`: `pg_site_plan_pages()`: name (40), address (a full URL gives its path; `pg_site_plan_address()`: a-z, 0-9, hyphens, Turkish letters folded, 60, `page` when empty), purpose (200), sections (160 each, at most 10), menu `main` / `footer` / `none` (unknown is `main`). A page without a name or a section is dropped; at most the brief's count of pages (never past 12).
- Which pages stay: the brief's names are kept first, matched once each by `pg_site_plan_name_key()` (address folding: case, Turkish letters, spaces), in the answer's order; a page the model added only fills room an asked page left (#16578).
- An answer's address that folds to nothing (the home page's `/`) is made from the name; a repeat gets `-2`, `-3` by `pg_site_plan_unique()`, its base cut to stay within 60.
- No page left: refused by `pg_site_plan_unread()`: "The plan of pages could not be made. Please try again.", or, when `pg_ai_chat()` says the answer was cut, "The answer was cut short: the plan came out too long for this many pages." with `hint` "Try again with fewer pages." drawn under it (`ai-answer-cut.md`).
- `plan.theme`: `pg_site_plan_theme()` through `pg_design_variables_answers()`; a brand or second colour written without its `#` is read (`pg_site_brief_colour()`); the brief's brand colour wins over the model's; unknown answers are `''` (skipped).
- `plan.kit`: the kit's parts and rows by rule (`site-plan-kit.md`); `plan.capabilities` (`site-plan-capabilities.md`).
- `drafts`: `cap`, `left` after this request, `run` = `pg_site_plan_cost()`: one draft a page (its describe) plus one a section (its texts); a page with no sections (added on the plan screen) counts `PG_SITE_PLAN_GUESS` = 6. The plan screen counts again as rows change and refuses a run larger than `left` (`site-plan-screen.md`).

## Which limits apply?
- Those of "Write with AI" and the Sketch tool (`sketch-ai.md`): `pg_ai_write_problem()` (answer `off: true`), `pg_ai_state()`, the request takes one daily draft, and the Sketch tool's pace of 20 a minute a person (same `waf_rate` bucket `sketch_ai`, as the run that follows uses those requests).

## What was not checked?
- Not run with a live Pinegrap AI; the pure parts (the room and the cut sentence too) and the wiring in `tests/site_plan_test.php`.
