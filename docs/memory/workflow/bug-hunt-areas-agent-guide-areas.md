---
name: bug-hunt-areas-agent-guide-areas
description: The bug hunt in the agent guide's start, Workspace, forms, ERP and store topics: each line against the routes and MCP tools of today; what was fixed, read clean and left
---

## Which area was it?
- The guide topics `start`, `workspace`, `forms`, `erp` and `store` (`includes/fn/agent_guide_<topic>.php`), checked against the routes they name, the MCP tool list (`pg_mcp_route_is_offered()`), the caller's scope and the module switches. Topic memory: `api/agent-guide-areas.md`, `api/agent-guide-workspace-erp.md`.
- Hunted in #14650 (2026-12-09).

## What was fixed?
- Store: "Send an Idempotency-Key" was told to MCP agents too, and a tool call carries no header, so an agent retried a counter sale blind. It now says over REST only, and after an error to read `orders_list` or `products_list` before sending again.
- Workspace: the e-mail line sent the agent to `GET /auth/me`, which is no MCP tool (`auth.` is never offered), and never named the send tool. It now names `workspace_mail_messages_send`, then a draft when refused.
- Store: `returns_update` refunds money but sat under no topic: no "Guide: store." and no ask-first line. `returns.` joined the store prefixes and the refund is named.
- ERP: the money rule named "a receipt, a payment, a transfer, a cheque" without their tools; `erp_receipts_cancel`, `erp_cash_transfers_create`, `erp_cheques_create`, `erp_cheques_step` were unnamed, so a narrower caller was never told which it lacks. All six are named and the money test covers erp.
- Store: "each with its create and update" named no tool, and the writes need `store:write` while the reads need `orders:read`: a reader without it tried them. The eight writes are named on a line of their own, left out for such a reader.
- Start: the folder access rules lacked `guest`; held to `api_folder_access_ranks()` now.

## What was read and found clean?
- Every `{tool:…}` is an offered route (held by `tests/agent_guide_test.php`); module lines of start; listing by module and tool; dry_run on every workspace write; the 10-change and 30-an-hour proposal limits (`WS_CHANGES_PER_ANSWER`, `WS_PROPOSALS_PER_HOUR`); `forms_submissions` oldest first and complete only; ERP drafts out of the invoice list unless `status=draft`; order statuses, types, `orders_update` refusing incomplete; `orders_ship` replacing the list and `notify`.
- Escaping: the text is Markdown for a model, written from literals and route ids; no record value goes in.

## What was seen and left?
- The workspace topic is at 4,070 of 4,096 bytes; the next line needs another cut or a second topic.
- ERP "Shelf count: … add items, then apply" names neither `erp_stock_counts_items` nor `erp_stock_counts_apply`; same scope as the create, so no reader is misled about access.
- The proposal limits in the workspace text are typed numbers, not read from the constants.

Related: docs/memory/api/agent-guide-areas.md, docs/memory/api/agent-guide-workspace-erp.md, docs/memory/workflow/bug-hunt.md
