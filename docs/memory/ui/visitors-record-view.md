---
name: visitors-record-view
description: A record's own view in Visitors (visitors.php?tab=content&record=form.55, PR #23683): its figures, who may open it, which rows lead to it, its cost
module: page_clicks_record
---

## What does the view show?
- `includes/visitors/record.php` (`pg_visitors_record()`), drawn by `visitors.php` in place of the tabs. In order: the path (Visitors, Content, the kind), the name with its kind and address, "Open the page" and "Show clicks on the page", the period and the device, four figures, the chart, "Most clicked" (five and "Other clicks") beside "Scroll depth" (the quarters, then the page's average).
- Buttons are drawn only when they lead somewhere: "Show clicks on the page" needs an article, a product or a product group (the layer names no other form's record), the click counter on, a visual designer style, the designer right and edit access to the page's folder; it opens `edit_system_style.php?…&clicks=<type>.<id>` (`visitors/page-clicks-layer-record.md`).

## What is its address?
- `pg_visitors_record_url($period, $type, $id, $device)`: `visitors.php?tab=content&p=30d&record=form.55`, with `record_device` for one device. `record` alone opens the Content tab's place; the period field keeps both names.
- The Content tab's cards and table and the records in the Clicks list lead here in the same tab. Rows of pages and landing pages open the page itself.

## Who may open it?
- `pg_visitors_records_told()`: what the Content tab lists for the person (`pg_content_named()`), another form's record for role 2 and up, a product group not in the recycle bin, with commerce on. A record that is gone and one not told get the same words: "This record cannot be shown".

## Where do the figures come from?
- Views without a device: the hourly rollup `visitor_content_hourly`. Clicks, depth and problem clicks: `page_click_daily` through `includes/fn/page_clicks_record.php`.
- With a device the views are the counter's own: members signed in and visitors who refused statistics are missing there, so the devices add up to less than all views. A line under the cards says it.
- Clicks, and views by device, are compared only when the counter knew the record from its first viewed day of the earlier period (`pg_visitors_record_counted_before()`, #23815); else no earlier figure and no dashed line. The dashed views are whole days, not cut at the present hour.
- One day: the chart is by hour and holds views only; with a device there is no chart, the counter keeps days.
- The depth is stored in tenths, so 25 % and 75 % are counted from the next whole tenth (30 %, 80 %): never more views than reached the quarter.
- Counting off: the views and their chart stay, the other figures are "–" with "Not counted".

## What does it cost?
- Sandbox, 2026-12-30, PHP 8.6, 213,088 counter rows and 62,700 rollup rows: 56 queries, 37 to 54 ms, 179 KB (with 18,996 and 2,700 rows: the same 56, 32 to 39 ms); 90 days the same count; one device 49. Three reads of the counter whatever is shown.

## Which trap is behind the chart?
- `pg_visitors.src.js` drew its own legend under a chart with one measure although the card's head has one: a config says `headed` when its head names the lines.

Tests: `tests/visitors_record_test.php`.

Related: docs/memory/ui/visitors-tabs.md, docs/memory/ui/visitors-content-tab.md, docs/memory/ui/visitors-clicks-section.md, docs/memory/visitors/page-clicks-by-record.md
