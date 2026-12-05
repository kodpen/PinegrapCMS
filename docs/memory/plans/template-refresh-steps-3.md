---
name: template-refresh-steps-3
description: Steps TF3 to TF7 of plan template-refresh: new palettes and looks, Publish onto a site that has pages, a template's several suggestions, what a deleted design leaves
---

## Where is the plan?
- `template-refresh.md`. Its holder, the architect, marks lines `free`. The owner's answers behind these steps: `workflow/decisions-made-product-156.md`, `decisions-made-product-157.md`.

## Which steps?
- TF3 (M, `free`) Palettes and looks as drawn: `designer/design-theme-new-palettes-drawing.md` holds every value.
  - `pg_design_palette_css()` takes an optional paper and accent and writes today's stylesheet byte for byte without them (`build_theme_palettes.php --check` stays clean for the 22).
  - The twelve palettes go into `pg_design_palettes()`, their files built by the tool; the looks `pill`, `layered`, `paper` with their `preview` rows.
  - The Theme pane and Choose a Template list the new palettes first. A custom palette's editor offers the two colours as optional fields.
  - Screen check: the Theme pane, and one template wearing three of the palettes and each new look, at 1440 and 390 px.

- TF4 (M, `free`) Publish onto a site that has pages; the Publish code of TF1 and TF2, so given out after both have landed.
  - When the site has a home page, or a page whose name the template brings too, the Publish dialog asks with two choices; a site with no such page is not asked.
  - "Make this the site's design": the template's home page becomes the site's home page, earlier pages of the same name go to the Recycle Bin, no "-2" name is made.
  - "Install beside it": as today. Nothing is deleted for good.

- TF5 (M, `free`) A template suggests several: top-level `palettes` (up to three) and `looks` (up to two) beside today's `look` and `palette`; the first pair is worn at Publish, the others stand first in the Theme pane under "Suggested for this template". A test over all templates refuses an unknown key. After TF3 and TF4. Every template's lists: `designer/design-template-theme-suggestions.md`.

- TF6 (S, `free`) The lists of the templates still without them, copied from that table: after the TR steps.

- TF7 (M, `free`) What a deleted design leaves: deleting a design also sends to the Recycle Bin the folders left empty, the components and the menu items its template made.
  - Restoring the design brings them back with it. A part another design or page uses stays where it is.
  - How a template's parts are told from the operator's own is the step's to find from what Publish records; if that needs a column the step stops and asks (CLAUDE.md, Fixed rules 5).
