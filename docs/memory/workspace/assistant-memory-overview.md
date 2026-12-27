---
name: assistant-memory-overview
description: The three kinds of lasting memory for assistants and MCP agents (a channel's, a person's, the general one), start here: why, the rules, which file holds what, ME1 to ME10 with PRs
---

## What is it, and why?
- Owner (2026-12-26, `workflow/decisions-made-product-405.md`): an AI called over MCP or as a channel's assistant reads the part of the site's memory it may reach, adds to it and corrects it, so a site's lasting facts are not carried into every request again, a talk has a lasting memory, and an MCP agent learns the site from it. "Geliştirmek sende."
- All of it came before the 2026.11.0 release. No new table and none renamed: the records stay in `ws_channel_memory` (columns: `workflow/decisions-made-schema-129.md`).

## Which rules hold in every part?
- A channel's memory: read by who may read the channel and by the assistants answering in it.
- A person's own (`user_id` set): that person and an assistant working for them, in private windows and over MCP with their own key. Never read for an answer in a channel; no administrator reads another person's.
- The general one (`channel_id` 0, `user_id` 0): read by everybody who may use assistants; written by roles 1 and 2 and its keepers.
- One function refuses a password, a token, a key or a card number in every kind, and an e-mail address or a phone in the channel's and the general one. The refusal names the kind of thing, never the value.
- A record reaches an assistant as a note of the site, as data: it grants no permission. Text read from a page, a file, a record or a customer's message is never stored on the assistant's own motion.
- A channel's or a person's memory is written at once, with the line "Added to memory" and Undo; the general one by a card a person answers, unless the person asked in so many words in that turn.
- A model assistant is let in only with its passed test, an application by the permissions memory read and memory write. The visitor's chat assistant reads none of the three.

## Which file holds what?
- `channel-memory-kinds.md`: the kinds and their gates (ME1, #21653). `channel-memory-secrets.md`: what never enters (ME2, #21748).
- `assistant-memory-digest.md`: what an assistant is given (ME3, #21733). `assistant-own-memory-stays.md`: a person's memory stays in their own talk (ME3b, #21879, #22039).
- `assistant-memory-writes.md`: remember, correct, forget (ME4, #21880). `memory-screen.md`: the Memory screen (ME5, #21732). `assistant-my-memory.md`: "My memory" and "Use my memory" (ME6, #22017).
- `channel-memory-api-permissions.md`: the API and MCP (ME7, #21734). `workspace-flows-assist-memory.md`: what a flow's and a scheduled job read (ME8, #21878; ME8b, #22006, #22245).
- `core/person-assistant-memory-privacy.md`: export, deletion, erasure (ME9, #21749). `model-assistant-test-memory-job.md`: the test's memory job (ME10, #22028).
- Beside them: `assistant-memory-outside.md` (words from outside the team), `channel-memory.md`, `channel-memory-general.md`, `channel-memory-note.md`.

## What was not built?
- A card "a job wants to write the general memory": no job has a tool to write it. Wanted later, it is a new line of the architect's.

## What does the user documentation need?
- The page `/workspace-cont` is written from this file: the Memory screen's tabs General, This channel and Mine, "My memory" and "Use my memory", "Added to memory" with Undo, the two permissions in Application Access, what never enters.

Related: docs/memory/workspace/channel-memory-kinds.md, docs/memory/workspace/memory-screen.md
