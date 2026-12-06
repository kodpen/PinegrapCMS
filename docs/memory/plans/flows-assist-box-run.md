---
name: flows-assist-box-run
description: Plan flows-assist-box: how a job of the "Complete with an assistant" box runs: start, the brief, the assistant's tools, waiting for decisions, the six outcomes, the outputs
---

## How does a job start and end?
- `ws_flow_step_run()` meets the box: it fills the settings' values, writes the `ws_assist_jobs` row with that `config`, posts the work card and puts the step to wait on `assist:<job id>`, as `ai` waits on `ai:<step id>`.
- One job: one `ws_ai_requests` row with `assist_job_id`, asked by the run's actor, its text the brief. A list: the items are written first, then one request for each item in turn, each with a context of its own (the brief and that record), so a long list never fills one context.
- A settled request moves the job on (`ws_assist_job_advance()`): the next item, or the end of the work. The hourly recheck (`WS_FLOW_RECHECK`) moves a job nothing else moved, fails one whose request went stale and closes decisions past `decide_until`.
- While proposals wait the job is `waiting` and the step still waits. Deciding a change whose `assist_job_id` is set tells the job; when none is pending the step is settled with the outcome. Who decides, approvals and the time's end: `workspace/workspace-flows-assist-deciders.md`.
- Two runs of one box at a time: the later run's box ends "Nothing to do" with the note that a job is still open (the Limits tab makes this a choice in Phase 2).

## What is in the brief?
- What the job is and its rules; the instruction as filled; the chosen memory entries whole, each headed by its title, cut at `WS_ASSIST_MEMORY_MAX` in the order chosen; for a list item the record's readable fields; today's date; the language of the site.
- Memory choice: none, the general memory, chosen entries, one entry, or a tag. This is the one place memory texts are handed over whole (`flows-assist-box-rules.md`).

## Which tools does the assistant have in a job?
- Today's `read_record`, `search_records` and `propose_change`, each behind the gate; `answer` ends the turn with a summary of two sentences; `fail` with a reason.
- New `ask_question`: a question about a record with up to four short choices. It marks the item `question`, keeps the text, and ends that record's turn.
- No channel, task, flow, page design or MCP tool in Phase 1.

## Which outcomes does the box have?
- `changed` "Made changes": at least one change was applied.
- `nothing` "Nothing to do": nothing proposed, nothing asked.
- `question` "Has a question": nothing applied and at least one question.
- `partial` "Left unfinished": stopped by a person, the time, the change limit or the token counter before the list ended, and nothing applied. Records over the number for one run are not this: they are `left_over` and wait for the next run.
- `rejected` "Rejected": every proposal dismissed or closed unanswered.
- `failed` "Failed": the assistant could not be reached or every turn failed.
- The first that fits, in the order: `failed`, `changed`, `question`, `partial`, `rejected`, `nothing`.

## Which outputs?
- `summary` (two sentences), `report` (a line an item), `items` (a list for "For each": `title`, `action`, `record_type`, `record_id`, `url`, `state`), `titles` (the applied items' titles, a line each).
- Numbers: `count` (applied), `proposed`, `rejected`, `looked`, `skipped`, `left`, `tokens`, `duration` (seconds).
- `questions` (a line each: the record's title and the question), `answer` (the assistant's last answer whole), `error`, `card` (the card's message id).
- `items` and the texts keep the runner's limits: 50 items, 16 KB (`workspace/workspace-flows-for-each.md`, `-outputs.md`).
