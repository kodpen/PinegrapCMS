---
name: visitor-records-named-everywhere
description: Every place that writes a record's title from the visit counts asks pg_content_named_lists(): the places, how deep a list is judged before it is cut, the reads and memory it costs
module: visitor_records
---

## Which rule decides whose title is written?
- Every place that writes a record's title asks `pg_content_named_lists()` (`includes/dashboard/v2/cards/moves.php`; the rule itself: "Which records are named?" in `ui/dashboard-v2-moves-card.md`). No list holds a copy of it (PR #23608, #23629).
- A list is judged before it is cut, so it stays full; totals and counts are those of every record. Pages are not judged. Recorded addresses (the saved visitor report, a visit's details, `/reports/visitors`, `/reports/search`) are not titles and stay.

## Which product groups are named?
- `pg_content_named()` answers them beside articles and products, from one query (`pg_content_named_groups()`): none from the Recycle Bin, none while commerce is off, and a user (role 3) who does not manage the shop is told only a group that is on.
- The Content tab, Clicks, a group's own view and the designer's Clicks layer ask it as well; none holds a condition of its own (PR #23865). In Clicks a user's records are judged before the few of a page are cut.
- It costs a user (role 3) one query a screen; the names of the records that now fill a list come on top.

## Where is it asked?
- Lists by item: `pg_visitor_records_told_sql($first, $last, $user)` (`includes/fn/visitor_records.php`) judges the 5,000 most viewed items of the days in one call and gives a condition the list's own query carries; '' for roles 0 to 2, whose queries are unchanged. An item past the 5,000 is not listed.
- It is asked once a screen, over the days of all its lists: the notes of the traffic chart (`pg_visitors_traffic_notes()`), "Most read" of the dashboard's Visitor Summaries card, the old dashboard's `widget_5.php` (seven lists), `GET /reports/top-content`.
- Lists by address: `pg_visitor_record_keys_told()`: the landing pages of the Content section, "Pages and Google" (`pg_visitor_pages()`), `GET /reports/pages`, whose `total` counts the rows given. For role 3 an address with no known record goes out unless a page has that name.
- `pg_visitor_records_told_sql()`'s answer and `$user` are parameters without a default where a list names records, so a new caller has to say who reads.
- The two reports have row functions (`api_reports_top_content_for()`, `api_reports_pages_for()`): the application's owner decides, for an assistant's `read_report` the person who asked.
- Overview and the "Content moves" card list through `pg_content_moves()`, which holds the rule already.

## May an answer be kept?
- None of these lists is cached: the dashboards keep only the System Status, a chart's later part and an API answer are built per request (looked through 2026-12-29). A cache added here is keyed by the person.

## What does it cost?
- Queries for role 3 before and after (sandbox, 2026-12-29, 52 records of two forms, PHP 8.6): Pages and Google 14 and 30, chart notes of 7 days 30 and 55, of one day 4 and 22, "Most read" 10 and 29, the old widget 57 and 82, `/reports/top-content` 6 and 25, `/reports/pages` 10 and 28.
- Roles 0 to 2: the same queries, the same output byte for byte.
- Time 10 to 30 ms more with few records. Memory without opcache 1.5 MB more for the forms and 5 MB for products, whose bin condition (`pg_catalog_bin_live_sql()`) loads the File Manager's files; only for role 3, and only where a list is built.

## How is it tested?
- `tests/visitor_records_told_test.php`: full lists, the total, the chart notes by hour and day, one call of the rule, reads that do not grow. `tests/content_named_test.php`: the rule and the Content section.

Related: docs/memory/ui/dashboard-v2-moves-card.md, docs/memory/visitors/visitors-content.md, docs/memory/visitors/visitor-record-rows.md
