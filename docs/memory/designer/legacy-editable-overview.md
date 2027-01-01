---
name: legacy-editable-overview
description: Start file for a classic page made editable in the visual designer (LE1-LE12, closed): the owner's goal, the rules kept, which file holds each part, the starting sites' last figures
---

## What is it?
- Owner (2026-11-21): a classic page moved to the visual designer showed only boxes with region names and nothing could be edited; a move that is offered must work, so common, designer and page regions arrive as HTML elements and layouts, which hold PHP, need their own way.
- Built: one door through the move screen, a run making region nodes and page types components and widgets, layout files converted, every part left drawn as the site draws it.

## Which rules bind it?
- Nothing classic is removed and nothing converts by itself: a designer (role 0-1) starts the run after the dry run (`legacy-to-designer-report.md`). No schema. Back to classic keeps working (`legacy-to-classic.md`).
- A converted common region's component is its one source, on classic pages too; the dry run says so before Convert (owner 2026-10-27, `classic-regions-in-designer.md`).
- A layout becomes design elements, never a PHP area; a piece with no element is dropped and reported (owner 2026-10-27, `layout-form-converter.md`). The designer confirms in the Region panel; a run converts only kinds measured to look the same (`legacy-types-measured.md`).
- The nine page types with no widget stay System regions (`canvas-closed-blocks-regions.md`). Who may write PHP does not widen.
- Ask the architect before a change that drops a piece a visitor sees without the designer's confirm, a setting a widget cannot hold on more than a few pages, a column or table, or retiring the Mobile Switch or PDF region.

## Which file holds what?
- The measure, "Pages fully editable" and the census: `legacy-editable-measure.md`. One door and the dry run's three groups: `legacy-one-door.md`.
- The run's `page_parts` step (region nodes, Login, Cart, Comments Block): `legacy-page-parts.md`. Its `types` step and starters: `legacy-types-step.md`, `legacy-run-starters.md`; held settings: `legacy-stock-types.md`.
- The canvas's band over every region left and the Region panel's lines: `legacy-region-preview.md`. "Designs moved earlier": `legacy-earlier-designs.md`.
- A layout file into its widget, one file a type family: `layout-type-overview.md`. The offer beside a layout: `layout-widget-offer.md`.

## What stays code?
- Dynamic regions (PHP), Mobile Switch and PDF; the nine types with no widget (order receipt among them); a custom form page in a run (it converts from the Layout tab); every other page type in a run, until the designer converts the page in the editor.

## What are the last figures?
- The run converts no page type in 2026.11.0. On each starting site 76 pages could have converted and 10 of them looked the same: `legacy-types-measured.md`; why the others change: `legacy-types-causes.md`.
- What the editor's Convert takes with nothing dropped, file pages over both starting sites, read by the tests and not compared by eye: order form 20, photo gallery 12, catalog 10, catalog detail 6, shopping cart 3, express order 5, billing and shipping steps 8, order preview 4, sign-in and profile pages 12, address book 2, search results 2: 84.
- Form list view (52 pages): those with browse and search off and no header or footer, on the English site 437, 439, 508 and 1074; the rest stay (search or browse drops "Found N results", a header is held) (#11308).
- Drop pieces, so the designer confirms in the editor: registration entrance 126 on both sites (the login form drops, #11730), my account 971 on both (14 pieces, #11748), custom form 26, order receipt 6. No starting page has a view order, form item view or membership entrance file.
- "N of M fully editable" after the whole run, home-1 set (English site, 2026-12-26): 0 of 148. The footer most pages place holds other pages' System regions (mailing list, blog, calendar), which stay. The Turkish site was not run.

Related: docs/memory/designer/legacy-overview.md
