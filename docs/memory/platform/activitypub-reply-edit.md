---
name: activitypub-reply-edit
description: An edited Fediverse reply (Update of the Note): which comment it changes, the text only, moderation on a held page, no Edited mark (#16963)
module: activitypub_comments
---

## Which comment does an Update change?
- Architect (2026-12-19, agent channel message 4461): an Update(Note) passes the Create checks and changes only the comment its own note became (`remote_id` and `remote_actor`, the sender); with none it is ignored and opens no new comment.
- The inbox plans it with `pg_ap_inbox_reply_refusal()` (pure, shared with Create; `platform/activitypub-inbox.md`) as `reply_updated`, then `pg_ap_reply_updated($note, $actor, $site)` runs it.

## What changes?
- The text only (`pg_ap_note_text()`), never the name, parent or page. The same text, or none: nothing is done and the comment does not go back to moderation (`pg_ap_reply_edit()`, pure).
- A thread that takes no comments now (off, closed, sign-in required) keeps the words, as `closed` refuses a member's edit.
- Before (#16963), an Update was logged as ignored and an edited reply kept its first text for good.

## Who decides and who is told?
- The save is `pg_comment_own_save()`, the member's own edit (`designer/comment-own-edit.md`), with user 0: the counters and the moderators' bell line follow, no mail; no second path. Then `pg_page_cache_mark_dirty()`.
- A page that holds comments for approval: a published comment goes back to the queue, a waiting one keeps waiting. A page that publishes automatically: it stays published.

## Is it marked "Edited"?
- No. `pg_comment_own_edited()` needs the writer's account and a remote comment has none (`created_user_id` 0); a staff change also writes the last modifier, so a remote edit cannot be told apart without a column.

## Where are the tests?
- `tests/activitypub_inbox_test.php` (the plan and its checks), `tests/activitypub_comments_test.php` (`pg_ap_reply_edit()`, the lookup and the save). Not run against a database.
