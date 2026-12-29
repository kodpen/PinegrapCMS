---
name: visitor-record-rows
description: Records (blog posts, collection records) in the visitor page lists: one row by title with the form's name, ranked among the pages, the drawing page left out, a deleted record by its address (RP3)
module: visitor_records
---

## What does a record's row show?
- Its title as the record page prints it (the form's title fields in order, rich text as plain text, `pg_visitor_record_title()`), linked to its own address; under it the form's name in the quieter line (`.pg-visitors-cell-note`, the dashboard row's `meta`). Untitled: its address name. Owner decision: `workflow/decisions-made-product-158.md`; the whole of it in `record-pages-measured-today.md`.
- A record deleted since: named by its address (`/blog/my-post`, `/blog-post?r=ab12`), linked to it, no form line. In the Content section a user (role 3) gets no such row (`visitors-content.md`).

## Which lists rank records among the pages?
- Visitors "Most viewed pages" (`includes/visitors/content.php`): one read of the content rollup holds pages (`item_type = ''`) and records (`item_type = 'form'`), grouped per record and per page, largest first. The separate "Form entries" list is gone.
- The Dashboard's "Most Visited" (`widget_5.php`, old dashboard) and the new dashboard's Visitors card "Most read", and `GET /reports/top-content`: `pg_visitor_record_top_content()` over `pg_visitor_top_content()`.
- That read groups by recorded name too, and an hourly bucket keeps its first view's name, so one record comes as several rows (drawing page name, pretty and `?r=` address). `pg_visitor_record_merge_rows()` adds them into one row on the record's own address with the most views and ranks again (#13473).
- The page that draws the records leaves the list while one of its records is among the rows shown (`pg_visitor_record_drop_drawing()` with the limit: a page row whose page id a shown record row was counted on). A home page keeps its row.
- A record waiting in the spare rows below the cut leaves no page out; a row that moves up into the shown rows can leave its own page out in turn (`visitor-records-hunt.md`).
- Lists are read `PG_VISITOR_RECORDS_SPARE` (20) rows deeper and cut after; only the records shown are read from `forms`.

## How do the address lists find a record?
- "Landing pages" and "Pages and Google" (and `GET /reports/pages`) are keyed by address (`pg_visitor_page_key()`). A key that is a record address (a slash, or `?r=`) gets the record the content rollup counted views of under that name in the window (`pg_visitor_record_key_map()`); a name two records share names none.
- Visits that landed before RP2 stay on the drawing page and keep its row there; a classic record counted on the drawing page's name is no record address.
- `GET /reports/pages` and `/reports/top-content` add `title`, `record_id`, `form_name` (null when none); no field removed.

## Why a module beside seo.php?
- `pg_visitor_label_content_rows()` stays the first labelling; `visitor_records.php` names the records after it with one read of `forms` joined to their title values and form (`pg_visitor_records_read()`). It was built while `seo.php` was held by other open PRs.

## What is not done here?
- The busiest-content lines of single hours (Visitors "Traffic" for one day, the old dashboard's tooltips) keep the address: `pg_visitor_top_content_by_hour()` gives no record id. Days, weeks and months name the record as the lists do since #19049 (`pg_visitors_traffic_top_notes()`, the titles of every bucket in one read).

## How is it tested?
- `tests/visitor_records_test.php`: the title, the address and its link, the merged order with the drawing page left out, a deleted record's label, the key map, the table rows.

Related: docs/memory/visitors/record-landing-page.md, docs/memory/visitors/visitors-content.md, docs/memory/visitors/visitors-pages.md, docs/memory/api/api-visitor-reports.md
