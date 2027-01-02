---
name: assistant-memory-writes
description: How an assistant writes the three memories: remember, correct_memory, forget_memory, what goes at once and what a card asks, the line with Undo, the Site Log line
---

## With which tools does an assistant write?
- `remember`, `correct_memory`, `forget_memory` (`includes/workspace/assistant_memory_write.php`), the same for Pinegrap AI and a model assistant. Claude sends the same writes in `changes` of its answer, kind `memory_record`.
- Each is a change of the kind `memory_record`, through the one proposal gate. Memory: `mine`, `channel` or `general`, those the window reads (`assistant-memory-digest.md`), written with `ws_memory_can_write()` of the person asked for.
- Three writes a request (`WS_MEMORY_RECORD_WRITES`), corrections, removals and the older kind `memory` counted. A second correction of one record in one answer adds its fields to the first and counts once; one title kept in two memories is two writes (`ws_memory_record_tool_run()`).
- No chain takes one (`ws_changes_input()`), no application, flow or leave for a job proposes or applies one. The kind `memory` stays: a card that adds to a channel's memory, another channel's too; always pressed (`ask_always`).

## When is it written at once, when does a card ask?
- `ws_memory_record_goes()` decides from the person's own message of this turn (`ws_memory_record_own_words()`: not an e-mail, not somebody else's line, no quoted block), never from what the model says.
- A channel's and a person's own memory: at once when the person asked in so many words, or said it themselves; else a card asks. So what a page, a file or a customer says is never stored unasked.
- "Said it" (`ws_memory_record_said()`; architect, 2027-01-02): of the record's n words, by their first four letters, floor(n/4) may differ, none under four; every number, address and short word of meaning stands in the message. A "not" in only one of the two, and what stood in a question, is not said; after outside words none may, and of two words one begins the other. What is only quoted does not count.
- The general memory: at once only when a plain sentence names it and asks, and the person said the content; else the card.
- Architect (2026-12-27): once the person's own plans or a record of their memory were read in the conversation (`own_plans_read`, `own_memory_read`), a place others read is written by a card alone (`assistant-writes-at-once.md`).
- Architect (2026-12-27): once words from outside the team were read, each memory takes at once only what the person said: `assistant-memory-outside.md`.
- A question of what the memory holds ("What does record 12 say?", "Bellekte … var mı?") asks for no write, and "record", "store", "change" count as verbs only where they are used as one.
- Removing asks for words of removing, in Turkish or English; else a card.
- Not caught: a customer's words pasted without quotes; "not A but B" turned round.

## What does the talk show?
- Done: the card's quiet line "Title · Added to memory · yours · text", "Memory corrected", "Removed from memory", with Undo (`ws_memory_record_entry()`); the title is a link (`assistant-my-memory.md`); in a channel and on a task the Workspace's card says the same. Waiting: Add / Correct it / Remove and No; a general one is never taken by "Apply all".
- No decision line is posted: no record's text stands in a channel's messages.
- A card of this kind is told to no request whose answer others read, and a person's own to no application without `memory:read` (`ws_memory_record_sees()`): `read_card` and the told turns ask it.

## What does the Site Log say?
- One line a write and one an Undo: the assistant, the person, the record's number and title, added, corrected or removed. Never the text; for a person's own record and a channel's that is not public the number alone (`ws_api_memory_log_line()`).

Tests: `tests/assistant_memory_write_test.php`.

Related: assistant-memory-undo.md, assistant-memory-switch-off.md, channel-memory-secrets.md, agent-risk-tiers.md, ui/assistant-panel-cards.md
