---
name: workspace-forward-assistants
description: What an assistant or an agent reads of a forwarded message (#21949): the copies' words beside the message that carries them, as data and never as the asker's request
---

## What does an assistant read of a message that forwards others?
- Its own words, then the copies it carries: who wrote each, when, its words and its file's name, as the channel's card shows them (`ws_message_forwards`). A guest's copy says "guest, outside the team".
- Symptom fixed (#21949, PR #21985): a person forwarded a message to a channel and asked an assistant about it there; the assistant was given the forwarder's note alone and answered that it saw no message.
- A deleted message tells no copies. A copy whose source was deleted keeps its words, as the card does.
- The channel the words come from is never named in the told text: a reader of this channel may not know it. Beside the text its number is kept (`from`), as a site's content rules judge a copy by it (`content-rules-private-reads.md`).

## Where is it made?
- `includes/workspace/forward_told.php`, out of the general load, required by each caller: `ws_forwards_told($viewer, $rows)` reads the copies of a whole list in one query (`ws_forward_carried()`).
- `ws_forward_told_beside()` puts them in square brackets after the words of a message told as data. `ws_forward_told_lines()` puts them after a request: one sentence and the block `<<<forwarded messages>>>` (`pg_ai_data_block()`).

## Which reads carry them?
- Pinegrap AI, Claude's brief: `ws_ai_channel_context()` (`read_channel` too), `ws_ai_briefing()` (the request, the message it answers, the message a discussion talks over).
- An agent of the site: `ws_agent_brief()`, and messages that waited together (`ws_agent_waited_brief_lines()`). An MCP server's agent: `ws_mcp_ask_start()`.
- `search_messages` (`forwarded` on a hit that carries some), the recap (`ws_recap_transcript()`), the decisions of an assistant's memory.
- The API: `forwards` on `messages[]`, `decisions[]` and `thread.message` of the channel context, `message.forwards` and `message.reply_to_forwards` of a request, in the shape every message has (`ws_api_message_forward_schema()`, `workspace-api-forward.md`).

## Why are they never part of the request?
- They are somebody else's words. What judges a request (`$request_text`, `state.request`, `ws_ai_request_language()`, the tools and cards chosen by words, "remember this") reads the asker's own words alone. A new read puts the copies beside the request, never into it.
- A forward without a note is a request with no words of its own: the block stands alone.

## How long may they be?
- The copies of one message share the limit of that message's own words. One cut short ends with "… (cut here)"; those with no room are counted ("3 more forwarded messages are left out"). At least 60 characters each (`WS_FORWARD_TOLD_LEAST`).

## What is left out?
- Opening a forwarded file or picture: its name is told, with "kept in the channel it was sent in"; no tool opens it.
- Search by the forwarded words: the people's search reads bodies alone too (`reply-quote-of-forward.md`).

Tests: `tests/workspace_forward_told_test.php` (every read run on a small database by `tests/helpers/forward_told_run.php`).

Related: docs/memory/workspace/workspace-api-forward.md, docs/memory/workspace/workspace-ai-search-messages.md
