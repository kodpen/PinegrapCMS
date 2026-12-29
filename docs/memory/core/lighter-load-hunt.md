---
name: lighter-load-hunt
description: Bug hunt over every door after files left the general load (2026-12-28): how silent function_exists() misses were recorded while the site ran, the one fixed, what was read clean and left
---

## How are silent misses found?
- A file left out of the load shows in two ways: a fatal error, or a `function_exists()` / `defined()` guard that answers "no" and hides something. Only the first one reaches the error log.
- PHP 8 lets a disabled function be declared again: `php -d disable_functions=function_exists,defined -d auto_prepend_file=<trace>` with own versions that write each "no" about a name the source tree does declare, with file, line, caller and address. Every screen, job and route is then opened as usual and the list read once.
- A second list, without running: for each function, the functions it asks about or calls whose file neither its own file nor its general load brings. It finds the roads no test data reached.

## What was opened?
- 539 panel screens as administrator and staff, 484 pages as visitor and member, 304 design previews, 325 page PDFs; the Site API's 421 GET, 566 POST, 85 PATCH/PUT and 66 DELETE routes; 356 MCP read tools; 592 panel AJAX actions; the 29 job files and `job.php`, with work due; visitor forms; the update and the first requests after it.
- 63 template flows and 81 assistant tools, in the panel's talk and from the job. The same screens and jobs with the Workspace, the ERP or the shop off.
- 486 pages drawn as an e-mail with the general load alone; a signed PayTR notice completing seven orders, their invoices and receipts included; an app agent's requests and its security test.

## What was fixed?
- The Studio's `ai_status` on a request found answered (PR #22912): the Workspace was not loaded yet when `pg_design_ai_request_present()` asked `ws_talk_job_settling()`, so an answer whose cards were still being stored was shown as finished, without them. The viewer, whose read loads the Workspace, is now read first. Test: `silent_loads_test.php`.

## What was read clean?
- About 100 guards that answered "no" while running: nearly all load their file on the next line; the rest ask which entry point runs (`api_current_*`, `pg_mcp_caller_money_*`, `local_sale_with_cart`) or have a fallback of the same value (`pg_seo_impact_window_days`, `erp_tax_id_label`).
- `defined()` guards: entry questions. Two constants have a fallback of another value (`WS_NOTE_GROUP_NAME_MAX`, `WS_DIGEST_AI_LINES`), which no road reaches.

## What was left?
- `pg_audit_request_id()` and `erp_audit_request_id()` give two ids in one request when the first audit line is written before the ERP is loaded; no screen compares them.
- Not tried: Stripe, PayPal and iyzico notices with a valid signature, carrier and marketplace notices with a real body, 3D drawings through the Site API (the sandbox's licence has none).

Related: docs/memory/core/load-by-entry-point-hunt.md, docs/memory/platform/request-memory-ceilings.md, docs/memory/core/function-file-every-path.md
