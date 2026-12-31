---
name: visitors-tabs-hunt
description: Bug hunt of the Visitors screen's six tabs, period field, a record's own view and the record choice of the designer's Clicks layer (2026-12-31); fixed, read clean, left
---

## Which area and files?
- The Visitors screen in tabs (`visitors.php`, `includes/visitors/*.php`, `assets/js/pg_visitors.src.js`), a record's own view (`includes/visitors/record.php`) and the record choice of the designer's Clicks layer (`includes/panel/designer_clicks.php`, `assets/js/style_designer_clicks.js`).

## What was fixed (#23815)?
- A record's view over one day drew the earlier day as zeros after the present hour: the line is now the whole earlier day (`pg_visitors_record_earlier()`), as in Traffic.
- Clicks, and views by device, were compared with an earlier period the counter knew only in part ("+427 %" beside views at −5 %): no earlier figure and no dashed line until it knew the record from its first viewed day (`pg_visitors_record_counted_before()`, `pg_visitors_record_known()`).
- "Show clicks on the page" stood on another form's record, which the Clicks layer never names: left out (`pg_visitors_record_on_layer()`).
- A product group in the recycle bin kept its row in Content and Clicks and its own view.
- A landing page's alert opened the Content tab on the articles: it opens the landing pages, the largest falls first.
- The alerts name a landing page by the rule of the Content tab (`pg_visitors_alerts_landing_told()`).
- At 390 px a record name with a long word was cut, and the Visitors tab scrolled sideways by 3 px.

## What read clean?
- Visits and page views on Overview, Visitors and Conversions agree; the clicks and views of a record agree in Content, Clicks, its own view and the designer's list; a page's records and its last row add up to the page.
- The period field (ready periods, a range, one day, 1970 to today), the kept choices, old addresses, the late parts, and each tab with no data.
- The designer's record choice: list, search, Enter, 30 and 7 days, a record it cannot show.

## What was left?
- The Conversions chart labels a week or a month by its first day; Traffic writes the month's name.
- Over 7, 30 or 90 days ending today a record's clicks set today so far against a whole day: the counter keeps no hours.
- A record shown on several pages takes the address of the page with the highest id in Content, of the most viewed page in its own view.
- Not tried: figures from Google Search Console, page speed and recovered carts (none on the sandbox; read only).

Related: docs/memory/ui/visitors-record-view.md, docs/memory/visitors/visitors-alerts.md, docs/memory/ui/visitors-tabs.md
