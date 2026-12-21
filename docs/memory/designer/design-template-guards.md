---
name: design-template-guards
description: The guards a design template is made under (owner, 2026-12-19): likeness test, widget map and its test, brief, loop text test, sample picture rule, the architect's look
---

## Why are there guards?
- Owner (2026-12-19, `workflow/decisions-made-product-264.md`): template work opens again only if two faults are kept out. Agents made templates by looking at another one, so they came out as copies; a template's content was not blended with the system widgets, a needed one not placed where it belongs.
- The rule against look-alikes (2026-11-07, `design-template-own-look.md`) was words only. The guards are tests and a brief. They were plan `template-guards` (TG1 to TG9, closed 2026-12-20).

## Which guards are there?
- The likeness test between templates, the home alone, the signature pages alone and both together: `design-template-likeness.md` (#16978, #17006, #17030).
- The widget map, which system widget carries which feature on which page, and its test: `design-template-widget-map.md`, `design-template-widget-map-test.md`, the census `design-template-widget-census.md` (#16971, #16999).
- The brief the architect writes before a template's worker starts, and the file skeleton: `design-template-brief.md`, `design-template-skeleton.md` (#16972).
- The loop text test, a sample sentence left unbound inside a listing: `design-template-loop-text.md` (#17128).
- The rule against a sentence that says what a sample picture shows: `design-template-sample-pictures.md`. No test; the architect's look checks it.
- A test that found shipped templates at fault started with the list of them, and the list may only shrink.

## What do the tests not see?
- The likeness test reads structure (which blocks, in which order), not the look: two homes of different blocks that look the same pass it.
- A page's layout at a width, a wording, a state (the shop off, signed in). The trial showed it: `design-template-bikeshop-trial.md`.
- So the architect opens each template after it lands (`workflow/architect-looks-at-landed-screen.md`); what differs goes into `bug` issues.

## How is template work given out now?
- Owner (2026-12-20, `workflow/decisions-made-product-265.md`): open since TG8 (#17128) and Bike Shop's fixes (#17118) landed on 2026-12-20. Who gives it out and how many at a time: `workflow/coordinator-no-plans.md`.
- The second round (`plans/template-second-round-steps.md` and `-steps-2.md`, TS2 to TS15 and TF2 to TF15) runs side by side since 2026-12-21, a TF step after its TS step. A template on the widget map test's list gets its hand-drawn cards turned into the listing in its TF step; a pair on the likeness list leaves it by a step of one of the two.
- A new template is started only with a brief of the architect's.

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-template-bikeshop-trial.md, docs/memory/workflow/decisions-made-product-264.md, docs/memory/workflow/decisions-made-product-265.md
