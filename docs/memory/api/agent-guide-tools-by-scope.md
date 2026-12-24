---
name: agent-guide-tools-by-scope
description: The guide's topic text per caller: lines naming only tools the caller's scopes do not cover left out, mixed lines marked "(not on this connection)", emptied sections dropped (#14492)
module: agent_guide
---

## What does a topic's text name for a narrower caller?
- `GET /guide` and MCP `guide_read` pass the caller's route ids (`api_guide_route_ids()`, the same ones that pick the listed topics) to `pg_agent_guide_answer()` → `pg_agent_guide_topic_text()` → `pg_agent_guide_section_text()` → `pg_agent_guide_line_for()`.
- A line naming only tools the caller may not call is left out. A line naming tools of both kinds stays; each tool the caller may not call is followed by ` (not on this connection)`. A line naming no tool is unchanged.
- A section left with no line is left out with its heading. The tools left out are named at the topic's end with the permission each needs (`api-mcp-missing-permission.md`); a section asked alone answers 404 only when it names none of those either.
- Over MCP a caller the money tools are closed to (an OAuth connection, `api-plugin-scopes.md`) passes no route marked `moves_money` (`api_guide_route_ids_for(…, $money = false)`), so the store topic no longer names `orders_create`, `orders_labels_create` or `returns_update` as callable to it. Before, a sign-in connection with `orders:write` was told to call a tool then refused 403 `moves_money_closed` (`mcp-skills-hunt.md`).

## Who reads the whole text?
- Route ids `null` (the default) writes every tool as `pg_agent_guide_line()` does: the panel's `agent_guide.php` passes none. A caller holding every route gets the same bytes and digest; `tests/agent_guide_scope_test.php` holds both.
- Unchanged: the refusal's `hint` and `guide` keys (`pg_agent_guide_line()`), the opening instructions, the compact list and the topic sentences.

## Why, and what was the symptom?
- Topics were filtered by scope but their lines were not, so an assistant following the guide called tools missing from its `tools/list`. Seen with `api_plugin_scopes()`: `launch_read`, `design_proposals_create`, `design_pages_create`, `forms_submission_reply`, the order writes and the workspace task tools (#14455, fixed in #14492).
- The mark is English, not `lang()`: the guide is written for a model, like tool descriptions.
