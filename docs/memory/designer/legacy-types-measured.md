---
name: legacy-types-measured
description: Which page types the bulk move converts (none in 2026.11.0): the architect's rule, the list of measured kinds, what the dry run says, and the figures measured on the home-1 set
module: legacy_to_designer_plan
---

## Which page types does the run convert?
- None. Architect (2026-12-25): in this release the step converts a page of a type only where a measurement has shown the page unchanged, in a classic theme and in a design on Bootstrap alike. `pg_ltd_type_kinds_measured()` lists those kinds; it is empty.
- Every other page that would convert has the state `look` (`pg_ltd_type_target()`): it stays a System region, under "Stays code, drawn as on the site". The dry run gives the reason and the way by hand: "Convert to design elements" in the editor, where the designer sees the page before saving.
- Measured on the English starting site's home-1 set (148 pages, 2026-12-25, signed out, 1,440 px), with the starters let through: 71 pages converted, 53 looked different. Stock layout 34 pages, 24 different; own layout file 37 pages, 29 different.
- Pages with their own file that stayed the same (8): login, forgot password, my account profile, two order previews, two photo galleries, one order form; other galleries and order forms changed, so no kind is safe by its name.
- Lost, not only restyled: the three full-width shop pages drew no product (#21130), and a record page opened with no record answered 200 for 404 (the designed pages' rule, `visitors/item-view-bare-noindex.md`).
- Not measured: the Turkish starting site, a phone, a stock catalog page (the set has none). A kind goes on the list only after both sites and both widths.

## Why do the converted pages look different, and how many by each cause?
- Being measured on both starting sites, at 1,440 and 390 px.
- Regions (common, designer, page regions, menus and widgets) convert as before: `legacy-page-parts.md`.

Related: docs/memory/designer/legacy-types-step.md, docs/memory/designer/legacy-stock-types.md, docs/memory/designer/legacy-moved-look.md
