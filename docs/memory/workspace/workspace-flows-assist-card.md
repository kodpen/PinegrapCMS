---
name: workspace-flows-assist-card
description: Work card of the flow box "Complete with an assistant": a job's one message in its report channel, states, rows, Approve all, Dismiss all, Stop, See the difference
---

## Where is it?
- `includes/workspace/assist_card.php` (prefix `ws_assist_card_`, plus `ws_assist_cards_map()`, `ws_assist_decide_all()`), loaded after `assist_list.php`; buttons in `assets/js/workspace_assist.js` (`PGWsAssist`, in the `workspace.min.js` bundle); tests `tests/workspace_flow_assist_card_test.php`. The job: `workspace-flows-assist-jobs.md`.

## What is the card?
- The job's one message: `ws_assist_job_start()` posts it (`ws_assist_card_post()`, the flow's name as body, the assistant as writer) and keeps its id in `ws_assist_jobs.message_id`; it cannot post: the step fails "The assistant cannot write in the report channel.". Answers make no reply and failures no post; proposals are stored under the card.
- No markup is stored: `ws_message_payloads()` adds `assist` (`ws_assist_cards_map()`) drawn for each reader by `ws_assist_card_data()` + `ws_assist_card_html()`, and drops the card's `changes`. `ws_assist_card_touch()` stamps `touched_at` on each log line and item hand-over, so the channel's tick redraws it.
- Box and flow names live in the job's `config` (`box_title`, `flow_name`); output `card` is the card's message id.

## Which states?
- `ws_assist_card_state()`: Working (queued/running, blue pill, bar "5 / 9 records · reading X", Stop), Waiting (amber "N proposals · N questions", the part Made (`-made.md`), a row a proposal, questions box, "Looked at N records: N waiting for a yes, N up to date.", time left, Approve all, Dismiss all), Done (teal/rose/gray/violet by outcome, figures line, Run record link), Left unfinished (amber, who stopped it), Failed (rose, the error), and an empty job "Nothing to do".
- A job stopped while its proposals still wait leads Waiting's sentence with the stop's reason ("Stopped by Erdal. Looked at …").
- Run record opens the run with the box selected (`?flow=&run=&box=`), its job record under the result (`workspace-flows-assist-record.md`).
- Up to date and skipped records fold into one row each only while Working; afterwards they are counted in the sentence or the figures.

## Who sees what?
- A pending proposal has its buttons in every state but Working, so one left by a stopped job (its run cancelled) is still decided on the card.
- Buttons follow `ws_changes_map()`, rewritten for the box's deciders (`ws_assist_decide_entries()`, `workspace-flows-assist-deciders.md`): Approve where `can_apply`, Dismiss where `can_dismiss`, See the difference always; a reader who may decide nothing reads a pill "Proposal". A kind the reader may not read shows "A record", no values; a title goes by access now (`workspace-flows-assist-job-read.md`).
- Stop for who may edit the flow or cancel its run (`ws_flow_run_access()`).

## What do the buttons call?
- Approve / Dismiss: today's `ws_ai_change_apply` / `ws_ai_change_dismiss`. Undo and Undo this run: `workspace-flows-assist-applies.md`. See the difference: `workspace-flows-assist-diff.md`.
- Approve all / Dismiss all: one request `ws_assist_decide_all` (job_id, decision); decides only what the reader may, answers done/waiting/left/failed and a sentence (waiting: `workspace-flows-assist-deciders.md`). It asks first.
- Stop: `ws_assist_stop` → `ws_assist_card_stop()` → `ws_assist_job_stop($job, 'person', $by)` then `ws_assist_job_advance()`: done work stays.

## How does it look?
- `.pg-card-inner.ws-assist-card` (max 36rem; under 26rem a row's buttons go under its title), `.progress` as the bulk bar, rows `.pg-card-inner-row` with an icon tile, pills `.pg-pill` tones. Design examples: "Assistant work card" (`pg_look_examples_assist_card_pattern()`).
- Its rules are in `assets/css/backend_ws_assist.src.css`, a source of `backend.min.css`; a row keeps `.pg-card-inner-row`'s own padding and gap.

Related: docs/memory/workspace/workspace-flows-assist-box.md, docs/memory/workspace/workspace-flows-assist-list.md
