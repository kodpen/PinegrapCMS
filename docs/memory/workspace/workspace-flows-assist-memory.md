---
name: workspace-flows-assist-memory
description: Which memory a flow's assistant job and a scheduled job read: the box's Memory choice, a channel shared with a guest, read_memory in a job, what a job may not write
---

## What does each choice of Memory on the box give a job?
- One function, `ws_assist_memory_given()` (`includes/workspace/assistant_memory.php`, #21878), for Pinegrap AI, a model assistant, Claude, an application and an MCP agent.
- No memory: none.
- General (a new box's choice where the person may read the general memory): the general memory and the report channel's, from the one builder `ws_memory_brief()`: every text that fits 8,000 characters (`WS_ASSIST_MEMORY_MAX`) whole, the general ones first, the rest as an index. Before, the general memory alone, and what did not fit was not named.
- Chosen, One, Tag: those records, whole, cut at 8,000 characters.
- Tag: at most 200 records (`WS_ASSIST_MEMORY_RECORDS_MAX`), the general memory's first, then pinned, then the newest, counted among those that may be handed over: they hold exactly this tag, the flow's person may read them (#22490) and so may everybody who gets the answer (#22723).
- `ws_assist_memory_tagged()` (`assist_readers.php`) asks each channel first. Before, records closed to one of them, or of a tag that differs only by an accent (`urun` for `ürün`), took the places and an older one was missing.
- More than 200 count as cut, as past 8,000 characters: the job is told "Some entries did not fit and were left out."
- All records of the tag the person reads and the answer's readers may not are counted for the line "Memory read", without a name or number.
- Of each of the two lists at most 10,000 rows are looked at, 2,000 at a time (`WS_ASSIST_MEMORY_LOOKED_MAX`, `WS_ASSIST_MEMORY_PAGE`); past that "Memory read" ends with "not every record of the tag was looked at".
- Of every choice only what everybody may open who reads what the job writes: `workspace-flows-assist-readers.md` (#22006). The working notes too.
- The box's own working notes come last with every choice while "Keep working notes" is on (`workspace-flows-assist-notes.md`).
- Never a person's own memory: others read what a job writes.
- The box says under the choice which memory the job reads.

## What does a job in a channel shared with a guest read?
- That channel's own records alone, whatever the box says, and nothing where the flow writes the answer into another channel too.
- Decided as each request of the job starts and again at each read, so a share made after the flow, or taken back, counts.

## How does a job read one more record?
- With General only: Pinegrap AI and a model assistant by `read_memory`, Claude by `GET /workspace/claude/requests/{id}/memory`; no other channel's record opens. The job record lists it as memory read.
- An application and an MCP agent have no way to read one in a job, so they get no index, only the sentence that some entries were left out.
- A model assistant whose test does not hold gets nothing of General. The second pair of eyes reads no memory.

## Which scheduled jobs read the memory?
- A flow on a schedule as any flow. "Ask an agent" and an agent woken by its schedule ask in a channel, so they read as that channel's request (`assistant-memory-digest.md`). So does the daily digest, Pinegrap AI's or a model assistant's as well as Claude's.
- "Ask Pinegrap AI" (kind `ai`) is handed its prompt and text alone.

## May a job write the general memory?
- No: it has no tool for it, its working notes go to its report channel, and its token reaches no memory route.

Tests: `tests/assistant_memory_job_test.php`.

Related: workspace-flows-assist-readers.md, assistant-memory-digest.md, channel-memory-kinds.md, workspace-flows-assist-jobs.md
