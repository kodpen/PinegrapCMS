---
name: comment-counters-recount
description: Upgrade step 11.0.33 (data only) counts the comments of form records on designed pages again: two walks that read from the database which records are still wrong, a time pause, no marker file
---

## Why is there a recount step?
- Until moderation rebuilt `submitted_form_info` from the comment's own item ([[comments-moderation-counters]]), `edit_comment.php` and the API keyed the rebuild on page type 'form item view'. A page built in the visual designer that shows records is 'standard', so released sites keep counts at 0 or too high and a stale newest comment there.
- `upgrade_2026_11_0_comment_record_counts()` (`includes/migrations/2026.11.0.php`, label 11.0.33, called right after 11.0.31) rebuilds every such pair once. No schema change, no changelog line of its own.

## Which pairs does it rebuild?
- Walk 1: every (page, record) with comments of item type `submitted_form` and item id > 0 on a page whose type is not 'form item view'. Pages from `SELECT DISTINCT comments.page_id`, then each page's records in batches of 500 through idx_thread's (page_id, item_type, item_id) prefix.
- Walk 2: counter rows of such pages that still count comments (`number_of_comments` or `newest_comment_id` > 0) for a record with no comment left there (NOT EXISTS): its last comment was deleted, so walk 1 never meets it. Batches of 500 after the last pair reached.
- Each pair goes through `pg_comment_refresh_record_info($page_id, 'submitted_form', $item_id)`: true counts as rebuilt, false as failed (logged; the pair is fixed by its next comment or moderation). Classic record pages are left alone: their counters were kept right.

## What tells the step that it is done?
- The database alone (#20900, #20901). Each batch of 500 records is read with its true count, its newest comment and what its counter row says; only a pair that differs, has no row or has more than one is rebuilt. A run that finds none is done.
- There is no file. Until then a done marker in `data/temp` was believed for ten minutes: a dump restored in that time and updated again kept every count at 0. A place in a file says the same wrong thing about the records before it, so none is kept either.
- A later step that pauses runs the version again from its first step: the recount then only reads. A rerun on a dev DB needs nothing deleted.

## How does it pause on a big site?
- After each rebuilt pair: `install_pass_seconds() >= install_pause_budget()`, then `install_pause()`. The next pass reads from the start, skips what is right and goes on with the rest. Not `install_pass_spent()`: the helper's `db_q()` statements do not raise the runner's count.
- Every pass that pauses has put at least one pair right, so the passes end. When the step's own time reaches the budget with no pair rebuilt (each one failed) it stops trying, notes how many could not be counted and lets the version go on.

## What does the operator see?
- One note: how many form records were counted again (and how many could not be), or that every count is right. A pass that pauses notes how many it counted. An out-of-date `includes/fn/comments.php` gives a skipped note asking to upload the files again.

## How was it checked?
- `tests/comment_record_recount_test.php` runs the step in child PHP processes on a site in memory (whole, paused, restored, failing); `tests/comment_record_counters_in_place_test.php` cuts the row's rebuild at every write.
- Sandbox, MariaDB 10.11, a real 2026.4.10 site updated (2026-12-25, #20930): killed before each of the step's 66 writes and run again, killed while pausing, restored and updated again at once: always the table of an uncut run.
- 100,000 records with 200,000 comments: 45 s (39 s before), cut into passes; a pass with nothing wrong takes 1.5 s.
- Trap met there: the newest comment asked record by record (`ORDER BY created_timestamp DESC LIMIT 1` in a subquery) made MariaDB read the whole page's comments for each record, 96 s a batch. A batch is read with one grouped query over its record range.
