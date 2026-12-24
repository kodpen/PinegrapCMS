---
name: form-feed-item-dates
description: The date and order of a designed form list's RSS items: the moment the list first shows a post planned ahead, else the day it was sent; how the 50 are picked and what it costs
module: widgets
---

## Which date has a feed item?
- When the record was sent (`forms.submitted_timestamp`), or the later moment the list's (or record page's) one "date at most now" filter first shows it. The rule is the flows' own, `ws_flow_records_date()` (`workspace/workspace-flows-records-window.md`); Fediverse posts use it too (`platform/activitypub-planned-post-date.md`).
- No such filter, or such filters on two fields: the day it was sent, with the one query as before.
- Before #18886 always the day it was sent: a post written on the 1st and planned for the 23rd reached readers dated the 1st, below posts already read, and never when 50 newer records existed.

## How are the 50 picked?
- `pg_sw_form_feed_pick()`: first the 50 sent last. Only when that query is full, it looks up the ids of the records sent before them whose date field reaches the oldest date picked (`pg_sw_form_feed_planned_sql()`) and, when there are any, runs the list's query for those ids, the latest 50 by that field; the two are merged by date (`pg_sw_form_feed_newest()`). Any record of the right 50 is among the last sent or the last to go live, so none is lost, and the date rule stays in PHP alone.
- Cost, MariaDB 10.11, News template with 20,085 records: 241 ms for the pick, 197 ms before (that one query tries the filters on every record); 355 ms when a third of the last 90 days' records are planned up to 400 days ahead. Asked in one query with a join or IN instead of ids first, the database tried the filters on every record twice (460 ms).
- The flows' box "Read the records of a list" picks through the same function, so it gives the same 50.

## What stays the same for a subscriber?
- The guid (the record's address or its reference code). A reader that has the item keeps it as read; its date moves once.
- `lastBuildDate` and Last-Modified are the newest item's date (`pg_feed_newest_date()`), so they move when a planned post goes live.

## Does a classic form list's feed follow the rule?
- Yes: `?rss=true` on a Form List View page (`get_page.php`) dates, orders and picks its items by the same rule, from the list's own filters (#19001). Before, always by the day the record was sent.

Tests: `tests/form_feed_dates_test.php`. Related: docs/memory/designer/page-list-feeds.md, docs/memory/designer/design-template-news-publishing.md, docs/memory/designer/rss-feeds-hunt.md
