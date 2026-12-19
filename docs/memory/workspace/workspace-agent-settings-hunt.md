---
name: workspace-agent-settings-hunt
description: First bug hunt of the Agents card: revoked application kept on its agent, Delete closes open requests, model summary bytes; what read clean
---

## What was fixed?
- An app agent whose application was revoked or deleted: its drawer's "Application" showed "Choose an application" and every save (a pause, a new name) was refused with "Choose the application the agent works through.". Now `ws_agents_settings_app_options()` offers its own one as "<name> (not active)" ("#<id>" once deleted) and `ws_agents_settings_app_ids()` lets it be saved with it; a new agent still cannot take a revoked one.
- Delete left the agent's queued and running requests open: they stood "waiting" under their messages and held a flow's agent box until the daily sweep. `ws_agents_settings_close_requests()` cancels them first with "The agent was deleted." (`ws_agent_request_cancel()`, the message touched).
- A model agent's summary was cut with `trim(..., ' ·')`, a byte list: a model name ending in Cyrillic "з" lost its last byte and printed broken. Now joined with `implode()`.
- A posted Delete of Claude's row did nothing and the dialog said "saved"; it now warns "Claude is switched off on its own card, not deleted.".
- Tests: `tests/workspace_agents_settings_hunt_test.php`.

## What read clean?
- Access: `ws_agents_settings_check()` and `_act()` each refuse a viewer whose role is not 0; the settings endpoint checks CSRF; drawing is not the gate.
- Handles: lower-cased and the `@` dropped before the check; the shape allows only `[a-z0-9_-]`, so case and İ/ı cannot make a twin; `claude`, `ai`, `all` and the rest are reserved (`ws_mcp_reserved_aliases()`); people's user names and MCP aliases are refused; `uniq_handle` guards a race (a lost race is a database error, not a false "saved").
- A refused save keeps what was typed: the dialog's `invalid` answer does not re-read the pane (`ui/settings-invalid-vs-error.md`).
- Escaping: every name, handle, role and summary in the row, facts and drawer helpers passes through `h()`.
- Dates use the site's PHP time zone (`date()`), as the rest of the panel does.

## What is left open?
- "Waiting for it" says "1 requests" in English for one request (`ws_agents_settings_facts_html()`); Turkish reads right. Needs a singular key.
- Two administrators saving one agent at once: the later save wins whole (no version check), as on the other settings cards.
