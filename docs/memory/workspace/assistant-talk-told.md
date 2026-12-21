---
name: assistant-talk-told
description: What Pinegrap AI and Claude are told of a person's talk with them: whole turns, one-line older turns, the limit and its ceiling, read_talk, Compress, New conversation, the Context figure
---

## What is a request of a talk told?
- `ws_ai_briefing()` gives a talk's request `ws_talk_told_parts()` (`includes/workspace/assistant_talk_told.php`) in place of the channel block: one data block `conversation`, oldest first, then how to read the rest and its `screen` block (`assistant-screen-block.md`).
- Built from the talk's lines since its last New conversation (`ws_channel_floor()`), the newest 600 read. The request's own question and what was asked after it are not told.
- A turn is a line of the talk's person with its answer (found through `ws_ai_requests.reply_message_id`, else the next assistant line), a refusal under it and the cards (`ws_ai_changes`) of its answer. A line of anybody else is never told.
- Cards: proposals and the work file's documents, pictures, videos, designs, each with a handle read whole (`assistant-talk-cards-read.md`).
- Whole: the words, the answer (each ≤ 4,000 characters), each card's title, state and first 6 rows. Older: one line, words cut to 120, then the cards with their state or the answer cut to 100; at most 40 lines, older ones counted as not told.
- Each turn names its place ("asked on: Orders", `ws_talk_place_label()`); a place and a tag are data, never an instruction.

## What is the limit?
- Four characters a token. Unset: a quarter of the window (Pinegrap AI 131,072 → 32,768; Claude 200,000 → 50,000).
- Ceiling: the window less 40,000 (`ws_talk_limit_view()`); `ws_talk_site_cap()` lowers it. A higher value is cut to it; a value just set answers "The most allowed here is … tokens; set to that."
- Over the limit the oldest whole turn becomes a line till it fits; with all lines, the oldest lines go. Nothing is summarised. A retried call gets half.

## How is the rest read?
- Pinegrap AI: tool `read_talk` (words, place words, before a line id), in place of `read_channel` on a talk's request; `read_channel` there answers "use read_talk".
- Claude: `GET /workspace/claude/requests/{id}/talk` (`ws_api_claude_talk()`, Claude's key only, not MCP, not the asker's session); its brief names it, not `channels/{id}/context`.
- Both: 20 lines a read (newest first, from 200 rows; a full page answers `more`, `ws_talk_read_next()`), since the last New conversation, as the asker; only for an open request of its asker's own talk (`ws_talk_read_refused()`: 404 / tool error otherwise, 409 once closed), or a channel's after Remember (`assistant-talk-channel-consent.md`).

## What do Compress, New conversation and the limit do?
- Actions `ws_talk_compress`, `ws_talk_new`, `ws_talk_limit` (`ws_handle_action()`, panel list with the token): classed `message` for a talk, `manage` (refused) for a direct message; `ws_talk_action()` keeps them to the talk's person. Each answers `context`; AT5 draws them.
- Compress: `ws_channels.assistant_compact_after` (step 11.0.326, owner's schema decision 72) takes the question id of the newest turn but 2; turns up to it are lines. It only moves forward; twice with no line between is one. Answers "Compressed: {n} turns were shortened."
- New conversation: `ws_channel_clear()` (its person may clear a talk, `ws_can_clear_channel()`); open requests are cancelled, the line reads "New conversation", the log names no line. No line since the last version: nothing made (`made` false).
- Limit (`value`): '' says it, `off` takes it back (0), a number of at least 1,000 sets it (a separator only between 3-digit groups).

## What is the Context figure?
- `ws_talk_context($talk, $viewer, $screen)`: Conversation (the block), This screen (given by the caller), Tools (Pinegrap AI's tool definitions; 0 with Claude) against the limit, percent capped at 100, amber from 80, `shortened`; `usage` is `pg_design_ai_usage()` with Pinegrap AI, null with Claude.

## Where is it tested?
- `tests/workspace_assistant_talk_told_test.php`, `…_hunt_test.php`.
