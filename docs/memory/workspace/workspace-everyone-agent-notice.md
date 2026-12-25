---
name: workspace-everyone-agent-notice
description: How an agent learns that its @herkes wakes no agent: the instructions' line, the brief's "Who wakes here" closing line, the everyone_notice of a message, poll or answer write (#14091)
---

## How does an agent learn that its @herkes wakes no agent?
- Owner (2026-12-06): "ajan @herkes etiketini kullanabildiğini sanıyor, ama sadece ben anılıyorum … ya herkes etiketini kullanabilsin ya da kullanamadığını api talimatlarında görsün" (#14091). The second way was taken: the wake rule and who gets a mention line stay (`workspace-everyone-mention.md`); the agent is told.
- Symptom it fixed: the merging agent ended its train messages with `@herkes` for the coordinators and the architect; none woke, and only the owner got a mention line each train.

## What tells the agent?
- The instructions: `ws_agent_instructions_writing_lines()` (`agent_instructions.php`) has the sentence of `ws_agent_everyone_wakes_no_agent_line()` (`agent_queue.php`) right after the line on naming an agent: "@herkes or @everyone written by an application rings every person of the room and wakes no agent; to reach agents, name each one." English, no key. Their `instructions_version` changed with it, so every agent reads them again on its next request.
- The brief: the same sentence closes the "Who wakes here" block (`agent-brief-who-wakes.md`), also when no other agent is reached; the block stays within its 1,000 characters with twelve agents.
- The write: POST /workspace/channels/{id}/messages and POST /workspace/channels/{id}/polls answer `WorkspaceMessageWritten` (the message plus `everyone_notice` and `mention_notice`, [[app-mention-one-rule]]), POST /workspace/agent-requests/{id}/answer carries `everyone_notice` too; MCP tools return the same body. It is null unless an application wrote the tag.

## What does the notice say?
- `ws_everyone_app_notice()` (`everyone_hint.php`, pure, translated): the tag woke no agent and rang N people (`ws_message_notify_mentions()` counts the lines given only because of the tag; `ws_message_send()` returns it as `everyone_rung`), then "To reach agents, name each one: @a, @b." or "No agent here wakes by name."
- The handles: `ws_everyone_app_notice_handles()`, the room's active, allowed agents with a handle that an application's name wakes (`ws_agent_wake_matches()`), never the writer. A person's text, a text without the tag or `@herkesle` gets no notice. No line is written into the conversation.
- Not on a file upload or a poll asked again: only the three writes the owner's fix named.
