---
name: list-reader-indexes
description: Seven indexes of 2026.11.0 for lists and counts that read whole tables: what each serves, figures before and after on MariaDB and MySQL, build time, write cost, why email_campaign_id stays
---

## Which indexes does the step add, and what reads them?
- `upgrade_2026_11_0_list_reader_indexes()` (PR #21213), through `install_add_index()`; no row or column changes.
- `visitor_content_hourly` `idx_item_date_views` (`item_type`, `item_id`, `stat_date`, `views`): `pg_product_insights_views()`, the Content report, a form's views in `seo_record.php`. It replaces `idx_item`, its first two columns: added first, `idx_item` dropped after.
- `products` `idx_seo_stale` (`seo_analysis_current`, `timestamp`): the stale products the Products list looks for on every opening.
- `email_recipients` `idx_campaign_complete` (`email_campaign_id`, `complete`): how many of a campaign still wait, and which campaigns are finished.
- `ws_mail_conversations` `idx_user` (`user_id`): a member's support requests on the account page.
- `ws_messages` `idx_created` (`created_at`): `ws_messages_typed_lately()` on every message sent, a guest's day, the task timer.
- `files` `idx_folder` (`folder`): the files of a folder and their count.
- `page` `idx_page_style` (`page_style`): the pages of a design.

## What was measured?
- Medians in ms on a sandbox, 128 MB buffer pool, MariaDB 10.11 / MySQL 8.4; the answers were the same before and after.

| Read | Rows | Before | After |
|---|---|---|---|
| Product insights, a product with 15,300 rows | 10 M | 323 / 416 | 4 / 4 |
| Content report, products, 30 days | 10 M | 101,000 / 731 | 858 / 1,047 |
| Forms' views, 28 days | 10 M | 84,000 / 700 | 329 / 400 |
| Stale products | 50,000 | 457 / 175 | 0.07 / 0.13 |
| Waiting recipients of a sent campaign | 2 M | 7.5 / 14 | 0.07 / 0.14 |
| A member's requests | 100,000 | 14 / 15 | 0.06 / 0.07 |
| Typed in the last minute | 1 M | 700 / 358 | 0.09 / 0.09 |
| Files of a folder | 100,000 | 15 / 19 | 0.44 / 0.47 |
| Pages of a design, count | 10,000 | 3.7 / 4.3 | 0.07 / 0.09 |

- The Content report on MySQL gained nothing then: it read by date. `idx_date_content` serves it now.
- A write (8 alternating rounds of 10,000, table with and without the index): `email_recipients`, `ws_messages` and a new hour of `visitor_content_hourly` within the spread, 0.02 to 0.08 ms; one more view in an hour already counted 0.057 to 0.066 / 0.099 to 0.103 ms, since `views` is in the index.
- Build: 15 to 19 s for 10 M rows, under 2 s each for the others. `ADD INDEX` runs in place without a lock on both servers: about 5,000 writes beside the 10 M build, the longest 27 ms.
- Not tried: a table still on MyISAM, where an added index copies the table and holds its writes.

## Which two came after the seven?
- `visitor_content_hourly` `idx_date_content` (`stat_date`, `item_type`, `item_id`, `page_id`, `stat_hour`, `views`), in place of `idx_date_views`, which no read picked on either server; `page` `idx_seo_stale` (`seo_analysis_current`, `page_timestamp`): `upgrade_2026_11_0_content_date_index()`. Architect (2026-12-26). Figures: `visitors/visitors-large-site.md`.

## Why does email_recipients keep its short index email_campaign_id?
- `pg_email_campaign_pick_stored()` reads a campaign's recipients in the order of their id, 10,000 at a time. `idx_campaign_complete` has `complete` before the id, so MySQL sorts the whole campaign for each part: 500,000 recipients, 17 ms with the short index, 750 ms without it.

Tests: `tests/list_reader_indexes_test.php`.

Related: docs/memory/data/screen-read-indexes.md, docs/memory/release/migration-long-steps.md
