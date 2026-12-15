---
name: agent-discussion-follow-delete
description: A deleted message that started a discussion's follow ends it and cancels its request; the panel's follow line and agents redraw on the next look, no reload (issue #15501)
---

## What did it fix?
- Issue #15501. Deleting the message whose `@handle` started a discussion's follow left the follow on, so the agent was asked on every later message. The follow line under the discussion's head and the agents in "People in the discussion" showed a new follow only after a reload.

## When does a delete end the follow?
- `ws_message_delete()` calls `ws_thread_follow_message_deleted($message)` (threads.php) with the row as it was, body kept.
- It ends only for a person's message (`ws_message_by_person()`) in a discussion whose last named agent (`ws_thread_agents_asked()`) is the followed one, while the agent has no `answered` request in the discussion with `message_id` at or after it and no later undeleted person's message names it. The pure rule: `ws_thread_follow_delete_ends()`.
- Then `follow_agent` is set to '' as Stop sets it, but no system line is written: the message is gone as if never sent. Follow again brings the agent back (`ws_thread_follow_last()`).
- The agent's open request for that message (`queued`, `sent`, `running`) is cancelled with `ws_agent_request_cancel()` and "The message that asked was deleted.", and the root message is touched so the bar under it drops "@handle follows this discussion".

## How does the panel learn of a new or ended follow?
- The discussion panel's `ws_sync` look sends `follow`, the key its head shows. When `ws_thread_follow_sync_changed()` finds it differs from `ws_thread_follow_agent()`, the answer carries `thread` (`ws_thread_present()`) and `agents` (`ws_channel_member_agents()`).
- workspace.js puts them on `channel.thread` / `channel.agents` and calls `view.redrawFollow()`: the follow line is replaced in place under the head, and the people drawer's agents block is drawn again (`view.peopleAgents`).

## Where are the tests?
- tests/workspace_thread_follow_test.php: the delete rule, its wiring (delete, cancel, touch), and the sync fields. No database here: a real delete and the panel were not tried on a sandbox.
