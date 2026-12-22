---
name: site-run-from-assistant
description: The Assistant tab's "Build the site from a description" (SA11): the box's text as the brief, the question first, new sketch frames only, the plan's kit and capabilities, the run's line
module: site_plan
---

## Who sees the row?
- The start's wide row "Build the site from a description" with "Describe it" at its right (board A): a designer's (`_sdAccess()` full) with Pinegrap AI writing (`_design.sketchAi`) and the part `siterun` (bridge `siteBuildOn()`). A content-level user never sees it. Under 300 px it is never folded under "More".

## What does a click do?
- The box's text is the description; an empty box says "Write in the box what the site is for: what you do and for whom. Then choose this row again." and focuses it.
- A design with pages (a saved page, or a tab with something on it: bridge `hasPages()`) asks first in the tab: "This adds pages to the design. Nothing is replaced." with "Build the site" filled and "Cancel".
- Then "Planning your pages…" and `designer/site_plan` with `text`, the design's name and id (`site-plan-request.md`): the brief is the site's name, the description, the stored purpose's pages, Friendly.
- The drafts counted are the plan's pages alone: the kit's and the capabilities' pages are not drawn and take none.
- A plan whose drafts (`drafts.run`) are more than `drafts.left` is refused before the run: "Making this site takes about {run} drafts and {left} are left today. Try again tomorrow."
- A refusal, a lost connection or a full sketch (50 pages) is a note in the tab with "Close"; the box keeps the text.

## What does the editor do with the plan?
- `_sdSiteBuild(plan, where)` opens the Prototype view, adds one empty sketch frame a plan page right of everything on the map (name, `details.address`, typed), and starts `siterun` with a host whose `pages()` are those new frames only: an older sketch page is never drawn into or paired.
- With the plan come its kit and capabilities, `plan.run` of the answer: `pg_site_plan_run()` gives them as the plan screen's `kitPlan()` and `capsPlan()` do. The run then adds sign-in, account, cart, checkout and what the description asks for (`site-run-capabilities.md`). Before (#17506) the tab left them out and only the plan's pages were made.
- What the design has already is not made twice: `site-run-held-pages.md`.
- No plan screen, so no legal question: the run makes no legal page and leaves none for later.
- The theme is not changed: the design keeps its own. Nothing is saved, as after the New design window's run.

## Where are the line and Stop?
- In the tab's `.sd-ai-site`, between the scope's line and the conversation, while the tab is in sight: the run's card with class `sd-sr-in` (in the flow, not fixed). Its words and buttons are the run's (`site-run.md`): Stop, "Go on", "Try again", "Got it", "Close".
- The run draws in the Prototype view, which covers both side columns: there, or with another tab or a closed column drawer (390 px), the line stands at the foot of the screen as the New design window's does. `host.where()` decides at each draw; `_sdProtoOpen()`, `_sdProtoClose()` and `_sdRcolShow()` call `siterun.place()` to move it at once.
- While a run goes the row does nothing more; a new start after the end takes the old line away. The box is emptied once the run starts.

## Tests and what was not checked?
- `tests/site_plan_test.php` (`test_site_plan_input_from_text`), `tests/site_run_test.php` (`test_site_run_from_the_tab`), `tests/designer_ai_site_build_test.php` (the wiring), `tests/site_held_test.php`.
- Sandbox (#15251) at 1440 and 390 px with the browser answering `site_plan` and `sketch_ai`: the row, the empty box's note, the question, planning, the line at the foot in the Prototype view and in the tab after "Design", the refusal with "Try again" / "Close". Not run against a live Pinegrap AI.

Related: docs/memory/designer/site-run.md, docs/memory/designer/site-run-held-pages.md, docs/memory/designer/site-plan-request.md, docs/memory/designer/designer-assistant-overview.md
