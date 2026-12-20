---
name: template-guards
description: Plan (owner 2026-12-19): guards before design template work opens again; the tests, the brief and the Bike Shop trial are done, TG8 (unbound sample text inside a listing) is the last step
priority: 6
---

## What is it for?
- Owner (2026-12-19, `workflow/decisions-made-product-264.md`): template work opens again only if two faults are kept out. Agents made templates by looking at another one, so they came out as copies; a template's content was not blended with the system widgets, a needed one not placed where it belongs.
- The rule against look-alikes (2026-11-07, `designer/design-template-own-look.md`) was words only. Here the rules become tests and a brief.

## What template work is there to open?
- Bike Shop (`designer/design-template-bikeshop.md`), the only new template in the plans: made as the trial.
- The second round, TS2 to TS15 and TF2 to TF15 (`plans/template-second-round-steps.md`).

## What holds for every step?
- The pause stands (`workflow/coordinator-no-plans.md`): a TG step is an ordinary plan step, not a template step. No schema.
- A test that finds today's templates at fault starts with the list of them, and the list may only shrink.
- The file format: `designer/design-templates-file-format.md`.

## Which steps are there? (claim as `[plan:template-guards] TG1 — …`)
- TG1 (done, #16978): the likeness test, `designer/design-template-likeness.md`.
- TG2 (done, #16971): the widget map, `designer/design-template-widget-map.md`, and the census `designer/design-template-widget-census.md`.
- TG3 (done, #16999): the widget map test, `designer/design-template-widget-map-test.md`.
- TG4 (done, #16972): `designer/design-template-brief.md` and `designer/design-template-skeleton.md`.
- TG6 (done, #17006) and TG7 (done, #17030): `signature_pages` in every shipped template; the likeness test measures the home alone, the signature pages alone and both together.
- TG5 (done, #17038, #17063): the trial; what the architect saw: `designer/design-template-bikeshop-trial.md`. Owner (2026-12-20, `workflow/decisions-made-product-265.md`): the rest opens after two more guards, TG8 and TG9.

- TG8 (M) `free`: `tests/design_template_loop_text_test.php`, over every template's widget trees. Inside a listing's loop a paragraph, heading, link or span whose own text has six words or more and no `_bindings` text is refused: its sample is printed for every row. Short labels ("Distance", "Add to cart") pass.
  - It starts with the list of templates and nodes it finds, and the list may only shrink; Bike Shop is on it only until #17102 lands. Memory: a file in `designer/`.
  - The worker may move the word count if labels fail or sentences pass, and says in the PR which it chose and why.
- TG9 (done): the rule against a sentence that says what a sample picture shows, `designer/design-template-sample-pictures.md`, and its line in the brief.
- Bike Shop's faults are `bug` issues #17102 and #17103, not steps of this plan.

## What comes after?
- The likeness test reads structure (which blocks, in which order), not the look: two homes of different blocks that look the same pass it. The architect's look after each template covers that.
- Once TG8 and Bike Shop's two issues have landed: the second round one group at a time, a new template only with a brief, the architect's look after each (`workflow/architect-looks-at-landed-screen.md`). The architect says in the agent channel when it opens. A template on the widget map test's list gets its hand-drawn cards turned into the listing in its TF step; a pair on the likeness list leaves it by a step of one of the two.
- Close-out, by the architect when TG8 has landed: the rules are in `designer/`; `workflow/coordinator-no-plans.md` and CLAUDE.md's Working mode 6 are corrected; this file is deleted.

Related: docs/memory/workflow/decisions-made-product-264.md, docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-template-bikeshop.md
