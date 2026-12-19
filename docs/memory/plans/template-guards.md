---
name: template-guards
description: Plan (owner 2026-12-19): guards before design template work opens again: a likeness test, the system widget map and its test, a brief per template, a trial on Bike Shop; TG1-TG5
priority: 6
---

## What is it for?
- Owner (2026-12-19, `workflow/decisions-made-product-264.md`): template work opens again only if two faults are kept out. Agents made templates by looking at another one, so they came out as copies; a template's content was not blended with the system widgets, a needed one not placed where it belongs.
- The rule against look-alikes is of 2026-11-07 (`designer/design-template-own-look.md`) and was words only; a plan sent its worker to another template for the file layout. Here the rules become tests and a brief.

## What template work is there to open?
- Bike Shop, steps 9 and 10 (`plans/design-template-bikeshop.md`): the only new template in the plans. It is the trial.
- The second round, TS2 to TS15 and TF2 to TF15 (`plans/template-second-round-steps.md`): the TF steps place widgets in every shipped template, so they wait for the widget map.
- The polishing round has finished (last #14266); the architect closes its two plan files out apart.

## What holds for every step?
- The pause stands (`workflow/coordinator-no-plans.md`): TG1 to TG4 are ordinary plan steps, not template steps. No schema.
- A test that finds today's templates at fault starts with the list of them, and the list may only shrink.
- The file format: `designer/design-templates-file-format.md`.

## Which steps are there? (claim as `[plan:template-guards] TG1 — …`)
- TG1 (M), in #16978: the likeness test, `tests/design_template_likeness_test.php`: every pair of templates by the runs of three sections and the sentences of their home and signature pages (the `signature_pages` key).

- TG2 (done, #16971): the widget map, `designer/design-template-widget-map.md`, its standard pages file and the census `designer/design-template-widget-census.md` (`tools/template_widget_census.php`).

- TG3 (M) `free`: `tests/design_template_widget_map_test.php`. A template whose `features` names a feature has the map's widget on a page of that kind. Refused outside a widget's tree: a catalog product's price written as text, or two or more catalog products' names as headings of sibling nodes. A price counts when its product's name stands on the same page. Starts with the 21 templates it finds: the census's 18, theatre, museum and photo.

- TG4 (done, #16972): `designer/design-template-brief.md` and `designer/design-template-skeleton.md`.

- TG6 (M) after TG1: `signature_pages` in every shipped template, from its `designer/design-template-<name>*.md` (the sector's own pages, never standard, account or request pages). The likeness list is taken again in this PR, the one time it may grow.

- TG5 (M) after TG3 and TG6: the trial. Bike Shop's steps 9 and 10, one at a time; the worker opens no other template's folder. Step 10's PR passes both tests with Bike Shop on neither list, changing its home and signature pages where they fail.
  - The architect then opens the template on the local dev site in its palettes and looks and writes the owner what it sees; his word opens the rest or not.

## What comes after?
- The likeness test reads structure (which blocks, in which order), not the look: two homes of different blocks that look the same pass it. The architect's look after each template covers that.
- If he opens the rest: the second round one group at a time, a new template only with a brief, the architect's look after each (`workflow/architect-looks-at-landed-screen.md`). A template on the widget map test's list gets its hand-drawn cards turned into the listing in its TF step; a pair on the likeness list leaves it by a step of one of the two.
- Close-out: the rules are in `designer/`; `workflow/coordinator-no-plans.md` is corrected.

Related: docs/memory/workflow/decisions-made-product-264.md, docs/memory/designer/design-template-own-look.md, docs/memory/plans/design-template-bikeshop.md
