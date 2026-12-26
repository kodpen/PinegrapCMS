---
name: comment-list-paging
description: The Comments list (view_comments.php) reads its rows from the server a page at a time: source, rights on every batch, search, Select all, the zero date trap, figures
module: comment_list, comment_list_edit
---

## How does the Comments list read its rows?
- On the list table driver (`list-table-driver.md`): 100 rows, the rest as the list scrolls. `pg_comment_list_source()` (`includes/fn/comment_list.php`) serves the screen, `list_table_rows`, the export and Delete Selected. Before, every comment was in the page: 3,200 took 7 to 8.5 seconds to open (#21093, PR #21151).
- The driver's query picks ids over `comments`, `page` and `user`; `pg_comment_list_rows()` then reads the whole records of the batch with `pg_comment_list_sql()` and a list of ids, so what a comment is written under and its answers are worked out for the batch alone.

## Who sees which comments?
- The source is the gate, asked on every batch: role below User, or a User with a folder to edit (`no_acl_check()`). A User's folders (`get_folders_that_user_has_access_to()`) are in the condition, so the count and Select all hold the same rows; `check_edit_access()` is asked again for the folders of a batch.

## What does the search box find?
- Every comment, not only the rows read: name, the whole message (the cell shows 84 characters), what it is written under (else its page), the signed-in name; and by their words the stars, Verified purchase, the question and answer badges, In the Recycle Bin, Anonymous. Not the dates.

## What does Select all mean here?
- All comments of the filter and the search, read or not. The source gives no `created`: an imported comment keeps the day it was written, so the highest id counted (`up_to`) is the bound (`list-table-select-all.md`).
- Delete Selected reads it with `pg_comment_list_selected_ids()`; more than 10,000 is refused. Comments picked one by one are read without the filters, so a question answered meanwhile is still deleted.

## Why does At a Scheduled Time sort by a CAST?
- MariaDB answers `IS NULL` with true for `0000-00-00 00:00:00` in a NOT NULL date column, and the next batch asks `< ? OR … IS NULL` (`pg_list_table_keyset_where()`): sorted descending, the comments without a schedule came again in every batch, without end (seen on 10.11, not on MySQL 8.4). A paged list that sorts by such a column with zero dates needs `CAST(… AS CHAR)`.

## What did it cost before and after?
- Sandbox, opened at 1440 px, MariaDB 10.11: 20 comments 0.26 s, now 0.23 s; 3,200: 8.5 s, 7.0 MB, 65,600 elements, now 0.34 s, 0.39 MB, 3,300; 20,000: 80 s, 42.7 MB, 403,000 elements, now 0.34 s. Queries 42, now 44. MySQL 8.4 opens 20,000 in 0.44 s.
- 20,000 comments: a next batch 16 ms, a search 80 to 450 ms, on both servers.

Test: `tests/comment_list_paging_test.php`.

Related: docs/memory/ui/list-table-quick-edit-comments.md, docs/memory/data/comments-list-answer-count.md
