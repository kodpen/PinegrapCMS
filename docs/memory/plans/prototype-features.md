---
name: prototype-features
description: Plan (owner 2026-11-29, message 15720): the Prototype view's features: device sizes, site map arrangement, page status, named flows, visitors, export, pages opened on a share link; PF1 to PF9
priority: 6
---

## What is asked?
- Owner (2026-11-29): the five to ten features that add the most value are researched and put into the drawings and the plans. Decided: `workflow/decisions-made-product-124.md`. The research: `designer/prototype-modern-research.md`.
- Drawn: `designer/prototype-modern-drawing.md`, sheet `features`, boards F1 to F9. Each feature's screen in words and its detail: `prototype-features-steps.md` (PF1, PF2), `-steps-2.md` (PF3, PF4), `-steps-3.md` (PF5, PF6), `-steps-4.md` (PF7, PF8), `-steps-5.md` (PF9).

## Which features, and why these?
- Device sizes while playing: the strongest demand the research found, and small.
- The site map arrangement with branches that fold: what every site map tool opens on; a client approves the structure from it.
- A page's status on its frame, with a filter: draft, live, changed, approved, comments, at one look.
- Flows with a name, a note a page and a link of their own: a customer is walked through "buying a product", not handed 37 pages.
- Visitors on the map: views a page and clicks a link, from the site's own counters. No design tool has these.
- The site map as a PDF and a CSV: the paper an agency takes to its customer.
- The pages opened on a share link: what a customer looked at, known before the call (owner, poll 271).
- Already in the screen (`designer/prototype-screen.md`): Share and Play in the bar, the legend and the states in place of a tour; arrows only for the selected page stay.

## What must it never do?
- Break K1 to K9 of `designer/prototype-view-rules.md`. A flow, a lens and the site map change no link and no saved place.
- Show a figure about a visitor: only the totals `visitors/page-clicks-scope.md` allows, never a row a person, a session or an address.
- Let the viewer reach the statistics: playing counts nothing, as today (`designer/designer-prototype-viewer.md`).
- Tell a content-level operator of a page hidden from them: every new read leaves it out as `pg_proto_map_visible()` does.
- Change the schema beyond the one column of PF9 (`workflow/decisions-made-schema-57.md`): PF1 to PF7 need no table and no column.

## Which steps? (tests red first)
- PF1 (S) the viewer's device sizes; its bar's buttons off the old classes. Free at once: `includes/fn/prototype.php` alone.
- PF2 (M) after PM5 of the screen plan (landed; `designer/prototype-screen.md`): the site map arrangement, the folded branch, clicks from the start page.
- PF3 (M) after PF2: the status lens and its filter; the read `prototype_status`.
- PF4 (M) after PF3: flows in the designer: the Flows tab, pages clicked in order, kept in the tab layout.
- PF5 (M) after PF4 and PF1: a flow played in the viewer and shared from the dialog.
- PF6 (M) after PF5: the visitors lens; the read `prototype_visitors`.
- PF7 (S) after PF6: "Export site map…": print and CSV.
- PF8 (S) close-out after PF9: the lasting facts to `designer/` (a file a feature, each named in `designer/prototype-overview.md`), the two new modules named in their files' `module:`, this file and its four files deleted.
- PF9 (M) after PF7: the pages opened on a share link: the column `prototype_links.pages_opened` by a migration step, the count and the list in the "Share prototype" dialog.
- Steps PF2 to PF7 and PF9 change `assets/js/style_designer.src.js`: one worker at a time, the next after the landing. A screen step opens its screen on a sandbox at 1,440 and 390 px, light and dark, and fixes in its PR what it meets there.

## What is not covered?
- A click test with tasks, a minimap, sticky notes, following another person's view, a heat map by coordinates (`designer/prototype-modern-research.md`).

Related: docs/memory/designer/prototype-screen.md, docs/memory/plans/prototype-features-steps.md, docs/memory/designer/prototype-modern-research.md, docs/memory/visitors/page-clicks-scope.md
