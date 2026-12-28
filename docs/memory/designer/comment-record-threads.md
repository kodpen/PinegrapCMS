---
name: comment-record-threads
description: An article that moves to another record page keeps its comments, watchers and views: which pages' threads a record page shows beside its own, to whom, replies, mails, counts, doors (#19424)
module: comment_record_threads
---

## Which comments does a record's page show?
- Its own thread, and those written on record pages of the same form that no longer show the record AND that this visitor may open. A page that still shows the record keeps its thread to itself: a story and its editors' desk stay apart with nothing to set.
- A comment stays on the page it was typed on; a reply too, its parent kept. Moving back or on loses nothing.
- Before #21369 they were gone from the new page and its views began at 0.

## What is "no longer shows"?
- The page's rule about the record, not the reader's luck: every record view of the form on the page keeps it out (state `rows`) by its filters without those that compare the person reading (`pg_comment_record_refuses()`). A filter that cannot be read counts as still showing.

## Which page takes the comments of a page the record left?
- One with a filter of its own about the record (`pg_comment_record_takes()`). One without (a desk that shows every record) keeps its own thread alone, unless it is the only live page that shows the record: a site that gave up its filtered pages for one loses nothing.
- Limit: a desk with a filter of its own (Status) does take them, for who may open the left page.

## Who may read a left page's thread?
- `pg_comment_record_opens()`: the folder, the record view's access setting and its filters on the reader. The page is live and its comments are on. Search index, Preview, SEO pass, e-mail: only what everybody may open.
- Staff rights (waiting comments, Edit) are asked of the page each comment was written on (`pg_comments_viewer_on()`).
- The page cache keeps no page drawn with a closed page's thread.
- A reply whose parent the reader may not see stands alone, no name or quote; e-mails and the Fediverse name such a parent only while everybody reads its page (`pg_comment_parent_told()`).

## What does an ordinary record cost?
- No query more: the other pages come with the record's own row (`pg_comment_elsewhere_sql()`, from the counter rows). Sandbox 2026-12-26: 150 queries and 61 ms before and after for a guest with 3,000 comments on one page.

## Which numbers are shown?
- `^^number_of_comments^^` on the page and on list cards: what this visitor sees, reckoned only for a record with comments on another page; else the stored counter.
- `^^number_of_views^^`, its order and `recent_views`: added up over all pages of the form (`pg_record_views_sql()`), no condition.
- A copied page brought copies of the comments: two alike (writer, name, words, second) are shown and counted once.

## Who is mailed?
- The watchers of the page the comment stands on and of pages that no longer show the record, each person once, only who may open the comment's page. A comment left behind and published later also asks that a page showing the record opens to them.
- Stopping removes the person's rows on all of these pages. The number and the managers' list count pages the visitor may open.

## Who else asks it?
- `add_comment.php`, the classic comments block, `add_or_remove_watcher.php`, the like and own-edit doors, the panel's Go To Comment link. Approving (panel, API) mails by the same function.
- An attachment: a twin in `includes/record_files.php` (`pg_record_file_page_view_refuses()`), as `get_file.php` runs without `functions.php`.

## What is left?
- A list's order by comments and its newest comment fields read the detail page's own counter. Recent comments lists read their source pages alone. `GET /comments?page_id=` lists what was written on that page.
- "Not published if a new one is added first" looks at the scheduled comment's own page.

Tests: `tests/comment_record_threads_test.php`.

Related: docs/memory/designer/record-view-moved-record.md, docs/memory/designer/comment-replies.md, docs/memory/designer/comments-watcher-mail.md
