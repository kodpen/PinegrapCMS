---
name: agent-reach-api-hunt
description: Bug hunt of the agent-reach reading tools and routes (AR1-AR7) as a whole (2026-12-12): the manager's newest subscriptions fixed; what read clean, what earlier hunts already covered
---

## Which area?
- The agent-reach tools and routes AR1-AR7: `mail_ai.php`, `report_ai.php`, `record_ai.php`, `record_ai_site.php`, `search_ai.php`, `runs_ai.php` (all in `includes/workspace/`), the AR7 routes (`GET /workspace/polls/{id}`, short links, the routes kept off MCP) and `php tools/check_api_schema.php`.
- Hunted before and skipped here: mail and reports (#14830), notes and Data rows (#15004), search and flow runs (#15014, `ai-search-runs-hunt.md`), the poll route (`ws-api-gaps-hunt.md`).

## What was fixed?
- `search_records` of kind `subscription` with an empty query (the newest) asked by an administrator, designer or manager built `… WHERE  ORDER BY …`: the manager has no row rule, so the condition list was empty. The SQL error went through `api_rows()` to `api_fail_server()`, which ended the whole answer with the API's server error. `ws_record_site_where_sql()` writes no WHERE for no condition.

## What read clean?
- Site record kinds (AR4): each kind's scope and panel right match `api_owner_scopes()`; the comment status words match `api_comments_list()`; return and subscription statuses match `pg_return_statuses()` (plus `open`) and `pg_subscription_statuses()`; the campaign owner filter and the subscription row rule are applied to search and read; a comment's search loads `pg_form_reply_out_sql()` through the API bootstrap (`ws_report_ai_api_load()` in `ws_record_site_reader()`).
- Campaign and return searches with no condition already left the WHERE out.
- Reports (AR2): every route takes the query `ws_report_ai_query()` sends (from/to, interval, by, limit, month/period, since/sort, as_of); the ERP aging, VAT and profit handlers read no application, only the cash flow does (run apart).
- Short-link routes (AR7): the list, get, update and delete keep a Workspace guest link out and page by id.
- `php tools/check_api_schema.php`: OK.

## What was left?
- `list_mail` passes no plain box ids to `ws_mail_list_where()`, as the API list does (`mail-api-triage.md`): a status filter does not treat a plain box's conversations as always open, unlike the screen.

Related: workspace-ai-read-site-records.md, workspace-ai-reading-tools.md
