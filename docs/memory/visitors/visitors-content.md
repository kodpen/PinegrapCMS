---
name: visitors-content
description: Where the figures of the Content tab of visitors.php come from: views from the content rollup, landing pages with the home folded, who is told which record, the earlier figure
---

## What does the section show?
- `includes/visitors/content.php`, `pg_visitors_section_content()`, anchor `#content_section` (`pg_visitors_anchor()`; `#content` is the `<main>` of the screen). The cards, the table and its choices: `ui/visitors-content-tab.md`.
- Landing pages are one kind of the table: visits, forms submitted, orders completed (only with `ECOMMERCE`) and the change; every name of the home page is one "Homepage" row; a record's address is named by its title (`pg_visitors_content_landing_records()`).

## Which records are named?
- A row that names a record (an article, a product) follows the one rule of the dashboard's "Content moves" card: "Which records are named?" in `ui/dashboard-v2-moves-card.md` (`pg_content_named()`). Totals count every record.
- The records are read 5,000 deep and the landing pages 200 deep, judged, then cut, so the lists stay full. A landing address whose record is not known goes out unless a page has that name. Pages and product groups are not judged.

## Where do the figures come from?
- Views: `visitor_content_hourly`, read by `pg_visitors_content_read()`. A page is one row per `page_id` (per recorded name when 0, a deleted page); an item one row per `item_id`, whichever page showed it. Both periods come in one read. Labels and links: `pg_visitor_label_content_rows()`, then `pg_visitor_record_apply()`. Added up by numbers, the names read for the rows shown (`visitors-large-site.md`).
- The window is cut by hour (`pg_visitors_content_window()`): the earlier period of a period ending today stops at the same hour, as the totals do.
- Landing pages: `pg_visitor_breakdown('landing_page_name', ...)` 200 deep, folded by `pg_visitors_content_landing_rows()` (home aliases `/`, `index.php`, `example.com/` and every `page_home = 'yes'` name; an empty name is left out, `visit-without-page.md`; the rest without regard to case). Forms is `forms_submitted`, orders `orders_completed`.

## Why do views and visits not add up?
- Views are counted per page shown (rollup), landing visits per visit that began there (summary or rows): a landing page's visits are not its views.
- Rows backfilled from before the rollup carry no item; their views sit on the landing page (`visitor-item-links-and-chart-labels.md`).

## How is it tested?
- `tests/content_named_test.php`: who is named what, full lists, the landing pages, reads that do not grow.
- `tests/visitors_content_test.php`: the hour cut, the choices and their addresses, the kinds, the order, the trend line, the home fold with Turkish names, escaping and the optional columns.
- `tests/visitor_content_reads_test.php`: both periods' sums against the rows.
