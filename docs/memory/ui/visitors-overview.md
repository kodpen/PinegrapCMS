---
name: visitors-overview
description: Start file of the Visitors screen (visitors.php): the decisions that bind it, what is counted by record, when a record rises or falls, and which file holds each part
---

## What is the Visitors screen?
- `visitors.php` in six tabs with one row of controls (the tabs, one period field); each of the thirteen earlier sections keeps a place in a tab. Clicks and scroll depth are counted by record (an article, a product, a product group) beside the page; the Content tab and the dashboard show which articles and products rise and which fall; a record has its own view.
- Owner (2026-12-29, `workflow/decisions-made-product-464.md`): clicks by article and by product, what rises and falls on Visitors and the dashboard, the screen redrawn with its figures in better groups; approved on the sheets of `ui/visitors-modern-drawing/`. In 2026.11.0.
- Why by record: every article of a detail page shares that page, so the Clicks section gave one row for all of them.
- Built as #23534 (the counter), #23535 (the dashboard card), #23573 (the frame and Overview), #23632 (the Content tab), #23634 (the designer's Clicks layer), #23638 (Visitors and Conversions), #23683 (a record's own view), #23707 (Search and Experience).

## Which decisions bind it?
- The record is what the page reports with `pg_track_content()`; a page's total is never summed from its records; no identifier and no cookie, so no consent is asked; the past is not split, a record's clicks start with the update (`visitors/page-clicks-by-record.md`).
- Rising or falling: the chosen period against the one before it, by views; the limits and "New" are the dashboard card's, one rule for both (`ui/dashboard-v2-moves-card.md`). Articles stand with their collection and products apart; neither is mixed with other forms. Product groups are rows under Products (`workflow/decisions-made-product-472.md`).
- One row of controls under the title (`ui/controls-one-row.md`). A tab has its own address and loads its own sections alone; the period is kept from tab to tab.
- Targets of at least 24 px, AA contrast, a control's name holds its visible text.
- The menu's flyout: the line "Overview" and the five other tabs on the rail under it. Owner (2026-12-29): "A · Bugünkü biçim" (`ui/visitors-modern-drawing.md`, board A of `menu.html`).
- Not built: the sheet's third chart measure, "New sessions" (architect, 2026-12-29). `visitor_stats_hourly.new_visitors` is the Visitors figure itself; a first visit would need a counter of its own.

## Which file holds which part?
- The screen, its period, loader and bundles: `ui/visitors-screen.md`. What a section may read and edit: `ui/visitors-section-rules.md`.
- The tabs, old addresses, the period field, Overview, speed by tab: `ui/visitors-tabs.md`.
- The Content tab: `ui/visitors-content-tab.md`; where its figures come from: `visitors/visitors-content.md`. A record's own view: `ui/visitors-record-view.md`.
- How the tabs are put together from cards: `ui/visitors-tab-cards.md` (Visitors, Conversions), `ui/visitors-search-experience-cards.md` (Search, Experience). Sections with a file of their own: `ui/visitors-clicks-section.md`, `ui/visitors-speed-section.md`, `ui/visitors-ai-section.md`.
- The look and its four reference pictures: `ui/visitors-screen-look.md`. The approved drawing: `ui/visitors-modern-drawing.md`.
- The counter by record: `visitors/page-clicks-by-record.md`. The designer's Clicks layer on one record: `visitors/page-clicks-layer-record.md`. The dashboard card "Content moves": `ui/dashboard-v2-moves-card.md`.

## How is a new part added?
- A section goes into one tab of `pg_visitors_tabs()`, the only list.
- A new read of `page_click_daily` about pages adds `pg_page_clicks_own_sql()` and its line in `tests/page_clicks_test.php`.
- A PR that changes the look renews the pictures of `ui/visitors-screen-look/`.

Related: docs/memory/ui/visitors-screen.md, docs/memory/ui/visitors-tabs.md, docs/memory/visitors/page-clicks-by-record.md
