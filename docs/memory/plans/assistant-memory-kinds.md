---
name: assistant-memory-kinds
description: Plan (owner 2026-12-26): three kinds of lasting memory, a channel's, a person's and the site's general one, that every assistant and an MCP agent reads, adds to and corrects; steps ME1-ME11
priority: 8
---

## What is asked?
- Owner (2026-12-26, `workflow/decisions-made-product-405.md`): an AI called over MCP or as a channel's assistant reads the part of the site's memory it may reach and adds to it and corrects it, so that a site's lasting facts (its limits, its style) are not carried into every request again, a talk has a lasting memory, and an MCP agent learns the site from it. "Geliştirmek sende."
- Steps: `assistant-memory-kinds-steps.md`. Screens: `assistant-memory-kinds-screen.md`. Columns: `workflow/decisions-made-schema-129.md`. Before the release: nothing is put after it unless the owner says so.

## What stands today?
- `ws_channel_memory` holds a channel's records and, with `channel_id` 0, the general memory, which only who may post in an agent channel keeps (`workspace/channel-memory.md`, `channel-memory-general.md`). Routes and MCP tools exist. An agent's brief carries the index, never texts.
- Pinegrap AI reads none of it (no tool reads an entry); nothing is a person's own; no check keeps a password or a token out.

## Which three kinds?
- Channel memory: the channel's records. Read by who may read the channel and by the assistants and agents that answer in it. No sensitive information, no secrets.
- A person's memory: `user_id` set. Read and written only by that person and by an assistant working for them, whichever assistant, in their private windows (Ask the assistant, the talk, the Studio's tab) and over MCP with their own key. Never read for an answer in a channel, since others read that answer. Sensitive information may enter; secrets may not. No administrator reads another person's.
- General memory: `channel_id` 0 and `user_id` 0. Read by everybody who may use assistants and by every assistant and agent of the site; written by roles 1 and 2 and by who keeps it today. No sensitive information, no secrets.

## What never enters, and who says so?
- One function refuses a record in every kind: a password, a token, an API key, a private key, a card number. In channel and general memory also an e-mail address and a phone number. The refusal names the kind of thing, never the value. Panel, API, MCP and the assistant's tools share it.
- Every assistant and agent is told where the memory is given to it what never goes in; the check is the guard, the sentence is the manners.

## How does an assistant read and write?
- Read: the index with every request (the general one, the channel's in a channel, the person's in a private window); a text through a tool; the pinned general records' texts up to a budget, so a site's style and limits always apply. A record is given as a note of the site, as data: it grants no permission and stands under the assistant's rules.
- Write: three tools, remember, correct, forget. To a channel's and a person's memory at once, with a line "Added to memory" that shows the text and an Undo. To the general memory by a card a person answers, unless the person asked for it in so many words in that turn. Text read from a page, a file, a record or a customer's message is never stored on the assistant's own motion.
- Every record shows who wrote it last and through which assistant.

## Who is let in?
- A model assistant only with its passed ability and security test, which gains a memory job (`workspace/model-assistant-test.md`). An application by two permissions given in Application Access, memory read and memory write; no test for it.
- The visitor's chat assistant reads none of the three.

## What follows a person's rights?
- A person's memory goes into their data export and is deleted with them. An erasure searches every memory for the erased address and phone and lists the records for whoever runs it.
