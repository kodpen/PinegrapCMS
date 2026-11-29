---
name: message-interact-rules
description: The rules interact.php holds for a reaction, a checklist tick and a poll vote or result: deleted and earlier-version messages, who gave a tick after an edit, guests in a poll result's count
---

## Who keeps a tick when a message with a checklist is edited?
- The tick follows its item word for word (`ws_checks_remap_rows()`, pure) and keeps who gave it: `guest_id` and `app_id` are written back where the table has them (`ws_checks`; `ws_task_checks` has neither).
- Before the bug hunt of 2026-11-29 an edit dropped both, so a guest's or an application's tick read as a person's (an application's as its owner's, a guest's as nobody).

## May a tick be given in an earlier version of a cleared conversation?
- No, for every caller: `ws_check_check()` refuses with field `message_id`, as `ws_reaction_check()` does. The panel's action gate refused it already; the API's `POST …/messages/{id}/checks` did not, and now answers 422.

## What happens to a poll whose question was deleted?
- It takes no vote: `ws_poll_vote_check()` answers "That poll could not be found." (the API's poll lookup 404s it before that).
- Closed by hand or by its time (`ws_polls_autoclose()`), it closes without a result line: before 2026-11-29 a deleted poll with a closing time wrote "Poll result: …" or "The poll closed without a vote - " into the channel with an empty question.

## How does a poll result count its voters?
- `ws_poll_result_tally()` (pure): each person by `user_id`, each guest of the room by `guest_id` (a guest's vote has `user_id` 0). Before 2026-11-29 `COUNT(DISTINCT user_id)` counted every guest together as one voter, so "(3 of 2 voters)" could be written.
- A vote for an option no longer listed counts for nothing; a tie lists the options in their order.

Related: docs/memory/workspace/workspace-guest-cleared-room.md, docs/memory/workspace/workspace-polls-api.md, docs/memory/workspace/agent-checklist-questions.md
