---
name: workspace-flows-assist-readers
description: Which chosen memory records a flow's "Complete with an assistant" box hands its job, by who reads the report channel; the line on the box, the warning, the run's line
---

## Which records may a job read?
- Architect (2026-12-27): only those that everybody who gets its answer may open. A box is a standing pipe, so it keeps the rule `read_memory` keeps (`assistant-answer-readers.md`), whichever Memory choice it has, a saved box too (#22006).
- Handed over: the general memory's records, a public channel's the assistant is let into, and the report channel's own (a discussion counts as its channel).
- A guest reading along in the report channel: its own records alone.
- One function decides for a record, `ws_assist_record_kept_from()` over `ws_assist_places_of()` (`includes/workspace/assist_readers.php`). The places are a list: today the report channel alone.

## What does the box say?
- A chosen record that is left out stands under the box's Memory with its name (its number for who may not open it) and the reason, as of the last save (`fillAssistLeft()` in workspace_flow.js).
- Problems carries it as a warning (`memory_left_out`, `ws_assist_memory_warnings()`), by numbers, which stops nothing; the API's check says the same. For a tag it says that some are left out, without a number.
- The run's line "Memory read" says how many chosen records were left out. The job runs on without them.
- A new box starts at General where the person may read the general memory; a saved one keeps its choice.

## When is a share asked again?
- `ws_channel_share_open()` keeps its answer for the process, which in the background may outlive a share; `ws_channel_share_open(null, true)` forgets it, as a job is handed its memory and as the daily digest starts.

Tests: `tests/assistant_memory_job_test.php`.

Related: workspace-flows-assist-memory.md, assistant-answer-readers.md, workspace-flows-assist-box.md
