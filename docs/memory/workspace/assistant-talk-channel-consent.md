---
name: assistant-talk-channel-consent
description: A channel's first naming of Pinegrap AI or Claude: the card only the writer sees, the held request, the choice kept, Channel info's group, what a channel request is told and reads
---

## When is a person asked?
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`): an assistant named in a channel keeps to the channel unless the asker lets it remember their history there.
- Owner (2026-12-27): "Remember" holds while a guest reads the channel too; contact values from the asker's past are left out there (`assistant-past-address-mask.md`).
- On `ws_send` only, after the message is posted: `ws_talk_channel_hold()` (`includes/workspace/assistant_talk_channel.php`) holds an assistant named in the line (`@ai` / `/ai` / its tag; `@claude` / `/claude`) that would be asked here (ready, allowed in the channel), when the writer may use the assistants, has a talk with it that holds a line (`ws_talk_has_history()`) and has no choice for this channel.
- A held assistant goes to `ws_message_ask_assistants()` as held (its `$held`), so nothing queues it and, in a discussion, the line neither sets the follow nor asks the followed one; Remember sets the follow once it queues the line (`assistant-talk-channel-hunt.md`). The answer carries `memory_ask`, one card a held assistant.
- Not held: an MCP server's alias (Pinegrap AI with that server's tools), an application agent, a model assistant, a reply to an answer without the name. The API, a voice message, a scheduled message and an edit ask as before, with no card and without the talk.

## What does the card do?
- Drawn by `memoryAsk()` in `workspace.js` as a `ws-ephemeral ws-talk-ask` box right under the writer's message, kept for the visit (a redraw puts it back): "Only you can see this", the question, Remember (fill), Do not remember (quiet), "Asked once for this channel."
- A press sends `ws_talk_memory_choose` with the message: the choice is kept, then `ws_talk_held_ask()` queues that message's request (the writer's own message there, still naming the assistant, once, under the lock `ws_talk_held_lock_name()`).
- No timer: a card never answered leaves that message unasked; the next naming shows a card again.

## Where is the choice kept and changed?
- `ws_assistant_memory_choices` (channel, person, assistant; `remember`, `chosen_at`), step 11.0.323. A discussion's choice is its channel's (`ws_talk_choice_channel()`); a direct message keeps its own; a talk has none.
- Channel info, group "Assistants and my history" (`drawTalkMemory()`, action `ws_talk_memory_list`): one row an assistant the channel can ask, "May remember my history", a `pg-switch` saved at once through `ws_talk_memory_choose`; under it "Only your own history; nobody else's is ever read."
- Both actions read and write the viewer's own rows only (no person is taken from the request); classed `message` for a direct message, `item` (refused) in a talk.

## What is a channel request told, and what may it read?
- The channel's lines as always. After "Remember" also `ws_talk_channel_told_lines()`: the talk exists, how to read it, and that asked about it the assistant reads it and answers from it, a public channel being no reason to refuse (#22191); for any other request it decides itself whether to look. The talk itself is never put in.
- `ws_ai_answer_readers_rule()` then names the talk as given too (`assistant-answer-readers.md`).
- Pinegrap AI gets `read_talk` beside `read_channel`; Claude's `GET /workspace/claude/requests/{id}/talk` answers for it. Both resolve the talk with `ws_talk_channel_read()`: the request asked by a message the asker wrote, their choice "Remember" for the channel, their own talk with that assistant (`ws_talk_ids()` of the asker), the request open (`ws_talk_channel_read_refused()`).
- The person's memory and own plans are never read for an answer in a channel: `assistant-own-memory-stays.md`.
- Another person's talk is never told or read, whatever anybody chose.

## Where is it tested?
- `tests/workspace_assistant_talk_channel_test.php`.
