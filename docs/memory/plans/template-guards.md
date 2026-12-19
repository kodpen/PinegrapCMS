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
- TG1 (M) `free`: the likeness test. A pure function reads a template's home and signature pages as the ordered run of its sections (block type, or class family where it is no block) and its sentences with the site's name taken out.
  - Two templates are alike when they share more than a set share of three-section runs or of sentences. `tests/design_template_likeness_test.php` compares every pair and names the pair and what they share. A template names its signature pages in a key the step adds to the file format.

- TG2 (M) `free`: the widget map, a census first. For each word of `features` (`designer/design-template-refresh-rules.md`) and each standard page (`designer/design-templates-standard-pages.md`): the system widget that carries it, the page kind, its place on the page, and how it takes the template's look (the widget's own parts, never a copy beside it). Written as `designer/design-template-widget-map.md`; the architect reads it before TG3.

- TG3 (M) after TG2: `tests/design_template_widget_map_test.php`. A template whose `features` names a feature has the map's widget on a page of that kind; a hand-built stand-in for a widget (product cards or an event list drawn as plain blocks) is refused.

- TG4 (S), by the architect, beside TG1: `designer/design-template-brief.md` (first screen, the sections' order, signature pages, type, motion, what it is unlike) and `designer/design-template-skeleton.md` (the file layout, naming no template). The "layout models" line leaves Bike Shop's plan; its design file takes the brief's form.

- TG5 (M) after TG1, TG3 and TG4: the trial. Bike Shop's steps 9 and 10, one at a time; the worker opens no other template's folder. Step 10's PR passes both tests with Bike Shop on neither list, changing its home and signature pages where they fail.
  - The architect then opens the template on the local dev site in its palettes and looks and writes the owner what it sees; his word opens the rest or not.

## What comes after?
- If he opens the rest: the second round one group at a time, a new template only with a brief, the architect's look after each (`workflow/architect-looks-at-landed-screen.md`). This plan's close-out moves its rules to `designer/` and corrects `workflow/coordinator-no-plans.md`.

Related: docs/memory/workflow/decisions-made-product-264.md, docs/memory/designer/design-template-own-look.md, docs/memory/plans/design-template-bikeshop.md
