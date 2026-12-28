---
name: record-likes
description: Plan (owner 2026-12-28, polls 614 and 615, #19378): a signed-in member likes a record once; the count on the record page and in lists, a list ordered by likes; steps RL1-RL4
---

## What is it for?
- A photo contest or a recipe site wants its visitors' favourites. A record can be rated with stars and a list ordered by them (`designer/record-list-order-by-stars.md`), but a record cannot be liked (#19378).
- Owner (2026-12-28): `workflow/decisions-made-product-415.md`; schema `decisions-made-schema-137.md`.

## What holds for every step?
- Built like comment likes (`comment_likes`, `includes/fn/comment_likes.php`), but counted and never kept: no counter column. Measured: 30 ms for a list of 10,000 records with 399,277 likes on MariaDB 10.11; MySQL 8 not measured.
- Who: signed-in members only; a visitor gets a sign-in link. A member's own record (`forms.user_id`) is refused. Staff like as any member, never a record they see only as a staff preview.
- The post names like or unlike, never a toggle, so a double press changes nothing; a record that is not there gets no row.
- A record in a private folder answers as missing (`pg_page_view_access()`, `pg_sw_record_comment_context()`); an open list shows the bare count, as with comments.
- Likes leave with their record (`pg_submitted_form_delete()`, `pg_import_unwrite_record()`, `_pg_privacy_erase_apply_forms()`) and with their member (`pg_user_delete()`, the erasure); a person's export has a section, the inventory a row.
- The door: sign-in, the form token, 30 in 60 seconds an account. It stands in `pg_page_cache_request_dirties()`; visitors see a new count after the cache's time.
- Fediverse likes (`ap_reactions`) stay a number of their own: a remote account is no member's vote.
- Nothing changes on a site until a designer switches it on. The sort field and the token are named `record_like_count`, added to `pg_sw_form_field_wins()` and its JS twin, so a form's own field of a like name keeps its order.

## Which steps? (claim as `[plan:record-likes] RL1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- RL1 (M) `free` Server: the migration step, `get_tables()`, the baseline, new `includes/fn/record_likes.php` and `record_like.php`, the deletes, privacy, page cache. Tests: the refusals, every delete path, the export.
- RL2 (M) after RL1: the record page. Form Item View's switch for likes (off), the action, the token `record_like_count`, the liked state, a form that works without script; `frontend.src.js`, the designer's canvas and panel. Tests: off prints nothing; the PHP and JS twins. Screen and speed check.
- RL3 (M) after RL2: lists. The count on cards, the sort field "Number of likes", the classic list's order as stars have it, `like_count` in the API, read only. Its lines in `includes/fn/forms.php` and `api/schema.php` meet open PRs: `php tools/overlap.php` first.
- RL4 (S) after all, by the architect: the lasting lines to `designer/`, this file deleted.

## What is left out?
- A like button on a list's cards; likes by visitors; following a member and a viewer's filter (#6296, a plan after 2026.11.0).

Related: docs/memory/designer/record-list-order-by-stars.md, docs/memory/platform/activitypub-decisions.md, docs/memory/workflow/decisions-made-schema-74.md
