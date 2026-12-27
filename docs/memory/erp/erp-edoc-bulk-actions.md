---
name: erp-edoc-bulk-actions
description: ERP Invoices, the e-document menu on selected rows (send, hand to GİB, ask the status): 25 provider calls a press, what uses no place, how a second press goes on, how skipped documents are named
---

## How many documents does one press handle?
- 25 calls to the provider (`$bulk_limit`, `erp_invoices.php`). A document the action does not take is checked without a call and uses no place (`erp_edoc_bulk_run()`, `includes/erp/edoc/service.php`), so the same selection pressed again goes on with the next ones.
- Until #18481 the first 25 selected rows were cut before the check: with 30 sent invoices in front, the unsent ones behind them were never reached.
- A status question applies to a sent document every time, so those not asked yet in this session come first, then the ones asked longest ago (`erp_edoc_bulk_poll_order()`, `$_SESSION['software']['erp_edoc_polled']`).

## What does the list say?
- An invoice whose last send or hand-over got no answer is skipped with that reason; the question is answered on its own screen (`erp-edoc-unclear-answer.md`).
- How many were done, skipped and left for the next press; the skipped by reason with their numbers (the send gate's own sentence); the first five failures with theirs.

Related: docs/memory/erp/erp-edoc-send-and-cancel.md, docs/memory/ui/many-rows-one-action-hunt.md
