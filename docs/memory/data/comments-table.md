---
name: comments-table
description: The comments table: thread key, 2026.11.0 columns (reviews 11.0.14, parent_id 11.0.31), indexes and their readers, copy cost on MyISAM, code that copies or exports rows.
---

## What identifies a comment's thread?
- `page_id` + `item_type` + `item_id`. A page comment has `item_type = ''` and `item_id = 0`; a record's comments carry its type (`submitted_form`, `product`, `product_group`, `calendar_event`) and id. Edited at `edit_comment.php?id={id}` (`content-tables.md`).
- `page_id` 0 on a submission: a panel reply, out of every comment list (`data/form-reply-rules.md`).
- Review columns (11.0.14): `verified_order_id`, `seller_reply`, `seller_reply_at` (`commerce/product-reviews-verified.md`).

## What is `parent_id`?
- `INT UNSIGNED NOT NULL DEFAULT 0`, added by `upgrade_2026_11_0_comment_replies()` (2026.11.0, step 11.0.31): the comment this one answers, `0` for a top-level comment.
- Older comments read 0; no data is migrated. `add_comment.php` writes it after `pg_comment_parent_ok()`; the API gives it and filters by it ([[comment-replies]]). The classic comments block and the moderation screens do not read it.

## Which indexes were added with it, and why?
- `idx_parent (parent_id)`: the replies to one comment.
- `idx_thread (page_id, item_type, item_id, created_timestamp)`: one thread in the order it was written. Before it every comment on the page was sorted on each view.
- Approved with the column under fixed rule 5 (2026-10-23).

## Which indexes serve a list of recent comments?
- `idx_thread` (page threads skip `item_id`, `published` by hint), `created_timestamp`, `idx_author` for a member's own (11.0.36, [[comments-author-index]]); `submitted_form_info.newest_comment_id` ranks records ([[comments-widget-recent-reads]]).

## What does the step cost on a big site?
- The column goes in with `install_add_columns_instant()` (InnoDB on MySQL 8.0.12+ / MariaDB 10.3.2+: a moment), else `install_add_column()`. An index on InnoDB is built in place.
- The starter dumps create `comments` as MyISAM, and 2026.4.8 moves it to InnoDB unless it is over 250,000 rows or 128 MB (`table-engines-and-row-size.md`). A table still on MyISAM is copied whole by each of the three ALTERs.
- On the first run 11.0.14 has already copied that table up to four times in the same pass. So before the column copy and each index the step asks `install_pass_spent()`: once the pass has run a statement (earlier steps included) and the 30 s budget is spent, it pauses (`install_pause()`) and the ALTER runs in the next pass. A pass that ran nothing never pauses, so each pass moves on. An ALTER already started runs to its end.
- `comments` is on the 2026.11.0 row of `install_heavy_tables()` for the preflight warning (`release/migration-long-steps.md`).

## Which code copies or exports whole rows?
- `duplicate_page_f.php` copies a page's comments oldest first with a column list; `parent_id` points at the copy of the comment answered ([[comment-replies]]).
- The privacy export reads `SELECT *` (`includes/fn/privacy_export.php`): the column appears there as a number. Backups dump every column.
- `submit_order.php` (the comment a product adds when it is ordered) inserts without it, so its rows get 0; `add_comment.php` and the copy above name it once the column is there.
- The starter dumps under `data/backups/` stay as they are (`workflow/decisions-made-data.md`); the installer's upgrade adds the column.

## How is the step checked?
- `tests/comment_replies_schema_test.php` (call, label, helpers, pause guards, the runner's pass baseline, heavy-table row).
- Sandbox, MariaDB 10.11 (2026-10-24), `automated_upgrade` from 2026.4.10 run twice (`release/rerun-upgrade-steps.md`): on InnoDB the column went in instantly; on MyISAM INSTANT was refused (1845) and the copy ran; each second run: 0 executed, 91 already in place. MyISAM with 11.0.14's columns also missing and the budget forced to 0: pass 1 ran 11.0.14's four ALTERs and paused before `parent_id`, then one ALTER per pass, the fourth finished; the rerun never paused.
