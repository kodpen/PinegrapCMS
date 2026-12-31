---
name: settings-assistants-list
description: Site Settings › Assistants and agents, the one list "Assistants and agents" (Pinegrap AI, Claude, agents, named MCP servers): rows, state pills, "+ Add", "Try", old anchors, reads
---

## What does the list hold?
- Owner (2026-12-28): one list of who works on the site. A row each: Pinegrap AI (always), Claude (once anything of it is set up, `ws_assistants_list_claude_added()`), each model assistant, each agent, each MCP server that answers by a name. There is no folded row of Claude, Pinegrap AI or the agents any more; the list is the row `ws-agents` (#23583).
- `includes/workspace/assistants_list.php`: `ws_assistants_list_rows()` reads, `_claude()`, `_ai()`, `_agent()`, `_server()` shape a row (pure), `_row_html()` draws it, `_card_html()` the card, `_fold()` the folded head's line and pill.
- An MCP server stands here and in the row "MCP servers", where its connection and tools are kept: both open `pgset-ws-mcp-<id>`.

## What does a row show?
- Picture (`ui/agent-marks-drawn.md`), name, `@handle`, one line of kind, the warning under it, one state pill, one action. At most five rows, a failed one first, then those that need something, then "Show all N" (`pgset-ws-agents-all`, `ui/settings-assistants-long-lists.md`).
- Pills (`ws_assistants_list_state()`): Ready, Set-up waits, Seen 2 h ago (late), Not seen yet, Failed, Paused, Off. Off wins over what is missing for Pinegrap AI; Claude half set up and switched off reads Set-up waits.
- Under the list: "12 of 15 people may use assistants · Choose people", which opens Use by person.
- The action is "Edit"; "Finish the set-up" while the set-up waits (Claude: its steps `pgset-ws-claude-setup`; the others: their own drawer).

## How is one added?
- One "+ Add" button (`ws_assistants_list_add_html()`) opens the Add window: `ui/settings-assistants-add-window.md`. No other add button stands in the pane.

## Where is an assistant tried?
- One "Try" in the drawer's fixed foot, running the test of its kind: Claude `ws_claude_test`, Pinegrap AI `ws_ai_test` (with a licence key), a model the ability test, an agent the security test, an MCP server `ws_mcp_refresh`. The names posted did not change.
- A "Try" that ends in a warning shows it at the top of the pane, with the drawer shut, as every pane save does.

## Where do old links land?
- `pgset-ws-claude` and `pgset-ws-ai` are now the drawers of the two (`ws_settings_claude_drawer()`, `ws_settings_ai_drawer()`), so every link to the old cards opens them. `pgset-ws-agents` is the list, `pgset-ws-agent-<id>` and `pgset-ws-agent-0` as before. `pg_settings_legacy_anchors()` names the two ids, as no section does.
- A drawer drawn through `$pg_settings_modals` gets no `data-pgdrawer="open"` from `pg_settings_fragment()`: `ws_settings_assistant_own_drawer()` writes it itself in the settings window.

## How much does the pane read?
- `settings_pane.php`, sandbox, PHP 8.6, warm, 2026-12-31 (Performance Log's queries; time without and with OPcache): no agent 86 queries, 0.22 MB, 0.26 and 0.21 s; 40 agents (20 of them models) with 40 open requests and 5 servers 92 queries, 1.38 MB, 0.30 and 0.25 s.
- 6 agents: 92 queries too. What holds the count down: `ws_mcp_app_ahead()` (the servers' applications) and `ws_agent_door_asks_ahead()` (the agents' door requests), one query each.
- Every drawer comes with this first answer, about 27 kB an agent. Why, and what reading one later would need: `ui/settings-late-fields-save-path.md`.

Tests: `tests/settings_assistants_list_test.php`, `tests/settings_claude_row_test.php`, `tests/settings_ai_voice_rows_test.php`.

Related: docs/memory/ui/settings-assistants-groups.md, docs/memory/ui/settings-claude-row.md, docs/memory/workspace/workspace-agent-settings.md

## Why does every field of a drawer carry `form="…"`?
The drawers stand outside the settings form: a field without the form's id is neither saved nor lights Save. `ws_claude_drawer_html()` and `ws_ai_drawer_html()` put it on their switch and select; `settings_assistants_list_test.php` holds it.
