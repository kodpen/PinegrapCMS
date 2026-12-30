---
name: page-clicks-layer-record
description: The record choice of the designer's Clicks layer (#23634): the list and its search, 30 or 7 days, the address ?clicks=form.55, a lost record or one without clicks, speed
module: page_clicks, page_trouble
---

## When is a record offered?
- The panel's first row is "Record", "All records" chosen, on a page some record was counted on in the last 30 days, or when a record is asked; other pages keep the panel without it. Beside the device: "30 days / 7 days".
- "All records" is the page's own rows, never a sum of the records'. A record's figures are its rows on this page alone (`$item` of `pg_page_clicks_page()`, `pg_page_trouble_page()`).
- The choice belongs to the open tab: another page starts at all of its records.

## Which records are listed? (`includes/panel/designer_clicks.php`)
- Sub action `page_clicks_records` `{page_id, q?}`, asked only when the list opens: the 20 most viewed of the last 30 days. They are chosen from the newest 10,000 view rows; the views shown are read whole.
- Judged by `pg_content_named()` before the cut, for every role (it also drops what is gone or not complete). It does not judge product groups: none from the bin or without commerce, and a user who does not manage the shop gets only one that is on.
- The search is the server's: title, reference code, a product by `pg_product_search_sql()` (barcodes only for who manages the shop), a group by its name; the newest records first, 200 at a time, five rounds. A record of a form none of the page's newest 1,000 view rows is of is not found.

## How is the layer opened on a record?
- `edit_system_style.php?id=…&page=…&clicks=form.55` (`type.id`, as in the signed tag); `clicks=1` for all. The parameter leaves the address once read. `?record=` is another one: the record in the Preview.
- Unknown, gone and not told get one answer (`record_missing`) and one line, "This record could not be shown…", over the figures of all records.

## What do the words say?
- A record nobody clicked: "No clicks were counted on this record in this period." and "Records are counted on this page since …" (first day within 400).
- An element counted that the canvas holds no part for stays in the list, with why; in "Where visitors get stuck" a link, button, picture or heading not found says "not on the canvas now".

## How fast is it? (MariaDB, 3,300 records, 90 days, 1.8 million rows)
- Opening adds one query under 1 ms; one record 8 ms, all 10 ms; the list about 0.4 s, a search 10 to 600 ms.
- Name `FORCE INDEX (idx_kind_day_page)` and the days in an `IN ()`: unnamed, the optimizer takes the key's first column alone (0.5 → 145 ms). Adding up every record's 30 days took 8 to 11 s.

## Which functions are tested?
- `tests/designer_clicks_record_test.php`; the doors in `tests/designer_read_doors_test.php`.
