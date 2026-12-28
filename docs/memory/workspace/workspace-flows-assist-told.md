---
name: workspace-flows-assist-told
description: Who is told an assistant job's own words (reason, summary, reply, working note, offered rule): by what the job was given to read; the one function, its readers, notes kept with the box
---

## What is the rule?
- Architect (2026-12-26): a job's own words go by what the job read. Whoever may read all of it is told them; whoever lacks a right it read by is not, the flow's owner too. Where the reads do not settle it, only who may open the run or decides on the job. The figures, the state and the rows go to every reader as before.
- `ws_assist_told($viewer, $job)` in `includes/workspace/assist_told.php` is the one function (tests `tests/workspace_assist_told_test.php`). A new place that reads the words for somebody asks it, beside `ws_assist_records_open()` for the records the job lists.
- Not for the Site keeper's jobs: `keeper-run-words.md`.

## What does a job keep of its reads?
- Its config's `read`: `type:id` for one record, the permission for a list, a search or a report, `other` for all else (over 200 entries `other` alone). `ws_assist_told_keep()` writes it before the tool runs; `ws_assist_told_start()` begins it with the run's record, and with `other` when the instruction takes values of the run or memory is chosen. A second try starts from the first one's list.
- A new tool goes into `ws_assist_told_reads()`; one nobody placed is `other`.
- A right settles only the kinds it opens whole (`ws_assist_told_rights()`: orders, products, offers, commissions, ERP, cash, contacts above the user role). A task, note, page or file goes by its row, so each listed record is asked (`ws_assist_rows_reach()`).
- Nothing settles it for a job without `read` (begun before this) and for Claude, app and MCP agents, whose reads are not seen here.

## What does everybody else read?
- One sentence of the site's: for a failure by its kind (`failed_by` right, limit, provider; `ws_assist_told_reason()`), else "It read records you may not open, so what it wrote is not shown."

## Which places ask it?
- The work card, the job record, a run's boxes (`ws_assist_result_as_read()`: the box, its sentence and earlier tries, a variable or loop holding the words whole, the run lists, "try a box"), `GET /workspace/assist-jobs/{id}`, and the "flow finished" inbox line, asked anew at each reading. A person the job ran for is not its decider once the flow has another owner.
- A message is read by the whole channel, its search, its summaries and the assistants that read it: a reply is written in the job's words only when `ws_assist_told_channel()` holds (every reader told, no guest). Else a neutral sentence stands there and the card holds the reply (`reply_held`).

## What of a working note?
- Architect (2026-12-27): a note of a job the channel is not told stays with the box (`kept_notes` in the job's config) and only the box's next jobs for the same person read it; a note of public things goes into the channel's memory as before (`workspace-flows-assist-notes.md`).
- A job given such a note takes over its job's `read`, so the words cannot travel on. Whether it is given it goes by who reads its words: `workspace-flows-assist-readers.md`.
- The box lists them under "Keep working notes" with Delete, for whoever is told that job's words (`ws_flow_assist_notes`, `workspace_flow_assist_notes.js`). "Take over" drops them (`ws_assist_notes_kept_forget()`).

## What stays as it was?
- Replies and notes written before stay where they stand. An older note is a memory entry of the report channel titled "Working notes · <box name>", tag `working-notes`; it names no job (its tag `notes-…` is of the flow and box). An administrator opens the channel's Memory tab, looks for "Working notes" and edits or deletes it.

## How does a flow hand its answer to people?
- Its maker puts the summary into a message box; the box's help on the report channel says so (`fl_assist_report_help`).

Related: docs/memory/workspace/workspace-flows-assist-notes.md, docs/memory/workspace/workspace-flows-assist-job-read.md
