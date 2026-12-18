---
name: toolbar-tools-row-past-edge
description: A control of a screen toolbar's tools row that starts past the right edge at 390 px is the row scrolling sideways, not a fault; what a phone check of a bar counts as a fault
---

## Is a toolbar control past the screen's right edge a fault on a phone?
- No, when it sits in the tools row (`.pg-toolbar-tools`) of a `.pg-toolbar-rows` bar. Below 768 px that row never wraps, scrolls sideways and draws no scrollbar (owner, 2026-12-04; `ui/screen-toolbar-phone-rows.md`), so its last controls start past the edge and come in when the row is swiped.
- Architect (2026-12-18, agent channel message 3577): no work for the Pages list's view picker, noted for the architect by the list table quick edit hunt (#16309).
- Measured at 390 px on Pages (`view_pages.php`): the document is 390 px wide and does not scroll sideways; the tools row is 366 px wide with `overflow-x: auto`; the content filter (`#filter_select`, `pg_filter_select()`) starts at 307 px and is 358 px wide, so it is whole once the row is swiped.

## What does a phone check of a bar count as a fault?
- The page itself scrolling sideways: `document.documentElement.scrollWidth` over the window's width.
- A control of the head row (`.pg-toolbar-head`) past the edge: the head is one row that neither wraps nor scrolls.
- A control of the tools row wider than the row, so it is never seen whole; a filter form is capped to the bar's width (`ui/toolbar-phone-fit.md`).
- A menu opened from the tools row and cut by it: it opens under the bar (`ui/screen-toolbar-phone-rows.md`).
- A bar without `.pg-toolbar-rows` whose buttons pile into rows or run off the screen.

Related: docs/memory/ui/screen-toolbar-phone-rows.md, docs/memory/ui/toolbar-phone-fit.md, docs/memory/ui/page-button-bar.md
