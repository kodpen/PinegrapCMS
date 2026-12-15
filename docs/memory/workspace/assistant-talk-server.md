---
name: assistant-talk-server
description: A person's talk with an assistant on the server: the channel kind assistant (step 11.0.323), the row found or made, the read/post gates, the action classes, every reader that leaves it out
---

## What is a talk with an assistant?
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`): a person has one private talk with each assistant. Kept as the schema answer says (`workflow/decisions-made-schema-67.md`): a `ws_channels` row of kind `assistant` whose one member is the person and `created_by` is the person; its lines are `ws_messages` rows (`includes/workspace/assistant_talk.php`).
- `ws_channels.assistant` names the assistant by the tags of `ws_ai_requests.agent`: `ai` (Pinegrap AI), `claude` (Claude); `ws_talk_assistants()`, any other tag is refused. No name, topic, owner, department or contact.
- Step 11.0.323 also adds `ws_channels.assistant_compact_tokens` (0 the default limit), `ws_messages.asked_place` (the screen or record a line was asked from), `user.use_assistants` ("May use assistants", 1 for everybody after the step) and `ws_assistant_memory_choices` (channel, person, assistant: may it remember their talk there).
- `ws_talk_ready()` keeps the code silent until the step has run.

## How is the row found or made?
- `ws_talk_open($viewer, $assistant)`: `ws_talk_ids()` finds the person's rows for that assistant, oldest first; none, it makes one with the person as `member`, notify `all`. Two made at once keep the lower id; the other is deleted while it holds no line.
- Refused with a sentence (`ws_talk_open_refusal()`): an unknown tag or before the step, a person out of the team or with "May use assistants" off, the assistant switched off (`ws_ai_enabled` / `ws_claude_enabled` on `config`, `ws_talk_assistant_on()`).

## Who reads and writes it?
- `ws_can_read_channel()` asks `ws_talk_can_read()` (in `access.php`, which the panel frame loads without the module): its person, of the team, while "May use assistants" is theirs and the assistant is on; no application; over the API only the person's own session in a route that opened `ws_talk_api_reach()` (no route opens it yet). Never an inspection.
- `ws_can_post_channel()`: its reader while not archived. `ws_can_manage_channel()`: false.
- Actions: `ws_assistant_talk_action_classes()` is the direct message's list with calls and Forward made `item`. Only `message` answers; the rest, and an action not classed, say "A talk with an assistant takes messages only." (`ws_action_channel()`, and before the switch of `ws_handle_action()`). Forwarding into a talk is refused in `ws_forward_to_channel_check()` too.
- "/" offers `/search` and `/help` only (`ws_assistant_talk_commands()`).

## What never reads one?
- Every reader of `ws_channels` is classed in `tests/workspace_mail_room_hidden_test.php`: lists, sidebar, `#` search, name-taken, first channel, timeline, calendar, notice count and Mark all as read leave it out by name (`kind NOT IN (…, 'mailbox', 'direct', 'assistant')`).
- `ws_api_channel_or_404()`, scheduled messages over the API and the channel export answer not found; Today skips it; `ws_agent_reach_rows()` gives no agent; Pinegrap AI's list_waiting reads none of its lines.
- `ws_direct_event_quiet()` drops its events: no webhook, flow start, scheduled action or outside target.
- Inbox lines over the API: a key or a connection passes over a talk's lines, and the person's own session too but in a route that opened the talk's reads (`ws_api_inbox_reach_where()`, `ws_api_direct_inbox_rows()`), so they are never marked read as out of reach.
- Files: only its person opens them; its folder "Assistant <id>" is dropped from the File Manager for everybody else. A notice's place reads "Assistant".

## What is left to the later steps?
- Asking, the answer and the place a line carries: `assistant-talk-ask.md`. The answer raises no inbox line; the bell once while the asking panel is closed comes with the panel (AT4). The screens with AT4-AT8; the API route that opens the person's reads, when one is added.
