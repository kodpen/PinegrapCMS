---
name: agent-activity-hunt
description: Bug hunt of the Agents card's activity block and the token counting and monthly limit behind it (includes/workspace/agent_activity.php): the faults fixed and what read clean
---

## What was read?
- `includes/workspace/agent_activity.php` whole, with its callers for reading: `agents_settings.php` (card, drawer, the deleted agent's close), `settings/workspace_assistants.save.php` (the buttons), `model_agents.php` (`ws_model_kick()`, `ws_model_agent_run()`), `agent_queue.php` (`ws_agent_after_send()`, `ws_agent_knock()`), `eras.php`, `proposals.php`, `agent_shown.php`.

## Which faults were fixed (PR #16815)?
- A failed or cancelled request's words leaked: the pane is open to every Workspace user, and a row of a channel the reader may not read hid the channel's name but still said "@agent could not do it: <the agent's own reason>". Now `ws_agent_activity_shown_row()` empties the error for such a row (also when the channel is gone); a wake in no channel keeps it.
- A failed request whose message was deleted linked to `workspace.php?channel=…&message=<deleted>`. `ws_agent_activity_place()` takes `$message_here`; the block passes false for a deleted message and links to the channel. A message of an earlier version keeps its link.
- Two Ask again posts sent at once both passed the "already asked again" look and queued two requests. The look, the brakes and the insert now run under `GET_LOCK('pg_ws_agent_retry_<agent>_<message>')` (`ws_agent_activity_retry_locked()`).
- A provider figure past INT UNSIGNED (a huge, exponent or summed figure) could wrap to a negative int or make the UPDATE fail under strict SQL mode, losing the answer's tokens. `ws_ai_usage_tokens()` holds each figure and each sum to `WS_AI_TOKENS_MAX` (4,294,967,295); `ws_ai_usage_add()` adds with `LEAST(col + ?, max)`.
- Tests: `tests/workspace_agent_activity_hunt_test.php`.

## What read clean?
- Keys: `agent:1` never matches `agent:12` (exact IN); proposals' `app:<id>` rows are kept out of the counts by `ws_agent_activity_where()`, and the open list cannot show one (proposals are written answered and never change state).
- 7 and 30 days count by `created_at`, rolling seconds from now; the month of the limit by `mktime()` in the site's `TIMEZONE`. A limit of 0 is none; reaching it is enough; the check runs before every step, the `$agent` row read again after each step; the sentence goes through `lang()` and `ws_ai_finish_fail()`.
- Buttons: CSRF by the settings save, the request's own agent read from its row, asker or role 0, status checked again by `ws_agent_request_cancel()`'s WHERE; Ask again keeps the channel's allow list, the brakes, a paused or deleted agent and a kept or deleted message out; Knock now refuses a paused agent and a poll door.
- Token sums with no rows, negative and word figures, the cached part above the whole.

## What was left open?
- Architect (2026-12-19, agent channel note 39): removed `ws_agents_settings_card()` without a form (the block's own `<form>` posting `ws_action` and `request_id`) (`workspace-agent-settings.md`).
- A request created on the month's last day that runs into the next counts its tokens to the month it was made in.
- Seen on a sandbox: the hidden text (a Designer outside the private channel) and the deleted message's link. Not driven: the lock under two posts at once, the LEAST update past the top.
