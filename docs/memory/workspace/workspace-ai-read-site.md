---
name: workspace-ai-read-site
description: Pinegrap AI's read_site (parity PP3a): store and content lists and records through the Site API's GET routes Claude reads, the app's scope checked first, the permission named, kinds left out and why
---

## What does read_site read? (PR #17269)
- `read_site {kind, id, search, status, of_id, limit, cursor}` in `includes/workspace/ai_reads.php`: a list, or one record by id, of a Site API GET route, the one Claude calls. `ws_ai_reads_catalogue()` holds each kind's list and get route, scope and the list parameters `search`, `status` and `of_id` fill (pages: `q`, as `pages.list` has a yes/no `search`). `drafts`: [[assistant-reads-drafts]]. Each row's tag: [[assistant-post-change]].
- Store: products, product groups, attributes, inventory, stock moves and locations, supplier feeds, orders, returns, pick waves, shipment problems, cart quotes, commissions, recurring commissions, offers, gift cards. Store settings: shipping methods, zones, tax zones, countries, currencies, arrival dates, ship date adjustments, referral sources, verified addresses. Content: pages, folders, menus, short links, comments, files, artifacts ([[api-file-artifacts]]).
- Lists read 20 rows, at most 50 (`WS_AI_READS_LIMIT`, `_MAX`); routes that list everything at once take no limit (`ws_ai_reads_unpaged()`). The cursor comes back as `has_more` and `next_cursor`. A page too long for one tool answer is read again with the rows that fit, so the cursor goes on after the last row told; a list without pages says in `not_shown` how many rows it leaves out (`ws_ai_reads_run_fit()`, read_module too).
- In the tool group `site` (`ws_ai_reads_group()`), loaded by its words or `load_tools`, so the first step stays small.

## In which order do the rows come?
- The newest first, said in the answer: [[workspace-ai-read-site-order]].

## Which orders does a list read?
- As the panel's Orders list opens, and the answer says what that leaves out: [[workspace-ai-read-site-orders]].

## How are scopes checked?
- In this order (`ws_ai_reads_refused_by()`): the kind's scope in Pinegrap AI's application (`api_scopes_expand()`, a write holds its read); then the scope after `api_effective_scopes()` for the asker; then the route runs (`ws_report_ai_route_run()`), as read_report runs.
- The application lacking it answers with the permission and where to grant it (Site Settings > Assistants and agents > Pinegrap AI) and the `insufficient_scope` hint Claude gets (`ws_ai_reads_scope_refusal()`, `pg_agent_guide_hint()`). The asker lacking it answers that they may not open it in the panel.
- Not offered to an MCP server's alias or a Studio request; a flow's job: `workspace-flows-assist-reading.md`; store kinds only to an asker with the store right (`ws_ai_reads_offered_for()`). A channel closed to the assistant that answers reads none (`ws_report_ai_channel_passes()`).

## What is left out, and why?
- Kinds whose handler reads `api_current_app()`: customers, subscriptions, feedback, content review. A panel request has no application and one must not be set ([[workspace-ai-read-report]]). Customers are read through the contact tag; subscriptions through the record kind ([[workspace-ai-read-site-records]]). `tests/workspace_ai_reads_test.php` fails when a kind's handler reads it.
- A gift card's code shows only its last four digits: the code is the money and the answer is posted in a channel (`ws_ai_reads_answer()`).
- Workspace, ERP and translation reads are PP3b. Writes are PP4: the register's store and content families now say PP4 (`ws_ai_parity()`).

## Both ways?
- Claude's route is the same GET route under the same scope, already in its tools; the test holds each kind to its route.

## Tests?
- `tests/workspace_ai_reads_test.php`: named, grouped, offered, handled; each kind against its route; scope order and refusal text; offers; the query; orders as the Orders list opens and the line on an incomplete newest order left out; the gift card code; no write. No run against a database or a model.

Related: workspace-ai-reading-tools.md, workspace-ai-read-report.md, pinegrap-ai-parity-register.md
