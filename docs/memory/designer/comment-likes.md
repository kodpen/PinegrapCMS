---
name: comment-likes
description: A signed-in member's like of a comment on the server (2026.11.0, 11.0.330, PR #15834): who may like, the comment_like.php door, the widget's likes switch, like_count, deletes, export, erasure, API
module: comment_likes
---

## Where is it stored?
- Table `comment_likes` (comment_id, user_id, created_timestamp; primary key comment + member, `idx_user`) and `comments.like_count`, the number a thread shows: `upgrade_2026_11_0_comment_likes()`, step 11.0.330; the shape is `workflow/decisions-made-schema-74.md`. Old comments read 0. `pg_comment_likes_ready()` asks for both.
- Nothing of a visitor who is not signed in is stored.

## Who may like which comment?
- `pg_comment_like_refusal($facts)` (pure, `includes/fn/comment_likes.php`), in this order: `sign_in` (no account), `not_found` (no comment, a panel reply on no page, or a page or thread the member may not read), `off`, `not_published` (pending or scheduled), `own` (the writer, `created_user_id`); '' = may. Unlike follows the same rule.
- `pg_comment_like_facts($id)` fills it for the member signed in now: page view access (`pg_page_view_access()`), the thread check a new comment gets (`pg_comment_thread_verify()` with the comment's own thread), page comments on, `liked`, `like_count`.
- `off` unless `pg_comment_likes_page_decision()`: every comments widget the page reaches that draws a thread has the switch on, at least one is there, no classic comments block (`pg_comments_page_facts()['blocks']`) and not a legacy form item view page. Lists of recent comments and the product questions widget are skipped.

## Which switch turns likes on?
- Key `likes` in the widget row's `system_region_config` (true, '1' or 1), read by `pg_comment_likes_switch()`; a widget without the key takes no like. Option `likes` of `pg_comments_widget_options()`, the panel switch "Likes" and the control: [[comments-widget-likes]].

## How does a like reach the site?
- `comment_like.php`, POST only: `comment_id`, `action` like|unlike, `token`, `send_to`. With `X-Requested-With: XMLHttpRequest`: JSON `{comment_id, liked, count}` (count as text) or `{error, message}` with a status (codes in the file's header); a plain form goes back to `send_to` + `#c-<id>`.
- Order: method, token, request, table, rule, limit, write. A like already there or an unlike of none changes nothing.
- Limit: `PG_COMMENT_LIKE_LIMIT` (30) in `PG_COMMENT_LIKE_WINDOW` (60 s) per account, the firewall's rate buckets (subject `comment_like|<user id>`), rule `rate-comment-like` in the firewall log and `data/firewall.log`; no offence toward a ban.
- `pg_comment_like_set()` writes the row and the count in one transaction; the count is never taken from the request. No e-mail, no notification.
- Not in `pg_page_cache_request_dirties()`: a like does not empty the page cache; a stored page shows the new count after the TTL.

## What keeps the counts right?
- Every `DELETE FROM comments` takes the likes too: `pg_comment_likes_forget_comments($where, $params)` (page deletes in `edit_page.php`, `edit_pages.php`, the recycle bin; a record's thread; a question's answers) or `pg_comment_likes_forget_ids()` (`edit_comment.php`, the API, the Fediverse, the import, the assistants' upkeep). `tests/comment_likes_test.php` counts them: a new delete path must add its call.
- Deleting an account (`pg_user_delete()`) and erasing a person (`_pg_privacy_erase_apply_comment_likes()`) run `pg_comment_likes_forget_user()`: each liked comment's count goes down first, then the rows.
- Duplicate Page names neither the column nor the table: a copied comment starts at 0.

## Where else does it show?
- Personal data export: section `comment_likes` (comment, page, time); inventory row `comment_likes`.
- Site API Comment: `like_count`, read only; `GET /comments` gives it.
- The `[SCHEME]` item: "comment_likes table and comments.like_count".

Related: docs/memory/plans/comment-thread-look-server.md, docs/memory/data/comments-table.md
