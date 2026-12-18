---
name: comments-widget-recent-hunt
description: Bug hunt of the recent comments list (kind comments_recent) in Dec 2026: the two faults fixed and what read clean
module: widgets_comments_recent
---

## What did the hunt fix?
- A page in the Drafts folder (a draft, or a page its unpublish time took off the site) was a source for staff: its comments were listed on the live site, linked to a page visitors cannot open. `pg_comments_recent_source_decision()` now refuses it as `draft` right after `binned`, for staff too ([[comments-widget-recent-gates]]).
- `__comment_avatar_url` in a list always drew the letter circle coloured by the name: the rows had no `user_id`. `pg_comments_recent_rows_sql()` now reads `user.user_id` (null once the account is deleted, so the name colours it) and the renderer puts the member's photo in (`pg_comments_widget_photos()`, read only when the tree binds the token), as the thread does.

## What read clean?
- Recycle Bin and archived pages, private folders, sign-in pages, comments off, record gate (form, complete, access, filters) before the LIMIT; a deleted record drops out of the join.
- Published only for `published`; pending only for staff of that page; mine only signed in, bounded by the account's creation. Signed-in answers are never page-cached.
- Links: record pages by `?r=` or pretty address, page sources by name, both with `comments=all&comment=<id>#c-<id>`; a binned page gets no address. Language prefixes are added by the output rewrite.
- A deleted author: `LEFT JOIN user`, the name is the comment's own (`Anonymous` when empty), staff name empty. Dates are `get_relative_time()` in the request language.
- Excerpt: `pg_comments_quote_excerpt()` cuts with `mb_*` at a space, so Turkish letters stay whole. Tokens are escaped once by the draw.

## How was it checked?
- `tests/comments_recent_test.php`: decision rows for a draft (visitor and staff), the rows statement reads `user.user_id`, the renderer fills the photo. No sandbox run.
