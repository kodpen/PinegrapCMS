---
name: bug-hunt-areas-poll-parts
description: Bug hunt of poll option parts, the question picture, take back and ask again (poll_parts/again/picture.php), 2026-12-08, #14401: three fixes, clean, left
---

## What was looked at?
- `includes/workspace/poll_parts.php`, `poll_again.php`, `poll_picture.php` whole; in `interact.php` (read only) `ws_poll_create()`, `ws_poll_edit_check()`, `ws_polls_map()`, `ws_poll_vote()`, `ws_poll_close()`, `ws_polls_autoclose()`; the panel actions `ws_poll_withdraw` / `ws_poll_again`; the API routes withdraw and again; `pollNode()`, `pollOptionText()`, `pollAskerItems()` and the New poll form's `collect()` in `workspace.js`.

## What was fixed in #14401?
- A poll past its `closes_at` that no read had closed yet (`closed_at` 0) could be taken back over the panel or `POST /workspace/polls/{id}/withdraw`, and asking it again took it back too: its result was never written. `ws_poll_open_now()` / `ws_poll_expired()` (pure): the take-back refuses it ("The poll is closed."), the write's SQL keeps the rule, ask again closes it with its result (`ws_poll_close()`), the API dry run's `withdraws` follows.
- Asking again over the API or `tools/ws_poll.php again` without options carried an option's picture whose message had been deleted; `ws_poll_parts_store_check()` then refused the whole ask-again with "The picture of an option must be a picture posted in this channel." The carried options drop the pictures no longer posted (`ws_poll_parts_keep_pictures()`, `ws_poll_parts_posted_pictures()`), as the box already shows none.
- The question's picture could be replaced or removed on a poll in an earlier version of a cleared conversation, which is kept as it was (`POST /workspace/polls/{id}` with `remove_picture`, or the form). `ws_poll_picture_change_refusal()` takes `$in_past` (`ws_poll_in_past()`).
- Tests: `tests/workspace_poll_again_test.php`, `tests/workspace_poll_picture_test.php` (red first).

## What read clean?
- Links (http/https only, three, label falls back to the address), the folded-label and two-to-ten rules, one "Other" and one Recommended, the "Other" words check and its 255 cap, the box drawing every part as text nodes (no HTML from a description, a link label or a voter's words), the edit keeping stored parts under what is sent, the question picture's checks, kept-file carry and discard on a refused message, the asker rule for people and applications.

## What was left, and why?
- `ws_polls_map()` gives `can_withdraw` from `closed_at` only, so a poll past its time could show Take back for a moment; the channel's read closes it first (`ws_polls_autoclose()`, ten at a time) and the action now refuses. `interact.php` was read only in this hunt.
- `ws_poll_close()` writes `closed_at` without `withdrawn_at = 0` in its WHERE: a take-back and a close at the same second could both land. `interact.php`, read only.
- The API can ask again a poll already asked again; the newer poll then stays open beside the newest. The panel hides Ask again there. Whether the API refuses it is a behaviour choice, not taken here.
