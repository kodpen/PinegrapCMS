---
name: assistant-memory-kinds-flows
description: Step ME8b of plans/assistant-memory-kinds.md: which memory records a flow's assistant box hands its job, by the readers of every channel the job's outputs are written into
---

## Why is there a step after ME8?
- ME8 lets a flow's "Complete with an assistant" box, a scheduled job and the daily digest read the general memory and their report channel's. Read in the code beside it: a box set to Chosen, One or Tag could hand its job a record of a private channel the report channel's readers cannot open.
- Architect (2026-12-27): a person may forward a line once; a box is a standing pipe out of a private channel whose members never learn of it. So a box follows the rule `read_memory` keeps (`workspace/assistant-answer-readers.md`).

## What does ME8b build, before the release?
- The readers of a job's answer are the readers of every channel the flow writes that job's outputs into, not the report channel alone. A record is handed over only if all of them may open it: the general memory's, the public channels', and a private channel's own when that channel is the only place. A guest in any of them gives ME8's narrow reading from the start.
- A place known only at the run: the posting box waits for the flow's person when the job read something that place's readers may not open; if the run cannot tell, it waits. Mail and webhook boxes are the flow person's own sending and stay.
- The box names the record left out and why, the flow's problem list carries it as a warning that stops nothing, and the run's line says a chosen record was left out. Never the record's title to who may not open it.
- `ws_channel_share_open()` kept its answer for the process: asked again at the start of each job and before each post in the background.
- A new box starts at "General"; saved boxes stay as they are.
- Red tests first; Screen check for the box's line.

## What is not built?
- A card "a job wants to write the general memory": no job has a tool to write it, which is all ME8 asks. Wanted later, it is a new line of the architect's.

Related: docs/memory/plans/assistant-memory-kinds-steps.md, docs/memory/workspace/workspace-flows-assist-box.md
