---
name: page-clicks-by-record
description: Clicks and scroll depth counted by record (article, product, product group) beside the page: item_type, item_id, the signed tag, the bounds with their figures, how to read a record
module: page_clicks, page_clicks_count, page_trouble
---

## Which record is counted?
- The one the page reports with `pg_track_content()` (`form`, `product`, `product_group`); the first report wins, as for its views (`visitors-content.md`). None when the asked record is missing (`pg_sw_item_missing()`).
- Owner (2026-12-29): counted beside the page, in the open version (`plans/visitors-by-record.md`). No past: records count from the update on.

## How is it stored?
- (#23534, step 11.0.458) `item_type` and `item_id` last in `page_click_daily`; '' and 0 on a page's own row. One key, `idx_item_kind_day` (`item_type`, `item_id`, `kind`, `day`, `page_id`): it serves a record and the page's own rows alike.
- A beacon writes the page's rows as before (same row key), then the same rows again with the record in key and columns. Rage, dead clicks and forms left too.

## How does a reader stay right?
- A query about pages adds `pg_page_clicks_own_sql()`, or it counts the records' views a second time. It is '' until the step has run. `tests/page_clicks_test.php` holds the list of reads: a new one goes there.
- A record: `item_type = ? AND item_id = ? AND kind = … AND day BETWEEN …`, over all its pages; `page_id` narrows it. Ask `pg_page_clicks_records_ready()` first.

## Can a record be named from outside?
- No: `data-p` / `cp` is `7` or `7.product.55` and the day's signature covers it all; another record, or the record cut off, is refused. A tag without a record is signed as before, so a cached page of before the update counts its page.

## Which bounds hold?
- A record and day: 40 elements over its devices (`PG_PAGE_CLICKS_RECORD_ELEMENTS`), further clicks in its `other` row; 20 rows of trouble, further ones dropped.
- A page and day: past 20,000 rows, records included (`PG_PAGE_CLICKS_RECORDS_ROWS`), a record gets no new element or trouble row; its views and depth count on.
- Kept 400 days like the page's rows, by the same sweep.

## What was measured?
- MariaDB, 128 MB buffer, 2026-12-29: 1.46 million page rows (60 pages), then 1.78 million rows of 3,300 records on one page over 90 days. Page totals equal with and without them.
- Step 11.0.458 on 1.39 million rows: 9.8 s, second run 0 s.
- The page list's two queries over 90 days: 0.6 + 2.4 s without record rows, 0.8 + 3.4 s with them; the same list with the old key read past 77 s, unfinished. One record 3 ms, 50 records' clicks 0.7 s.
- Most clicked of all 3,300 records over 30 days took over 20 s: a list asks for the records it shows (`item_id IN …`), or keeps its answer.
- A beacon: 1 ms for the page alone, 7 ms with a record (page of 20,000 rows that day). The sweep removed 79,200 rows in 1.1 s. A row takes about 400 bytes with its keys: 4,000 record rows a day are some 650 MB in 400 days.

## Where is the code?
- `includes/fn/page_clicks.php` is loaded with every request: tag, signature, gate, readers. `includes/fn/page_clicks_count.php` holds the writer and is loaded only for a beacon.
