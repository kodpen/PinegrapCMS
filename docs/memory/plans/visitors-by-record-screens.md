---
name: visitors-by-record-screens
description: Plan visitors-by-record, its screens in words: the one row of controls, the six tabs, the Overview and Content tabs, a record's own view, the dashboard card, the phone width; the drawing they follow
---

## Which drawing do the screens follow?
- `ui/visitors-modern-drawing/` (`ui/visitors-modern-drawing.md`): `layout.html`, `content.html`, `record.html`. Where this file and a sheet differ, the sheet wins.
- Every part is one of the look's report screen (`ui/look-sheet-report.md`): figure cards, the chart against the earlier period, the table, the bars card, the segmented control, the filter pill.

## How is the frame put together? (CI2)
- The title "Visitors" with "Saved reports" at its right, as today.
- One row of controls under it (`ui/controls-one-row.md`): the six tabs as a segmented control at the left, the period as one field at the right. The field's menu holds Today, Last 7 days, Last 30 days, Last 90 days, Custom range and the switch "Compare with the previous period".
- The tabs: Overview; Visitors (Traffic, Sources, Places and Devices); Content (Pages, Articles, Products, Landing pages); Search (Google Search, Pages and Google, Site Search, AI Visibility); Conversions (Conversions, Recovered carts); Experience (Clicks and scroll, Page Speed). All thirteen sections of today keep a place.
- A tab has its own address and loads its own sections alone; the period is kept from tab to tab.
- Targets of at least 24 px, AA contrast, a control's name holds its visible text.
- The menu's flyout for Visitors (`ui/visitors-modern-drawing/menu.html`, board A): the line "Overview" and the five other tabs on the rail under it, the open tab's line marked; the rest of the list stays. Owner (2026-12-29): "A · Bugünkü biçim".

## What does Overview show?
- "Needs attention": today's alerts as short rows in one card, a status pill first, a link to the record or the tab last; more than three stand behind "Show all". Rules and thresholds do not change.
- Four figures in one row (Visitors, Page views, Conversion rate, Google clicks), each with its change.
- The traffic chart, its measure chosen in its own head: Visitors or Page views. The sheet's third measure, "New sessions", is not built (architect, 2026-12-29): `visitor_stats_hourly.new_visitors` is the Visitors figure itself, and a first visit would need a counter of its own.
- Two cards with a link to their tab: Sources (the first five as bars) and Content moves (two rising, two falling).

## What does the Content tab show? (CI3)
- Four cards, no choice needed: rising and falling articles side by side, rising and falling products under them; three rows each with the collection or group, the views and the change. A row opens the record's view.
- One line under them says when a record counts as rising or falling.
- The records table: the kind (Pages, Articles, Products, Landing pages) and the collection are chosen in the table's own head, beside search and export. Columns: the record with its address, a trend line, Views, Change, Clicks, Scrolled to the end. Rows of 44 px. Clicks and scroll show a dash until CI1 has counted.

## What does a record's own view show? (CI4)
- A path line, the record's name, kind, collection and address; "Open page" and "Show clicks on the page", which opens the designer's Clicks layer on this record (CI6).
- One row: the period field and the device as a pill with a menu.
- Four figures (Views, Clicks, Scrolled to the end, Problem clicks: rage and dead clicks), the daily chart, "Most clicked" as bars with each part's name and kind, "Scroll depth" in four steps against the collection's average.
- In Experience the Clicks list keeps each page's row and opens its records under it.

## And the dashboard card and the phone? (CI5)
- "Content moves": three rising and three falling records of the last 30 days, articles and products together, each named with its kind; a link opens Visitors.
- At 390 px the tabs scroll sideways, the period field takes the full width and the cards stand in one column.
