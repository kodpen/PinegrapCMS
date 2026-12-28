---
name: workspace-polls-api
description: A poll over the Workspace API: GET /workspace/polls/{id} (result, names unless anonymous), closed_at, can_vote past closes_at (ws_poll_vote_state()), the field a refusal names
---

## What does the poll on a WorkspaceMessage carry about its closing?
- `closes_at` (when its time runs out) and `closed_at` (when it was closed, ISO-8601 UTC, null while open; since #2083). `closed` follows `closed_at` only.
- Nothing scheduled closes a poll: the first vote after `closes_at` (API or panel) or a read of its channel (`ws_polls_autoclose()`) does. A poll past `closes_at` can therefore still show `closed: false`.

## When is can_vote true?
- `ws_polls_map()` asks `ws_poll_vote_state($poll, ws_poll_in_past($poll))` (interact.php), the same state `ws_poll_vote_check()` starts with, plus `ws_can_post_channel()`. So `can_vote` is false past `closes_at` before anything closes the poll and for a poll in an earlier version of the conversation (eras.php); the panel card and the API agree with the vote.
- `can_edit` and `can_close` are unchanged: still `!closed` and who the person is.

## Which field does a refusal name?
- All poll refusals go through `ws_api_poll_refused($error, $field)`.
- `message_id`: the poll's message is in an earlier version (`ws_api_poll_or_404()`, so vote, change and close alike).
- `closes_at`: the poll is closed or its time ran out ("The poll is closed.", an agent question "The question was already answered."; 422 `validation_failed`). The vote gets it from `ws_poll_vote_state()`; the change's `ws_poll_edit_check()` gives no field, so `ws_api_poll_refused()` fills `closes_at` for that text.
- `option_ids`: an unknown option or several in a single-choice poll. "You cannot post in that channel." stays 403 `forbidden`.
- An anonymous poll that takes no more votes reads as for somebody who did not vote: `voted` and `mine` false, `my_text` empty (`poll-anonymous-voters.md`).
- A dry run calls the same checks before `api_dry_run_stop()`, so it answers the same status, code and field; only the closing of an expired poll is skipped.

**Why:** the API said `can_vote: true` on a poll past its time while the vote failed, and both refusals were a 422 without a field, told apart only by translated text (#2083).

## What do the routes' texts say of an application's poll?
- `workspace.polls.create`, `.close` and `.again` in `includes/workspace/api.php` (the API page and the MCP tool read them) say it is an agent question: the first answer settles it, `anonymous` and `closes_at` are not kept, `/close` answers 422, `/withdraw` takes it back (#21439, PR #21450). Before, they promised a closing time and a close by the asker's key. Test: `tests/workspace_api_polls_test.php`; the behaviour: `poll-agent-question.md`.

## Does a poll route take a picture?
- Yes, the question's own (#9948): create, update and again take a form part named file or content_base64 with name; update and again also remove_picture. `poll-question-picture.md`.

## How is one poll read by its id?
- `GET /workspace/polls/{id}` (`workspace.polls.get`, `workspace:read`, an MCP tool; #14926), in `includes/workspace/api_channel_reads.php`. Found as the vote finds it (message alive, `ws_can_read_channel()`, `ws_api_channel_or_404()`), but a poll of an earlier version is read as kept (`in_earlier_version` true), not refused.
- Answers `WorkspacePollResult` (`ws_api_poll_result_present()`, pure): question (the message body, tags as tokens), state (`ws_api_poll_state()`: withdrawn, closed, expired, open), counts from `ws_polls_map()`, voters by name, guest flag and Other words only where the poll is not anonymous, whose words stand in the option's `words` without a voter; no user id, picture or the reader's own choice (the message route has those).
