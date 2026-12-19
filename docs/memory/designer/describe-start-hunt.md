---
name: describe-start-hunt
description: Bug hunt of the "Describe it" start (2026-12-18): the brief, the plan request and the plan screen; what was fixed, what read clean, what was left
module: site_plan
---

## What was fixed?
- The answer's address `/` (a model's usual address for the home page) or one in another script folded to nothing and the page was made as `/page`: now the name gives it (`pg_site_plan_fold()`).
- A model that added pages the brief did not ask for kept them (up to 12), and the run's drafts grew: `pg_site_plan_pages($answer, $most, $asked)` keeps the brief's count, the asked pages first (#16578: an unasked page placed second had pushed out the last asked one).
- A repeated address of 60 characters became 62 with its `-2`: `pg_site_plan_unique()` and its twin `unique()` cut the base.
- The plan screen's row showed `/new-page` on two added rows (or two equal addresses) while "Make my site" made `new-page-2`: the line now shows the made address (`paintAddresses()`).
- A theme colour the model wrote without its `#` was skipped; now read as the brief's field reads it.
- At 390 px a 60-letter address with no hyphen ran past the row's edge: `.sd-sp-line > span` breaks it (`assets/css/designer_home.css`).

## What read clean?
- The brief's checks and their browser twin (lengths, duplicates, trim, colour, kind and tone fallback, first marked field); Turkish page names and the dotted capital I in addresses; quotes and marks in names (plain text, escaped on the screen).
- The disabled start without Pinegrap AI or with "Write with AI" off and its reason; the request's order: AI off, brief, AI state, pace, daily draft, then the call.
- A refused or slow call: the error's words, or "The connection was lost. Please try again." for an answer that is not JSON, stand in the foot and the brief stays; a cut answer's hint.
- Edit, reorder, remove, add, Back and the drafts line that disables "Make my site".

## What was left?
- Used-up daily drafts do not disable the start: "Plan my site" answers with the drafts-used message, as "Write with AI" does.
- A page name the site already has is handled by the editor's run and the sketch details, not here.
- `HAKKIMIZDA` and `Hakkımızda` in one brief count as two pages (the lower case of `I` is `i` on both sides).

Related: docs/memory/designer/describe-start.md, docs/memory/designer/site-plan-request.md, docs/memory/designer/site-plan-screen.md
