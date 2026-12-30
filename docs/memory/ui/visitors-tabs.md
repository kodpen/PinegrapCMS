---
name: visitors-tabs
description: The frame of the Visitors screen (visitors.php): six tabs and their sections, how an old section address finds its tab, the period field, the Overview cards, speed per tab
module: visitor_periods
---

## Which tabs are there, and which section sits in which?
- `pg_visitors_tabs()` (`includes/fn/visitor_periods.php`) is the only list: Overview (alerts), Visitors (traffic, sources, places), Content (content), Search (google, pages, site_search, ai), Conversions (conversions, cart_recovery), Experience (clicks, speed).
- The address is `visitors.php?tab=<name>` (Overview has none) with the period kept. The page reads the open tab's sections alone.
- `pg_visitors_open_tabs()` leaves out a section whose table is not there yet and a tab with no section left; the menu and the screen ask the same function.

## How does an old address find its tab?
- Write a link with `pg_visitors_section_url($section, $query)`: `visitors.php?tab=search&p=30d#ai`.
- `visitors.php#speed` (saved mails, bookmarks) reaches the server without its anchor: the screen prints the map anchor to tab (`pg_visitors_anchor_map()`) and `followAnchor()` in `pg_visitors.src.js` opens the tab, period and filters kept. `speed_*`, `pages_sort` and `clicks_*` without a tab open their section's tab on the server (`pg_visitors_tab_asked()`); `record=` opens a record's own view (`visitors-record-view.md`).

## The period field?
- One button in the strip beside the tabs (`pg_visitors_period_field()`, `includes/visitors/frame.php`), a Bootstrap menu: four ready periods, Custom range with two date fields, the switch "Compare with the previous period" (`compare=0` when off).
- The choices are `.menu-item` straight in `.menu`: inside a `<ul>` the arrow keys find none (Bootstrap 6 reads `:scope > .menu-item`).
- The calendar is drawn outside the menu, so a click in it would close the menu: the script stops `hide.bs.menu` for a click inside `[data-vc]`.
- At 390 px the tabs scroll sideways, the open one brought into view, and the field takes the full width.

## The Overview?
- `includes/visitors/overview.php`: What needs attention (`pg_visitors_alerts_read()`, three rows, the rest behind "Show all"), four figures with their change (conversion rate with commerce, else forms submitted, Google clicks only when linked), Traffic with its measure in its own head, Sources, Content moves.
- Content moves asks `pg_content_moves()` of the dashboard's card (30 days against the 30 before, whatever the period): no second rule.
- The chart has two measures, Visitors and Page views. The drawing's third, new sessions, is the same count as Visitors.
- Two chart measures in one canvas: a series carries `group`, the switch `data-pg-chart-switch="<canvas id>"` draws one.
- Keys chosen for their Turkish: "What needs attention" and "In search" (the tab is a noun; "Search" is the button's verb).

## How fast is a tab?
- Sandbox, 300,000 visits, 30 days (PHP 8.6): one screen before 606 ms / 370 queries; Overview 104 / 86, Visitors 270 / 217, Content 159 / 63 (its later figures: `visitors-content-tab.md`), Search 188 / 95, Conversions 40 / 83, Experience 56 / 45. Peak memory 2.1 MB against 2.3 (90 days: 2.5 both).
