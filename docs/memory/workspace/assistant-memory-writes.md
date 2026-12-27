---
name: assistant-memory-writes
description: How an assistant writes the three memories: remember, correct_memory, forget_memory, what goes at once and what a card asks, the line with Undo, what the card keeps, the Site Log line
---

## With which tools does an assistant write?
- `remember`, `correct_memory`, `forget_memory` (`includes/workspace/assistant_memory_write.php`), the same for Pinegrap AI and a model assistant. Claude sends the same writes in `changes` of its answer, kind `memory_record` (create, update, delete).
- Each is a change of the kind `memory_record`, through the one proposal gate. Which memory: `mine`, `channel` or `general`, only those the window reads (`assistant-memory-digest.md`), written with `ws_memory_can_write()` of the person asked for. Without the right the tool answers the refusal and there is no card.
- At most three writes a request (`WS_MEMORY_RECORD_WRITES`), corrections, removals and the older kind `memory` counted.
- No chain takes one (`ws_changes_input()`), no application, flow or leave for a job proposes or applies one. The kind `memory` stays: a card that adds to a channel's memory, another channel's too.

## When is it written at once, and when does a card ask?
- `ws_memory_record_goes()` decides from the person's own message of this turn (`ws_memory_record_own_words()`: not an e-mail, not somebody else's line, no quoted block), never from what the model says.
- A channel's and a person's own memory: at once when the person asked in so many words, or said it themselves; else a card asks. So what a page, a file, a record or a customer says is never stored unasked, and an order in it stores nothing.
- "Said it": all but a quarter of the words of the record, compared by four letters, and every number and address stand in the message. What the person only quotes does not count.
- The general memory: at once only when a plain sentence names it and asks (no question, no "not"), and the person said the content; else the card.
- Architect (2026-12-27): once the person's own plans or a record of their memory were read in the conversation (`own_plans_read`, `own_memory_read` of the work file), a place others read is written by a card alone: `ws_request_writes_shared_at_once()`.
- Removing asks for words of removing. The words are Turkish and English; in another language a card asks.
- Not caught: a customer's words pasted without quotes read as the person's own.

## What does the talk show?
- Done: the card's quiet line "Title · Added to memory · yours · text", "Memory corrected", "Removed from memory", with Undo (`ws_memory_record_entry()`); the title is a link (`assistant-my-memory.md`); in a channel and on a task the Workspace's card says the same. Waiting: Add / Correct it / Remove and No; a general one is never taken by "Apply all".
- No decision line is posted, so no record's text stands in a channel's messages or decisions.
- A card of this kind is told to no request whose answer others read, and a person's own to no application without `memory:read` (`ws_memory_record_sees()`): `read_card` and the told turns ask it.

## What does Undo bring back?
- For 7 days, whoever pressed or nobody: `ws_agent_undo_always()`. A new record goes, a corrected one gets its words back, a removed one stands again under its own number with its dates and writer (from the change's `snapshot`). Not where somebody changed it since.
- A record that held a secret leaves none of its words on the card, so it has no Undo (`ws_memory_record_kept()`).
- After the 7 days `ws_memory_sweep()` empties the change of its words: what a person had forgotten is not kept on in a card.

## What does the Site Log say?
- One line a write and one an Undo: the assistant, the person, the record's number and title, added, corrected or removed. Never the text; for a person's own record and a channel's that is not public the number alone (`ws_api_memory_log_line()`).

Tests: `tests/assistant_memory_write_test.php`.

Related: channel-memory-kinds.md, channel-memory-secrets.md, agent-risk-tiers.md, ui/assistant-panel-cards.md
