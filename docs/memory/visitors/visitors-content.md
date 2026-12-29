---
name: visitors-content
description: The content section of visitors.php: most viewed pages with records among them, products and groups from the content rollup, landing pages with the home folded, each with its earlier figure
---

## What does the section show?
- `includes/visitors/content.php`, `pg_visitors_section_content()`, anchor `#content_section` (`pg_visitors_anchor()`; `#content` is the `<main>` of the screen).
- Up to ten rows each: pages with the records (blog posts, collection records) ranked among them by views, products and product groups (only with `ECOMMERCE`); a kind with no view in the period is left out. Name linked to the site address, views and, with comparing on, the earlier views and the change. A record's row: `visitor-record-rows.md`.
- Landing pages, full width: visits, forms submitted, orders completed (only with `ECOMMERCE`), the earlier visits and the change; every name of the home page is one "Homepage" row; a record's address is named by its title (`pg_visitors_content_landing_records()`).
- Nothing at all in the period: one empty line under the heading.

## Which records are named?
- A row that names a record (an article, a product) follows the one rule of the dashboard's "Content moves" card: "Which records are named?" in `ui/dashboard-v2-moves-card.md` (`pg_content_named()`). Totals count every record.
- For a user (role 3) the lists are read 5,000 deep and the landing pages 200 deep, judged, then cut, so they stay full. A landing address whose record is not known goes out unless a page has that name. Pages and product groups are not judged.
- Cost (sandbox, 2026-12-29, two forms, PHP 8.6): the Content tab 56 queries before and 72 to 86 after for role 3, the same with 4,000 more records (73 and 87; 105 ms and 110 ms); others as before.

## Where do the figures come from?
- Views: `visitor_content_hourly`, read by `pg_visitors_content_read()`. A page is one row per `page_id` (per recorded name when 0, a deleted page); an item one row per `item_id`, whichever page showed it; the pages read holds `item_type = 'form'` rows too. Labels and links: `pg_visitor_label_content_rows()`, as the dashboard's content widget, then `pg_visitor_record_rows()`. Added up by numbers, the names read for the rows shown (`visitors-large-site.md`).
- The window is cut by hour (`pg_visitors_content_window()`): the earlier period of a period ending today stops at the same hour, as the totals do.
- Landing pages: `pg_visitor_breakdown('landing_page_name', ...)` 200 deep, folded by `pg_visitors_content_landing_rows()` (home aliases `/`, `index.php`, `example.com/` and every `page_home = 'yes'` name; an empty name is left out, `visit-without-page.md`; the rest without regard to case), then cut to ten. Forms is `forms_submitted`, orders `orders_completed`.
- The earlier list is read 200 deep so a row new in the top still finds its figure; rows meet by item, page id or name (`pg_visitors_content_key()`).

## Why do views and visits not add up?
- Views are counted per page shown (rollup), landing visits per visit that began there (summary or rows): a landing page's visits are not its views.
- Rows backfilled from before the rollup carry no item; their views sit on the landing page (`visitor-item-links-and-chart-labels.md`).

## How is it tested?
- `tests/content_named_test.php`: who is named what, full lists, the landing pages, reads that do not grow.
- `tests/visitors_content_test.php`: the hour cut, the kinds with commerce off, the row key, the earlier views, the home fold with Turkish names, escaping and the optional columns.
