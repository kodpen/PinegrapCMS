---
name: bug-hunt-areas-flows-assist-box
description: Bug hunt of the flow box "Complete with an assistant" (AB1-AB6), 2026-12-04: four faults fixed in its jobs and card; what read clean and what was left
---

## What was the area?
- Given by the coordinator on 2026-12-04, once Phase 1 had landed (#13085-#13153): `flow_assist_box.php`, `assist_jobs.php`, `assist_list.php`, `assist_card.php`, `assist_record.php`, `workspace_assist.js`, `backend_ws_assist.src.css`. `workspace.js`, `workspace/actions.php` and the migration were held by the board plan's PRs and only read.

## What did it fix? (PR "Bug hunt — flows-assist-box", tests in `workspace_flow_assist_jobs_test.php`, `workspace_flow_assist_card_test.php`)
- A run cancelled while its job worked or waited left the job open: its step was skipped, so the hourly look never came, and every later run of the box ended "A job of this box is still open, so this run started none." for good; the card kept working.
- Fix: Cancel (by hand and a deleted flow's runs) ends the run's jobs, and the start check ends an open job whose run is over, which frees boxes already stuck (`workspace/workspace-flows-assist-stop.md`).
- Stop on a job whose request still waited in the queue did nothing until the assistant took it up. `ws_assist_job_stop()` cancels a request not taken up (`ws_assist_requests_cancel()`), its record left for the next run.
- Two moves of a list job at once (a decision and the assistant's answer) could hand the same record over twice. `ws_assist_job_advance()` claims the item (`status = 'queued'` to `running`) before it writes the request.
- A job stopped with proposals pending drew them with no buttons. A pending row has View change, approve and dismiss in every card state but Working.

## What read clean?
- The gate (`ws_assist_gate()`), the change limit, the log's folding, the list's filters, cursor and skip by hash, the card's and the record's escaping (`h()`, `textContent`), who may stop and decide, the trial (the person picks the outcome, no job is written).

## What was left?
- Two runs reaching the box in the same second can both pass the busy check (no lock row); rare, not fixed.
- A list job's failed records move the cursor past them, as a record reached; a run with the assistant unreachable passes its records over. A behaviour question, not changed.
- "Apply the 1 changes you may decide?" in the Approve all question has no singular.
