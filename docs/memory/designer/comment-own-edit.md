---
name: comment-own-edit
description: The comment writer's own Edit and Delete on the server (CTL5, #15903): who may, the comment_own.php door, what an edit writes, what a delete takes, held edits
module: comment_own
---

## Who may edit or delete a comment?
- `pg_comment_own_refusal($facts)` (pure, `includes/fn/comment_own.php`), in this order: `sign_in` (no account), `not_found` (no comment, a panel reply on no page, a page or thread the member may not read), `off`, `not_own`, `locked`, `closed`; '' = may. Published or held alike.
- `not_own`: `created_user_id` is not the member; a comment without an account never matches. Deleting an account (`pg_user_delete()`) sets its comments' `created_user_id` to 0, so a later account given the same id is not their writer. `locked`: a product's review, a question or an answer (`commerce/product-review-locked.md`). `closed`: the thread no longer takes comments (`pg_comments_allow_new()`).
- `off` unless every comments widget the page reaches has the switch on and no classic block is there: `pg_comment_likes_page_decision(…, 'pg_comment_own_switch')` (the likes rule; its fourth argument names the switch).
- The door asks `pg_comment_own_facts($id)`; the widget asks the same rule for each row ([[comments-widget-own-edit]]).

## How does an edit or a delete reach the site?
- `comment_own.php`, POST only: `comment_id`, `action` edit|delete, `token`, `message` (edit), `send_to`. Order: method, token, request, rule, write.
- With `X-Requested-With: XMLHttpRequest`: `{comment_id, held}` or `{comment_id, deleted: true}`; a refusal `{error, message}` with its status (codes in the file's header). A plain form goes back to `send_to#c-<id>` (edit) or `#software_comments` (delete).
- A signed-in POST empties the page cache (`pg_page_cache_request_dirties()`); no e-mail and no new notification. An edit writes its words (`pg_comment_own_notification_title()`, 256 characters) into the comment's `new_comment` bell line, which would show the replaced words.

## What does an edit write?
- `pg_comment_own_save()`: the message only (trimmed, `\r\n` as `\n`; empty is refused with "A comment is required."), never the name, stars, file or parent; `last_modified_user_id` = the writer, which is the "Edited" mark.
- On a page that holds comments for approval, unless the member may edit the page: `published` 0, no schedule, the record's counters rebuilt, and the id added to the session's `added_comments`, so the writer still sees it awaiting approval.

## What does a delete take?
- `pg_comment_own_delete()`, as Edit Comment's delete: likes, the row (`created_user_id` in the WHERE), its file when no other comment uses it, its notification, `pg_comment_refresh_record_info()`. Replies stay.

## How is it tested?
- `tests/comment_own_edit_test.php`: the rule (red first), the switch, the mark, the text, the door's order and fields, the delete's parts; `comment_likes_test.php` counts the delete's likes call.

Related: docs/memory/designer/comment-likes.md, docs/memory/plans/comment-thread-look-server.md
