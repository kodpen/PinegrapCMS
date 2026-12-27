---
name: workspace-api-forward
description: Forwarding messages over the Workspace API and MCP (POST /workspace/channels/{id}/forwards): the check shared with the panel, access, whose name it carries, why it is a tool
---

## What does the route do?
- `POST /workspace/channels/{id}/forwards` (`ws_api_messages_forward()`, api_resources.php): `id` is the channel the messages go to, `message_ids` (1-20, one source channel) what is forwarded, `text` the words above them. It writes what the panel's Forward writes (`ws_forward_to_channel()`, forward.php): a new message with a frozen copy of each in `ws_message_forwards`. Answers the new message (201).
- With `note_id` the same route forwards into a note instead (#9767): `api/workspace-api-message-people.md`.

## What is copied?
- `ws_forward_copies()`: each chosen message with words or a file, then the copies it carries when it is a forward itself, as they are kept there. Before, a forward sent on arrived as an empty card. At most 20 messages chosen (`WS_FORWARD_MAX`) and 40 copies in all (`WS_FORWARD_COPIES_MAX`), files of a group counted; more is a 422 on `message_ids`. The dry run's `forwards` counts copies. A note takes the same copies.
- An MCP agent's answer is kept in the asker's name: `ws_forward_words()` names the agent and drops the line naming its tool, in the card, the quote, the note and the API (`sender.user_id` null).
- A direct message and a talk with an assistant have no name: "Forwarded from a direct message", a note titled "From a direct message" (`ws_forward_place()`, `ws_forward_note_title()`).
- Deleting a forward for everyone deletes its copies (`ws_forward_message_deleted()`); deleting the original leaves them.

## Which checks does it meet?
- `ws_forward_to_channel_check()`, called by the panel's `ws_forward_to_channel()` and by the route before `api_dry_run_stop()`: the pick (`ws_forward_pick()`: one channel the person reads with `ws_can_read_channel()`, not deleted, people's or applications' messages), the target (`ws_can_post_channel()`, not archived, no guest room), then `ws_message_send_check()` on the words (length, the person's rate limit).
- Both channels also go through `ws_api_channel_or_404()`, so Claude's key forwards only between channels Claude may be asked in.
- Refusals: target not writable or a guest room 403, the messages or the words 422 on `message_ids` / `text`, tables missing 503.

## Why is it an ordinary write and an MCP tool?
- It changes nobody's words: the copies are frozen as they were, and the new message carries the writer's name like `workspace.messages.create`. So no `ws_api_own_words_only()`, no `ws_api_person_only()`: an application key or an OAuth connection forwards as the application (`ws_api_writer_app_id()`), a team devices session as the person. Scope `workspace:write`, already in `ws_owner_scopes()`.
- Webhook: `ws_message_send()` announces `workspace.message.created` with `channel_id` for a public target; no new event.
- Test: `test_ws_api_messages_forward_route` and the order row in `test_ws_api_rehearsal_stops_before_the_write` (tests/workspace_api_test.php).

## How does a message show its forwarded copies?
- Every message the API answers carries `forwards`, one item per `ws_message_forwards` row in order (#8500): `source_message_id`, `source_channel_id`, `source_channel_name`, `can_open`, `sender` {`user_id`, `name`}, `text` (plain, `ws_plain_text()`), `file_name`, `created_at` (the source's time). The raw body is never given.
- The source message and channel are null when the reader cannot read that channel (`ws_can_read_channel()`, and for Claude's key `ws_claude_channel_allowed()`); the frozen words still show, as in the panel. `can_open` also needs the source not deleted. A deleted message lists none.
- `ws_api_messages_present()` reads the page's copies once (`ws_api_message_forwards_map()`); shapers `ws_api_message_forward_item()` / `ws_api_message_forwards()`, tested in tests/workspace_api_forward_test.php.
- An assistant's reads: `workspace-forward-assistants.md`.
