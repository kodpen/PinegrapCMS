---
name: december-studio-walks-left-untried-hunt
description: The lines the Studio hunts of 12 to 25 December 2026 named and did not walk, run on a sandbox in a browser: how each came out, what was fixed, what is still untried
---

## What was fixed? (line of which file, then the fault)
- `my-library-hunt.md` (an inserted item with a shared part): its elements had no ids in the editor, so deleting one deleted all of them (`designer-node-ids.md`).
- `bug-hunt-sketch.md`: "Undo" of "Describe the page" took back a box added to another page and left the drawn one (`sketch-ai.md`).
- `form-kinds-steps-hunt.md` (Columns): a renamed answer left the rules waiting for the old word, so the follow-up question never came; a head typed in its cell showed one word and stored another (`custom-form-table.md`).
- `legacy-bootstrap-theme-hunt.md`: a shared slider, tab set or accordion placed twice drove the first copy (`shared-component-fresh-ids.md`).
- `custom-style-split-hunt.md`: an offcanvas "Below LG" was shown nowhere on a wide page (`offcanvas-below-a-width.md`).
- `designer-interactive-blocks-hunt.md`: a deleted tab pane left its button, which opened nothing.
- `form-steps-hunt.md`: the canvas showed one step more than the site (`custom-form-open-slots.md`).
- `display-conditions-hunt.md`: a condition with no compared value hid the element from everybody without a word (`widget-condition-panel.md`).

## What was run and is clean?
- `audience-conditions-hunt.md`: a shared component inside a widget's template, its member and guest conditions on the site.
- `form-kinds-steps-hunt.md`: "Try the form": a rule on a table question's row, the steps' Next and Back.
- `bug-hunt-sketch-drawing.md`: two tabs of one design. One page open in both is view only in the second; on two pages, a box added while the other tab drags is replaced at the drop, as written there, and Undo brings it back.

## What was only read?
- `assistant-replace-place-hunt.md`: `` $` `` and `$'` in the Assistant's regular expression are written as they stand, the Find and Replace window fills them; rare, left. The place by `parent` and `index` of several Studio-built parts may land one off.

## What is still untried, and why?
- Not reached, eight faults being the limit: two languages planned for two days and the calendar's drag (`content-planned-ahead-hunt.md`); the chart on a dark canvas, at 390 px and in a designed e-mail (`data-view-chart-open-hunt.md`); the State row for several elements (`designer-open-items-hunt.md`); `order-view-forms-hunt.md` on a sandbox; Options and How many rows (`form-kinds-steps-hunt.md`).
- Also not reached: kept page copies in `live-home-page-redesigned-hunt.md` and, with two languages, `magazine-for-subscribers-hunt.md`; the walks in `firm-that-hires-hunt.md`.
- `page-versions-hunt.md`: a component's id taken again after a restart happens on MySQL 5.7 alone; the sandbox runs MariaDB.
- Settled by a decision or their own file, not run: an experiment's bucket after its end, a field added after a revision, a template's publish.

Related: docs/memory/workflow/bug-hunt.md
