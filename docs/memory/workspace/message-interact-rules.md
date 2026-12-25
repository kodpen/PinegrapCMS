---
name: message-interact-rules
description: What interact.php allows for reactions, ticks and poll votes, changes and results: deleted and earlier-version messages, who ticked, guest voters, the emoji cap, stale or repeated options
---

## Who keeps a tick when a message with a checklist is edited?
- The tick follows its item word for word (`ws_checks_remap_rows()`, pure; of two equal items each keeps its own tick) and keeps who gave it: `guest_id` and `app_id` are written back where the table has them (`ws_checks`; `ws_task_checks` has neither).
- Before the bug hunt of 2026-11-29 an edit dropped both, so a guest's or an application's tick read as a person's (an application's as its owner's, a guest's as nobody).

## May a tick be given in an earlier version of a cleared conversation?
- No, for every caller: `ws_check_check()` refuses with field `message_id`, as `ws_reaction_check()` does. The panel's action gate refused it already; the API's `POST …/messages/{id}/checks` did not, and now answers 422.

## What happens to a poll whose question was deleted?
- It takes no vote: `ws_poll_vote_check()` answers "That poll could not be found." (the API's poll lookup 404s it before that).
- Closed by hand or by its time (`ws_polls_autoclose()`), it closes without a result line: before 2026-11-29 a deleted poll with a closing time wrote "Poll result: …" or "The poll closed without a vote - " into the channel with an empty question.

## How does a poll result count its voters?
- `ws_poll_result_tally()` (pure): each person by `user_id`, each guest of the room by `guest_id` (a guest's vote has `user_id` 0). Before 2026-11-29 `COUNT(DISTINCT user_id)` counted every guest together as one voter, so "(3 of 2 voters)" could be written.
- A vote for an option no longer listed counts for nothing; a tie lists the options in their order.

## Does a poll of an earlier version close by its time?
- No: the clear itself closes it, without a result line (`channel-clear-closes-open.md`). For one an earlier clear left open, `ws_polls_autoclose()` skips the polls at or below the channel's floor (`ws_channel_floor()`), as the panel's action gate and `ws_api_poll_or_404()` refuse closing them by hand. Before PR #14248 such a poll closed once its time passed and wrote "Poll result: …" into the conversation of now.

## Does a poll of an earlier version offer its asker's actions?
- No. `ws_poll_asker_rights()` (pure, `poll_again.php`) gives `ws_polls_map()` its `can_close`, `can_edit`, `can_withdraw` and `can_ask_again`, all false when the poll's message is in an earlier version (`ws_poll_in_past()`), as `can_vote` already was. The API's poll answer carries the same flags.
- Before the 2026-12-15 bug hunt the box in an earlier version showed Close the poll, Edit, Ask again and Take back to the asker, and each press was refused with "This message is in an earlier version of the conversation, which is kept as it was."

## What does a vote for an option no longer in the poll do?
- It is refused with "That option is no longer in the poll." (field `option_ids`): `ws_poll_vote_choice()` (pure), which `ws_poll_vote()` asks. Before PR #14248 the option was dropped from the choice; with nothing left, the empty choice took the voter's earlier vote back. The API's vote route refused such an id already. The guest page's twin, `ws_guest_vote()`, is issue #14246.

## May a poll change list one option twice?
- No: `ws_poll_edit_check()` refuses a repeated option id (`ws_poll_option_id_repeated()`, pure) with field `options`. Before PR #14248 the later label was written over the earlier, so a voted option could be renamed past the check that keeps it.

## How many different emoji may a message carry?
- Twenty (`ws_reaction_over_cap()`, pure). An emoji already on the message always takes one more person; before PR #14248 the twentieth different emoji closed the message to every new reaction.

Related: docs/memory/workspace/workspace-guest-cleared-room.md, docs/memory/workspace/workspace-polls-api.md, docs/memory/workspace/agent-checklist-questions.md
