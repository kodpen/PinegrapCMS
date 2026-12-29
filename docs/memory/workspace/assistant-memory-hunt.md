---
name: assistant-memory-hunt
description: Bug hunt of the assistants' three kinds of memory (a person's own, a channel's, the general one): the faults fixed (#22467), what read clean, what was left
---

## Which faults of the three memories did the hunt fix?
- Two corrections of one record in one answer: only the last was made. They are merged now.
- One title kept in two memories by one answer: only one was written. The memory is part of the key.
- Two jobs of one flow box at the same moment: one working note was lost. Written under a lock.
- An erasure left the words of the person's own memory in `ws_ai_changes`. Emptied there.
- "What does record 12 say?" counted as asking for a write. A question asks for none now.
- Undo of a removal gave back the pin and expiry of the day the card was made.
- Entries of channels a person may not read pushed readable ones out of the flow box's list (`ws_step_assist_memory_offered()`): the readable memories are asked first. The job itself had the same order for memory by tag, mended for the flow's person (#22490) and for the answer's readers (#22723): `workspace-flows-assist-memory.md`.
- Tags an assistant sent as a list were dropped without a word.

- A save on the Memory screen at the moment a flow's job wrote a working note, or an application corrected the record: the later write put back the text it had read. All three take the record in hand first and read it then, `ws_memory_in_hand()` (#22922).

## What read clean?
- Account deletion of own records, the own-memory export, "Use my memory", a deleted channel's records, the panel save's lock and version, the API's gates and log lines, a card whose record changed meanwhile, Undo with a passed expiry or a channel that is gone.

## What was left?
- Issues: a tag in Hindi, Thai or with the Japanese long mark refuses the record (#22489); a conversation's deletion can take flow jobs' waiting proposals (#22482).
- An API update of a record deleted in the same moment answers with an error; read in the code only.

Related: docs/memory/workspace/assistant-memory-overview.md, docs/memory/workspace/channel-memory-hunt.md, docs/memory/workspace/assistant-memory-writes.md
