---
name: bug-hunt-areas-agent-feedback
description: Bug hunt of Right or Wrong on an agent's reply (includes/workspace/agent_feedback.php, its workspace.js part, GET /workspace/agent-feedback, 2026-12-08): the fault fixed, what was read clean
---

## What was read?
- `includes/workspace/agent_feedback.php` whole; `feedbackNode()` in `assets/js/workspace.js`; the panel action `ws_agent_feedback` (`actions.php`); the person's route `ws_api_messages_agent_feedback()` (`api_resources.php`); the agent's route `ws_api_agent_feedback_get()` (`api_agent_requests.php`); step 11.0.218; `tests/workspace_agent_feedback_test.php`.

## What was fixed?
- The agent's `GET /workspace/agent-feedback` listed fewer marks than it should: the query took the newest 100 marks first and only then dropped those in channels the key's owner no longer reads, so an agent whose owner left a busy channel saw a short or empty list though older readable marks existed. Now the readable channels are found first (`ws_agent_feedback_channel_ids()`, `ws_can_read_channel()`) and narrow the query before its limit (`ws_agent_feedback_rows_sql()`, pure, tested).

## What was read clean?
- Who may mark: asker or channel manager, 404 for a reply that is not an answered registry agent's, deleted, or in a channel the person cannot read; 403 for anybody else; 422 for a bad verdict or a reason over 300 characters after spaces are folded.
- One row per reply (primary key `message_id`), the last mark replaces verdict, reason, marker and time; taking back deletes the row; the panel and the person's route answer the same refusals.
- The offer under a reply is null for everybody but the asker and the channel's managers; the reply and the request are in the same channel, so the offer and the writer agree.
- The 7- and 30-day counts (`ws_agent_feedback_tally()`, the grouped query on the cards) both use "marked after now minus the period" and skip deleted replies.
- `feedbackNode()`: buttons are `type="button"`, Cancel closes the reason box without sending, Correct sends an empty reason, a failed send enables the buttons again, the textarea's 300 matches the server.

## What was left, and why?
- Nothing open in this area.
