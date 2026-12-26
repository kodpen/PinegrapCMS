---
name: workspace-flows-assist-record
description: Job record of the flow box "Complete with an assistant" in the run view: six figures, the log as sentences, folding, tokens of each record, the empty record, who sees what
---

## Where is it?
- `includes/workspace/assist_record.php` (prefix `ws_assist_record_`, plus `ws_assist_records_of_run()`, `ws_assist_request_tokens()`), loaded after `assist_card.php`; drawn by `assistRecord()` in `assets/js/workspace_flow.js`; tests `tests/workspace_flow_assist_record_test.php` and `test_workspace_flows_canvas_run_draws_the_job_record`.

## What does the run's answer carry?
- `ws_flow_run_get` (and Cancel's answer) adds `assist`: one `{node_id, pass, record}` for each run step of kind `assist` (`ws_action_flow_run_answer()`), read only after `ws_flow_run_for()` reached the run. API: `workspace-flows-assist-job-read.md`.
- `record` (`ws_assist_record_data()`): `state` and `pill` as the work card's, `title` (the assistant), `figures` (looked at, skipped, applied, rejected, tokens, duration as `m:ss`), `lines`, `empty`, `card_url`.
- An open job's tokens are its requests' sum now; its duration counts to `updated_at`, so a run read again with nothing moved is unchanged and the polling slows down.

## How is a log line said?
- Sentences are made at read time (`ws_assist_record_sentence()`): Job started, Memory read (titles they may read), "[n/N] Record read", "[a–b/N] Skipped" (skips in a row are one row), Change proposed, Outside its permission (wanted to read / change / work on another record, not done), Question asked, Waiting for a decision, The change was applied / dismissed, Closed unanswered, Not applied at once, The change was undone, Stopped, Failed, Job ended.
- Source read: `workspace-flows-assist-outside.md`.
- Undo this run in the foot: `workspace-flows-assist-applies.md`.
- Tones (`ws_assist_record_tile()`): refused rose, question violet, proposed amber, applied teal, started violet, failed rose; others quiet.
- A folded line (`{folded: n}`) reads "N records read or skipped, folded" with the folded lines' tokens.

## Who sees what?
- A record the reader may not open now, or that is gone, is "A record" (`workspace-flows-assist-job-read.md`); a refused record never taken is named by its kind ("Product #8").
- A failure's reason and the step's reason of a box that started no job only for who edits the flow (`access` edit). The memory titles only where `ws_memory_can_read()`. "Open the work card" only with the Workspace on and the card's channel readable.

## What do the tokens show?
- `ws_assist_request_tokens()` runs when a job's request is answered or fails: the request's tokens go on its item (a list's item; a one-record job's only item) and the job's `tokens_in`/`tokens_out` are the sum of its requests again.
- A row shows an item's tokens on its record_read line (else its first line), only where the line has none (`ws_assist_record_item_tokens()`); `ws_assist_log()` puts them on the lines before it folds, so a folded line carries what its records cost.

## What if the job never started?
- A job whose log has no `started` line shows its error to editors, else "The job never started." ("The job has not started yet." while open). A box that wrote no job (another job of the box open, the channel refused) shows its step's reason (`ws_assist_record_none()`), "This run started no job." for non-editors.

## How does it look?
- Under the box's Result in the side panel and in the outline (390 px): `.pg-card-inner.wsf-assist-record`, a head (violet tile, "Job record · time · version N", the assistant, the pill under them in a narrow panel), the figure grid three across, `.wsf-assist-log` (24 rem, scrolls, Tab-reachable list), foot "Open the work card". The side panel is 420 px wide while it holds a record.
- Design examples: "Assistant job record" (`pg_look_examples_assist_record_pattern()`, drawn by `ws_assist_record_html()`, the PHP twin of `assistRecord()`).

Related: docs/memory/workspace/workspace-flows-assist-card.md, docs/memory/workspace/workspace-flows-run-view.md
