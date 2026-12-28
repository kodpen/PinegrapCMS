---
name: assistant-conversations-search
description: The list Conversations' search field, Pin and "Save as note": what a search reads and never finds, how a hit opens, what the note holds, why pressing twice makes one, times
---

## What does the search field read?
- "Search conversations" over the list, and `/resume words`: the names conversations were given and the lines of the person's own talks, by the search box's rule (`search_words.php`: every word, quotes, numbers, İ/ı, a tagged person's name), file names and voice transcripts too. Under two characters nothing is asked.
- `ws_conversations_found()` (`assistant_conversations_search.php`) starts from `ws_conversation_talks()`, the only door. The answer is the list's own (`assistant_conversations` with `query`), each row with `hit`: a line's id and its pieces, marked by the server. A row found by its name alone has no line.
- Found conversations stand by their day, a pinned one too; those of now first.

## What is never found?
- A line deleted for everybody or for the person, a system line, a decision's line under its card, a design's under its answer, and a line that stands in no kept conversation.
- The letters of a tag (`<@user:5>`), and words the person is given otherwise: the five newest found lines of a conversation are read as its person reads them before one is shown.
- A record's name that only a tag in the line gives: the line holds its number, as in the search box.

## Why the index is named
- All talks are one reading: `ws_messages FORCE INDEX (idx_channel)`. Left to itself MySQL walked the primary key, so every message of the site. The newest 20,000 found lines are looked at, then laid over the conversations' spans in PHP; the queries are as many for one hit as for a thousand.
- Sandbox, 1,002 conversations with 20,000 lines (2026-12-27): 76 to 155 ms a search against 29 ms for the list; a word with an i is the dearest (each line is folded).

## How does a hit open?
- `assistant_conversation` with `at_id`: the found line with 15 after it, ringed, in the middle and with the focus; "Show earlier" and "Show later" (`after_id`) read on. The talk behind the list opens to read too, when a line of it was found.

## What does Pin do?
- `ws_channel_eras.pinned_at` of the newest kept part, under the heading "Pinned" on top of the list; Unpin puts it back to its day. That of now has none, as it is no kept row yet. The list is read again and the focus stays on the row's "…".

## What does "Save as note" write?
- A note of My Notes that is the person's alone, shared with nobody: who and when, the words as stored (records stay tags), files by name with their address where the person may open them, one deleted for good as "name — This file was deleted.", documents and proposals by title and state. No quiet and no deleted line. That of now can be saved too.
- Its title is the conversation's name, else its first words without a tag; none give "Conversation with …", so no record's name is frozen in a title.
- A long one is cut at a whole line and says so (`WS_NOTE_MAX`).
- Pressed twice, in two windows or on another day, the note made before is answered ("This conversation is in your notes already."), found by title and same words under a lock; a note or a conversation changed since makes a new one.
- "Open the note" stands above the list and opens a tab of its own: the screen behind may hold something not saved.
- It is the person's own copy: deleting the conversation leaves it, deleting it is done in My Notes.

Tests: `tests/assistant_conversations_test.php`. Related: docs/memory/ui/assistant-conversations-list.md, docs/memory/workspace/assistant-conversations-readers.md, docs/memory/workspace/workspace-text-fold.md
