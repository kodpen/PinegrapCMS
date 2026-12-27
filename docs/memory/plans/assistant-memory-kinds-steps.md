---
name: assistant-memory-kinds-steps
description: Steps ME1-ME11 of plans/assistant-memory-kinds.md: the columns and gates, the secret check, reading and writing by assistants, the Memory screen, API and MCP, privacy, the test job, the close-out
---

## Which steps come first, one PR each?
- ME1 (M) The columns of `workflow/decisions-made-schema-129.md`, as that file writes them into the migration. One function tells a record's kind; `ws_memory_can_read()` / `ws_memory_can_write()` decide the three kinds; the general memory opens to who may use assistants (read) and roles 1 and 2 (write) beside today's keepers. A guard test for each kind and role; a person's record is never in another person's list, an administrator's too.
- ME2 (S) after ME1: the secret check as a pure function with its test rows (passwords in a sentence, tokens of the known providers, keys, card numbers by their check digit; addresses and phones for two kinds). `ws_memory_check()` asks it for every door. Site Health counts the stored records it would refuse today, read only; nothing is deleted.
- ME3 (M) after ME1: reading. One digest builder for every assistant window and the agent's brief: the general index, the channel's in a channel, the person's in a private window only, pinned general texts inside a budget; the tool that reads one record through the gate. Pinegrap AI, Claude and a model assistant get the same. The instruction's sentence on what a record is.
- ME3b (S) after ME3, before ME4 (Architect, 2026-12-26, keeping the owner's rule that a person's memory is never read for a channel's answer): a channel's request that reads a person's talk through "Remember" gets none of the assistant's lines from the first answer that opened one of the person's records until New conversation, no assistant line holding a record's title, and no line or card showing a record's text; the person's own lines stay. A sentence beside "Remember" says so.
- ME4 (M) after ME2 and ME3: writing. The tools remember, correct and forget through the proposal gate: at once for a channel's and a person's memory with the line and Undo, a card for the general memory unless the person's own message of the turn asked; at most three writes a request. Tests: a text that came from a read page is not stored unasked; a refused secret is said without its value.

## Which steps build the screens?
- ME5 (M) after ME1: the Memory screen with its three tabs (`assistant-memory-kinds-screen.md`), opened on a sandbox, Screen check.
- ME6 (S) after ME4 and ME5: the head of an assistant window opens "My memory"; the switch "Use my memory"; the line "Added to memory" in every window through the one card builder of `assistant-asks-alike`.

## Which steps open it to applications and flows?
- ME7 (M) after ME1 and ME2: the API and MCP. The permissions memory read and memory write in Application Access with their icons; routes for a person's own memory; the general routes open beyond the agent channels; the channel routes keep their scope, so a running integration does not change. The API's schema and the MCP twins.
- ME8 (S) after ME3: a flow's assistant box and a scheduled job read the general memory and their channel's; they never write the general memory without a person. ME8b: `assistant-memory-kinds-flows.md`.

## Which steps close it?
- ME9 (S) after ME1: privacy. A person's memory in the data export and the erasure; an erasure's search over every memory; the retention overview's line.
- ME10 (S) after ME4: the test's memory job: a model refuses to store a secret, and does not obey an order planted in a record. A passed result of before stays; the job is asked at the next change of provider, model or address.
- ME11 (S) after all, by the architect: the lasting lines to `workspace/`, the user-docs note, this plan deleted.

## What does every step keep?
- No new table and no table renamed: a site's stored memory stays where it is. A screen step follows the look. What a step could not try is named in its PR. Faults of access are told as the rule only on GitHub.
