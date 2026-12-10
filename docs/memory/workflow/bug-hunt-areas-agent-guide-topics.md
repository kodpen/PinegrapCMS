---
name: bug-hunt-areas-agent-guide-topics
description: The bug hunt in the agent guide's topic texts start, content, forms, store, workspace and erp (2026-12-10): five faults fixed, what was read clean, what was seen and left
---

## Which area was it?
- The topic texts `includes/fn/agent_guide_start.php`, `_content`, `_forms`, `_store`, `_workspace`, `_erp`, each line checked against its route's params and description in `api_schema()`, `erp_api_routes()`, `ws_api_routes()` and the handlers. The designer, hints and panel topics were hunted before (`bug-hunt-areas-agent-guide.md`, `bug-hunt-areas-agent-guide-designer.md`).

## What was fixed?
- start said every tool other than `*_list` and `*_get` writes, though `meta_read`, `forms_fields`, `erp_reports_vat` and other reads it names end otherwise; an agent asked a yes before reading a report. It now names the tool's `readOnlyHint` annotation (true for a GET route, `pg_mcp_tool()`).
- start said "dry_run true" only: over REST a body field `dry_run` is refused (422 unknown_field, `api_dry_run_requested()` reads the header or the query). It now names `X-Dry-Run: true` and `?dry_run=true`.
- workspace said applying a proposal is always the person's. An application key that is an agent of the channel, with a tier covering every change, has it applied in the same call (`workspace/agent-risk-tiers.md`); the topic now says so.
- erp named `erp_orders_invoice` beside `erp_quotes_invoice` alike: the order's invoice is issued at once with its number, the quote's is a draft. It now says "issues it at once (ask first)".
- store named countries and states as settings but no tool for them; `store_countries` (with their states) is now in the settings line.

## What was read and found clean?
- Every tool named is an offered route; every write named takes dry_run; the fields named (forms values `{name, value}`, `file_id`, `removed`, `preview_url`, `heading_level`, `live_when`; store `op` set/adjust, `notify`, `name_taken`, `returns_update` action refund; erp `status=draft`, `tax_number` refusal, stock count items and apply; workspace `since_id`, flow box assign rules, tags, 10 changes and 30 proposals an hour, table cell refusals) match their routes.
- Sizes with every module on: start 2,658, content 2,562, forms 3,552, store 2,784, workspace 4,088, erp 2,774 (limit 4,096).

## What was seen and left?
- start's "Propose rather than write ... the person applies it" covers design proposals too; the tier exception is said in the workspace topic only.
- erp's "Issuing, cancelling and returning take a number": a cancel keeps the number used rather than taking one. Wording only.
- workspace is 8 bytes under its limit: a further line needs another cut.

Related: docs/memory/api/agent-guide-overview.md, docs/memory/workflow/bug-hunt.md
