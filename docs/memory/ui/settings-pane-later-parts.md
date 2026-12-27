---
name: settings-pane-later-parts
description: Assistants and agents pane made light: an agent drawer's Requests read when it opens (settings_pane.php?part=), provider keys read once; figures before and after, what is left
---

## Why was the Assistants and agents pane slow?
- Owner (2026-12-21), a running site opened at `#settings/workspace_assistants`: the page 20.7 s to its first byte, the pane's request 16.9 s (6.2 and 8.8 s alone), its answer 318 kB. That site's Performance Log: `settings_pane.php` average 2.3 s, longest 25.8 s, 489 queries on average, 1,477 at most.
- The first request drew all nine rows and every drawer though one row is open. Each agent drawer's Requests block read every waiting and failed request's channel and agent again, a row at a time, so the cost grew with the open requests. The model agent form asked each of seven providers' keys once per drawer.
- The session part (SW1) is `platform/settings-pane-session-release.md`; the cron starts (SW3) `platform/cron-jobs-start-together.md`.

## What was measured?
- Sandbox: 8 agents (4 application, 4 model), 7 requests each (4 open), 5 MCP servers; PHP 8.3 built-in server, OPcache.
- Before: 182 queries, 0.29 s warm, 408 kB. An application agent's drawer 9-11 queries, a model agent's 18, Add an agent 7, Voice 15, the Claude card 7, Pinegrap AI 5; each MCP server drawer, the guides, the Claude and Pinegrap AI request drawers 0 (their lists come with the card's one read).
- Repeated reads: `ws_channels` and `ws_agents` by id 32 times each (an open request row), `connect_accounts` provider keys 38, `token_limit` 8, each agent's request list 8.
- After: 75 queries, 0.28 s, 394 kB. One drawer's Requests read alone: 34 queries, 0.07 s. `?search=1` (every pane): 1,544 → 1,436.

## What does the pane do now?
- Each agent drawer keeps its id, head, Now facts, start texts and form; its Requests section draws `pg_settings_later_html()` (three skeleton lines, `aria-busy`) until the drawer first opens.
- `pg_settings_later_script()` (printed with the Agents card, bound once) watches `class`/`open` changes: a `.pg-sm-drawer.is-open`, `dialog[open]` or `.pg-set-fold-item.is-open` holding a `[data-pg-set-later]` box reads its address and puts the answer's `html` in place. A failed read: "This part could not be loaded." and "Try again".
- `settings_pane.php?pane=…&part=…` (GET, `&page=1` from the page path for its form id): past the pane's gate, lets go of the session, `pg_settings_pane_part()` (`includes/settings/later.php`) calls the pane's reader from `pg_settings_later_readers()`; an unknown part answers 404.
- Agents: part `agent-requests-<id>` → `ws_settings_agents_later_part()` (`agents_settings.php`), which reads that agent's figures alone. Part `agent-test-<id>`: an application agent's Security test (`workspace/agent-security-test-card.md`).
- Once a part is in place the script sends the document the event `pg-set-later`, for a script that follows what the part shows.
- `ws_agents_settings_connected()` reads each provider's key once a request.
- Style: `.pg-set-later` in `backend.src.css`, before Mailboxes' rules.

## Why may the Requests come later?
- They hold no posted field: their buttons (`ws_agent_request_cancel`, `_retry`, `_knock`) are named submit buttons, posted only when pressed. A Save before the drawer opened posts the same fields as before. Pinned by `tests/settings_pane_later_test.php`. PR #17343.
- Parts with posted fields (agent and server forms, the switches of "Show all N" of Canvas templates) stay in the first draw.

## What is left, with its figure?
- 75 queries: the request's base 13; Voice 15 (one `config_text` read a setting); the Claude card 7; Add an agent 7; Pinegrap AI 5; Flows 4; each model agent's `token_limit` 1; the openai key 4 more outside the form; `ws_agents`, `config`, the request counts and `api_apps` read twice.
- The guides (0 queries, 15 kB together), the Claude and Pinegrap AI request drawers (0 queries beyond the card) and the MCP server drawers (0 queries, 14 kB each) stay drawn: fetching them later costs a request and saves nothing measurable.

Related: docs/memory/ui/settings-pane-cost.md, docs/memory/ui/settings-fold-rows.md, docs/memory/workspace/agent-activity.md, docs/memory/platform/database-answers-slowly.md
