---
name: workspace-flows-assist-readings
description: What a flow's job may read of the site beside the memory (messages, notes, tasks, files, meetings): what may be told in every place its answer goes to; the warning, the run's line, the box that waits
---

## What may a job read?
- Architect (2026-12-27): the rule given for memory (`workspace-flows-assist-readers.md`) holds for every other reading of a job: only what everybody who gets its answer may open. A switch that lets a builder tell a public place what was read in a private one may come after the release.
- A job that reports to a private channel and writes into another channel reads nothing of the private one; with a guest in one of several places it reads no channel. One place: as before.

## How is it kept?
- `ws_ai_answer_place()` gives a job's place with `also`, the other places its outputs go to (`ws_assist_answer_places()`, from `ws_assist_job_places()`, which the memory asks too). `ws_answer_draws_on()` asks each of them, so every reader that asks it, `ws_can_read_channel()` or `ws_can_see_task()` follows without a line of its own.
- `also` is there only for a job with more than one place: a talk, a canvas, a task and an agent's request have the place they had.
- An application at work on a job reads tasks by the same places (`ws_assist_api_reader()`, `answers_in` with `agent`); Claude and an agent that works only on what it is asked (`ws_api_asked_key()`) through the request their token names.
- A reader that takes `told` or `channel` of the place by itself must ask `also` too: `ws_ai_drawn_page_readers()` does.

## What of a place known only at the run?
- Each reading keeps with the job what it may have drawn on, in the same `memory_of` (`ws_assist_reads_of()`: 0 for what the team reads, the report channel's id where it was the only place). The box about to write waits as it does for memory (`ws_assist_post_hold()`). Orders, products, offers, contacts and ERP records are of no channel and keep nothing.

## What is said of it?
- Under the box's Memory and in Problems, as a warning that stops nothing (`readings_left_out`, held `place` or `guest`), without the channel's name. The run's record has the line "Left out of what it reads" once a job.

Tests: `tests/assistant_memory_job_test.php`, `tests/workspace_assist_job_person_test.php`.

Related: workspace-flows-assist-readers.md, assistant-answer-readers.md, workspace-flows-assist-told.md
