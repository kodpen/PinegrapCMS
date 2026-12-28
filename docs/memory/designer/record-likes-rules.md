---
name: record-likes-rules
description: A signed-in member's like of a record on the server: the record_likes table, who may like, the last day (likes_until), the record_like.php door, what removes likes, export, erasure
module: record_likes
---

## Where is it stored?
- Table `record_likes` (form_id = `forms.id`, user_id, created_timestamp; primary key record + member, `idx_user`): `upgrade_2026_11_0_record_likes()`; `pg_record_likes_ready()` asks for it.
- The like belongs to the record, not to a page: two pages that show it give one number.
- The number is counted from the rows (`pg_record_like_count()`); no column keeps it (schema decisions, part 137). A list of 10,000 records ordered by a counting subquery, 399,277 likes in the table: 30 ms on MariaDB 10.11 (2026-12-28); MySQL 8 not measured.
- Likes from the Fediverse (`ap_reactions`) are a number of their own, never added.

## Who may like which record?
- `pg_record_like_refusal($facts)` (pure, `includes/fn/record_likes.php`), in this order: `sign_in`, `not_found` (no record, or a page or record the member may not see), `off`, `ended`, `own` (`forms.user_id`); '' = may. Unlike follows the same rule. Staff like as any member does.
- `pg_record_like_facts($page_id, $record_id)`: the page's view access (`pg_page_view_access()`), then the page's Form Item View (`pg_sw_record_comment_context()`): its access setting and filters. A record staff see only as a preview of one not live answers `not_found`. A classic form item view page takes no like.

## Which switch turns likes on?
- Key `likes` in the Form Item View's `system_region_config` (true, '1' or 1), read by `pg_record_likes_switch()`; a widget without it takes none. The switch, the button and the count: `record-likes-page.md`.

## Until when do members like?
- Key `likes_until` (YYYY-MM-DD, "Likes until" under the switch): `pg_record_likes_ended()`. After it like and unlike answer `ended` (403); a plain form goes back to the record. What the page says: `record-likes-page.md`.
- Architect (2026-12-28): a day in the site's time zone, through its end; empty means no end. The number stays on the page, in lists and in their order. No third state of the switch ("number only"). The API only reads likes.

## How does a like reach the site?
- `record_like.php`, POST only: `page_id`, `record_id`, `action` like|unlike, `token`, `send_to`. With `X-Requested-With: XMLHttpRequest`: JSON `{record_id, liked, count, shown}` (count as text, shown as the page writes it, '' at none) or `{error, message}` with a status (codes in the file's header); a plain form goes back to `send_to`.
- Order: method, token, request, table, rule, limit, write. The action is named, never a toggle; a like already there changes nothing (`INSERT IGNORE`), and the row is written from the record's own, so a deleted record gets none.
- Limit: that of comment likes, 30 in 60 s an account, in a bucket of its own (`pg_like_throttled()`, rule `rate-record-like`).
- Not in `pg_page_cache_request_dirties()`: a stored page shows the new count after the TTL. A signed-in member's page is never stored.

## What removes likes?
- `pg_record_likes_forget_records()`: `pg_submitted_form_delete()`, `pg_import_unwrite_record()`, `_pg_privacy_erase_apply_forms()`. A new place that deletes records must add its call; `tests/record_likes_test.php` lists them.
- `pg_record_likes_forget_user()`: `pg_user_delete()`; a personal data erasure deletes by `user_id` (its entry `record_likes`). The export has a section `record_likes` (record, form, time).
- `pg_record_likes_forget_own()`: a record given to an account loses that account's own like (`likes-contest-hunt.md`).
- Merging contacts moves no account, so likes stay.

Related: docs/memory/designer/record-likes-page.md, docs/memory/designer/record-likes-lists.md, docs/memory/designer/comment-likes.md, docs/memory/designer/record-list-order-by-stars.md
