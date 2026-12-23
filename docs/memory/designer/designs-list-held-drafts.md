---
name: designs-list-held-drafts
description: "Put on the site" on the designs list leaves a draft that a release bundle, an experiment or a prototype link's approval holds, and its notice names what holds it (#18887)
module: designer
---

## Which drafts stay off the site?
- `pg_designer_design_set_draft()` (includes/fn/designer.php) asks `pg_experiment_variant_hold_message()` for each draft before `pg_page_draft_move()`: the variant of an open experiment and a draft waiting in an open, scheduled or partly published release bundle stay drafts, as in the page save, the bin, the API's delete and the scheduled publish.
- A draft waiting for a prototype link's approval is refused by `pg_page_draft_move()` itself (`prototype-approval-hold.md`).
- The design's other drafts go on the site. `held` counts every draft left, `reasons` has one sentence for each, in the words of the function that holds it.

## What does the notice say?
- `pg_designer_held_note()`: the first two reasons, then how many more drafts stay off the site. A design whose drafts are all held says only that, not "Nothing to publish.".
- The notice is a warning, not a success, when a draft was left (`held` in the answer of `designer/design_publish`, `assets/js/designer_home.js`).
- The question closes first (`afterClose`), and the ⋯ button's hint is hidden before the notice: the dialog gives the focus back to that button, and on a phone its hint covered the notice's text.

## What was the symptom?
- The page of a release bundle went on the site alone, under its own address, before its bundle was published; the bundle's page then read as already on the site.

Related: docs/memory/designer/prototype-approval-hold.md, docs/memory/designer/release-bundle-tables.md, docs/memory/designer/designer-home-screen.md
