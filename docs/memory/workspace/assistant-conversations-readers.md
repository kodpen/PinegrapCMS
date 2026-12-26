---
name: assistant-conversations-readers
description: The readers of a person's conversations with their assistants over all their talks: the list and its pages, the parts as spans, the name, the one of now, whose it is
---

## Where are the readers?
- `includes/workspace/assistant_conversations.php` (#21329), not in `bootstrap.php`: the caller, with the module loaded, takes it by `require_once`. The screen: `ui/assistant-conversations-list.md`.

## How is a conversation named?
- By its key: `12` is the kept one with that `ws_channel_eras` row (the newest part of a continued one), `now-7` the conversation of now of talk 7. Every function takes either; anything else reads as "not there".
- The one of now has no row, so no name and no pin.

## What does each function take and give?
- `ws_conversations($viewer, $before = '')`: `now`, `rows`, `next`. `now` holds the conversation of now of each talk that has a line or continues one, the last written first, on the first page only. `rows` are 30, pinned first, each group newest first by its last line; `next` goes back in as `$before`, '' at the end.
- `ws_conversation($viewer, $key, $request = null)`: one such row, or null.
- A row: `key`, `now`, `talk`, `assistant`, `assistant_name`, `title` ('' when its person wrote no word: the screen says "Conversation"), `place` ("Orders"), `lines`, `from`, `at` (its last line's time; that line gone, when it was put away), `pinned_at`, `parts`. Lines and `from` are of all its parts, the rest of the newest.
- `ws_conversation_parts($viewer, $key, $request = null)`: the parts, oldest first: `era` (0: now), `talk`, `first`, `last`, `assistant`. A reader of lines asks `channel_id = talk AND id BETWEEN first AND last`; an open part's `last` is the largest id. No parts: read nothing.
- `ws_conversation_name_now($viewer, $channel)`: the name `ws_talk_new()` keeps it under.

## Whose is a conversation?
- Its person's alone. `ws_conversation_talks()` is the one door: the person's own talks, each through `ws_talk_can_read()`. A key handed in is looked up only inside them; an administrator, an application's key and a person without "May use assistants" read nothing. A talk whose assistant is switched off is closed as the talk is; a removed model assistant's stays readable.
- While an assistant works on a request the person's name opens nothing. The caller hands in the `ws_ai_requests` row as the database holds it: it opens only while it is open and asked by this person in their own talk, never one asked in a channel.

## How are the parts linked?
- `continues_id` counts only to a lower id, so no chain can turn round. A part that is gone or not in the person's talks ends the walk.
- A part that another continues, or that a talk's `ws_channels.era_continues` names, is no row of its own.
- Whoever writes the link: `pinned_at` is read from the newest part, so the new row takes it over from the one it continues; a key may name a part already continued (an old tab), and continuing it again would give two rows that share it.

## How is the name made?
- The first 80 characters of the person's first line on one line, tags as names, else its file's name. A row without one reads it the same way, one query for the page. The newest part that has a name gives it.
- A first line that holds a tag is kept without a name: each read says the record as its reader may see it that day.

## Why a key for the next page, and what does a page cost?
- `next` is the group and the last line's id of the last row (`pinned-120`, `kept-120`), the pinned the first group of one order. Line ids grow over all talks and a line belongs to one conversation: the days stand in order, and one put away or deleted between two pages moves none.
- MariaDB, two talks: 9 queries whatever the number, two more once one is continued, one more a further talk; about 10 ms and 12 KB with 1,000.
- Before the schema step every kept conversation stands alone, none pinned.

Tests, with two people: `tests/assistant_conversations_test.php`. Related: docs/memory/workspace/assistant-talk-told.md, docs/memory/workspace/assistant-talk-overview.md
