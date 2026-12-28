---
name: workspace-flows-assist-reader-kinds
description: Which kinds of a job's records its reader is told the words of (card, run view, trial, API): changes, records only read (invoice, booking), a page's design, a drafted flow by who reaches it
---

## When does "It read records you may not open" stand on a card?
- When the reader is not told the job's words (`workspace-flows-assist-told.md`), or one record of the job is not open to them: `ws_assist_records_open()` asks each item by its kind (`ws_assist_record_kinds()`, the right) and by itself (`ws_assist_card_closed()`).
- A kind missing from `ws_assist_record_kinds()` is closed to everybody, an administrator too, and takes the whole summary and answer with it.

## Which kinds are in it?
- Every kind of change (`ws_change_types()`), every kind of record a job only reads (`ws_record_kinds()`: an invoice, a delivery note, a receipt, a quote, a shipping label, a user, a booking) and a plan item, each by its kind's right; a page's design, as its page; a drafted flow.
- `tests/workspace_assist_reader_kinds_test.php` walks every kind a job can leave. A new kind of proposal or of record a job reads goes red there until it has a place.
- An `mcp_call` stays out: it waits under a server's own answer, never under a job.

## Who is told the words beside a drafted scheduled action?
- Its row has the kind `flow` and no record id, before and after "Open as a flow", so the change is asked, not the id: `ws_assist_drafts_closed()` (`assist_names.php`).
- The person it waits for, while it waits or was dismissed; once opened, as far as they reach the flow it became (`ws_flow_draft_sees()`).
- Anybody else only once it is opened, and only who may view that flow (`ws_flow_for()`).
- A flow deleted, in the Recycle Bin, or that went to an owner or a home channel the reader does not reach closes the words again, for the person who opened it too. Asked at each reading.
- In a run with several jobs a closed draft closes its own job's words alone.

Related: docs/memory/workspace/workspace-flows-assist-told.md, docs/memory/workspace/workspace-flows-assist-work.md, docs/memory/workspace/workspace-flows-assist-job-read.md
