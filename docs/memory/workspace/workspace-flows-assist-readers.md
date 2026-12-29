---
name: workspace-flows-assist-readers
description: Who reads what the flow box "Complete with an assistant" makes, and so which memory records its job is handed: the places, the line on the box, the box that waits for the flow's person
---

## Which records may a job read?
- Architect (2026-12-27): only those that everybody who gets its answer may open. A box is a standing pipe, so it keeps the rule `read_memory` keeps (`assistant-answer-readers.md`), whichever Memory choice it has.
- Handed over: the general memory's records, a public channel's the assistant is let into, and a private channel's own where that channel (its discussions count as it) is the only place. Working notes in the channel's memory are its records and follow the same line.
- A guest reading along in any of the places: a channel's own records where it is the only place, else none.
- A note kept with the box (`workspace-flows-assist-told.md`) is handed over only where the channel its job reported to then, and the memory that job read, may be opened by everybody who reads this job's words (`ws_assist_notes_kept_of()`). The job given it takes both over into its `memory_of`. The note stays with the box.
- One function decides for a record, `ws_assist_record_kept_from()` (`includes/workspace/assist_readers.php`), for a tag before its 200 places are counted (#22723).

## Which channels are the places?
- `ws_assist_places()`: the report channel and the channel of every box that writes a value of the job there: Post a message, Ask for a check-in, Send a summary of counts, Open a task without waiting, Task (the run's channel; without one the team reads it), Ask for approval, Ask an agent, another assistant box, and an MCP server's tool that asks first.
- A value is followed through every box that reads it (Derived value, For each, Ask Pinegrap AI) and through a variable of the flow (`ws_assist_outputs_reach()`).
- Not places: e-mail, SMS, WhatsApp, a webhook, Let people know. They are the flow's person's own sending. A table's row and a post of the site are not looked at either.
- Decided as each request of the job starts and at each `read_memory`, on the graph of the run (a trial: the flow's draft), its channel and the channel joined.

## What does the box say?
- A chosen record that is left out stands under the box's Memory with its name (its number for who may not open it) and the reason; Problems carries it as a warning (`memory_left_out`, by numbers), which stops nothing. For a tag the warning says that some are left out, without a number.
- The run's line "Memory read" says how many chosen records were left out. The job runs on without them.
- A new box starts at General where the person may read the general memory; a saved one keeps its choice.

## What when the readers change while a run is under way?
- A job keeps in its config whose memory it was given (`memory_of`: 0 the general one, else channel ids). Before a box writes a value of the job into a channel, `ws_assist_post_hold()` (from `ws_step_run()` and `ws_flow_step_task()`) asks the readers again; where one may not open what was read, or the job does not say what it read (its other readings: `workspace-flows-assist-readings.md`), the box waits for the flow's person: an approval request in the job's report channel, as an MCP box asks.
- The request shows the text only where the report channel's readers may open what was read. Approved, the box writes that text; a text that changed meanwhile is asked again; rejected or expired, the box writes nothing and leaves on failed.
- A value kept in a variable may come from an earlier run: the box's last 50 jobs are asked, beside all of the run's own.
- `ws_channel_share_open()` keeps its answer for the process; `ws_channel_share_open(null, true)` forgets it, as a job is handed its memory, as the daily digest starts and before each such post.

Tests: `tests/assistant_memory_job_test.php`.

Related: workspace-flows-assist-readings.md, workspace-flows-assist-memory.md, assistant-answer-readers.md, workspace-flows-approval-box.md
