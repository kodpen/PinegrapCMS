---
name: workspace-flows-assist-list
description: Jobs of the flow box "Complete with an assistant" over a list: the source registry, the three filters, the cursor, skip by hash, one request a record, limits, Preview
---

## Where is it?
- `includes/workspace/assist_list.php`, loaded after `assist_jobs.php`; tests `tests/workspace_flow_assist_list_test.php`. One job and the gate: `workspace-flows-assist-jobs.md`.

## Which records can a list go through?
- `ws_assist_sources($actor)`: `form:<page_id>` for each custom form in a folder the person edits (`ws_viewer_folder_open()`, no Recycle Bin, `forms` right via `ws_ref_types()`), and `page` for the pages of those folders.
- Each row: `ws_assist_source_sql()` (table, id, where, `review`, `changed`, `translation`) with ids(), count(), title(), fields().
- The box keeps `source` as its key (`ws_assist_source_key()`); an older free line becomes ''.

## Which filters?
- `ws_assist_filters()`, kept as `{kind, days}`, each kind once: `review_due` (`content_review.review_on` <= today; pages and collection records only), `not_looked` (default 30 days, 1-365; no look of this box), `changed` (no look started at or after `page_timestamp` / `last_modified_timestamp`), `translation_missing` (`workspace-flows-assist-translations.md`).
- A look: an item ended `nothing`, `proposed`, `applied`, `rejected`, `question`; a skip is none.

## How does a run pick its records?
- `ws_assist_list_pick()`: by id after the cursor, at most `per_run`; the rest is `left_over` (no items); nothing after the cursor starts at the start. The cursor: the box's last finished list job's `cursor_to` while "Continue where it left off" is on, else 0.
- `cursor_from` is the first record taken; `cursor_to` is written at the end (`ws_assist_list_cursor_end()`): the last record reached in order before the first one left, so records not reached come first next run.

## How does a list job run?
- `ws_assist_list_start()` writes the items: `queued`, or `skipped` (log `skipped`) by `ws_assist_skip_verdict()`: switch on, the last look ended `nothing`/`applied`/`rejected`, equal `content_hash` (sha1 of `ws_assist_fields_text()`). No item: ends `nothing` at once, no request.
- `ws_assist_job_advance()` claims and hands the next queued item over: one `ws_ai_requests` row (`ws_assist_request_add()`), the item's `request_id`. The turn's brief adds the record as data (`ws_assist_record_brief()`), turns `WS_ASSIST_STEPS_RECORD` (`ws_assist_turns()`), changes left of the job's limit. propose_change and ask_question on another record are refused (log `refused`, action `other`).
- An answer ends the item `nothing` (two sentences in `note`; proposals, questions stay); a failure `failed`, the job goes on. Every reached item failed: `failed`.
- Limits (`ws_assist_advance_verdict()`): `WS_ASSIST_TIME` since the job started, the change limit; the token stop and the card's Stop call `ws_assist_job_stop($job, $why, $by)` (log `stopped`, `by` the person): queued items become `left`, the record in hand finishes. Outcome rules of the box hold (`partial` only when nothing was applied).
- Values: `summary` is the counts in a sentence, `left` is `left_over` plus items `left`; tokens are the sum of the job's requests.

## What does the Job tab show?
- "Kind of job" (One job / Over a list). Over a list: "Which records" with "Preview (N)" at its right, the source select, filters as quiet chips with × and the add row (select + "Filter"), "Continue where it left off" with "At most [20] a run", "Skip a record that has not changed"; the instruction becomes "Instruction · for each record".
- Preview: action `ws_flow_assist_preview` (editors) answers the whole count and the next five titles (`ws_assist_list_preview()`), no assistant. Parts redraw with `redrawFields()` (the phone's list view too).
- Checks: no source (pure problem), a source gone or unread, a filter that does not fit (`ws_assist_list_refusal()` in `ws_step_assist_check()`).

Related: docs/memory/workspace/workspace-flows-assist-jobs.md, docs/memory/platform/content-review-rules.md
