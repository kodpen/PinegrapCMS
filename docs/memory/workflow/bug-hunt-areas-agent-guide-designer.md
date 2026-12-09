---
name: bug-hunt-areas-agent-guide-designer
description: The bug hunt in the agent guide's designer topic (agent_guide_designer.php), PR #14623: set_props sent to parts that refuse it, stale content kinds, what was read clean and left
---

## Which area was it?
- The guide topic `designer` (`includes/fn/agent_guide_designer.php`), read by an agent before it proposes Visual Page Editor changes, checked against `includes/designer_ai.php`, `api_design_proposals_create()` and `pg_sw_type_labels()`. Topic memory: `api/agent-guide-designer.md`. Hunted in #14623.

## What was fixed?
- An agent that wrote text on a `<pg-keep>` part was sent to set_props by the topic's Frequent mistakes and by the refusal itself ("change its words with set_props").
- On a region, a shared component, a system widget, a loop or a locked part set_props is refused in turn ("has no props to set here"), so the agent went in a circle. The refusal now names set_props only when the part has settings it takes (`pg_design_ai_island_props()`), else "move it or remove it"; the topic says "set_props sets only its data-pg-props".
- The `<pg-keep>` kinds line named "video, code" as content types: neither exists, and `_render_content_html()` draws nothing for them. It now names `custom_html` and `carousel` from `pg_agent_guide_designer_content_kinds()`; the test checks each is its own kind and drawn.

## What was read and found clean?
- Every operation and field the topic shows is what `_pg_dai_op()` reads (`replace_text`'s find, replace, match_case, whole_word now in the field test); the html line's removed tags match `pg_design_ai_html_nodes()`; `ops[N]`, `dry_run`, `format=outline` and `node` are real on the routes.
- The widget kinds are keys of `pg_sw_type_labels()`; a system widget is a `shared_ref` whose label carries its name. The five worked lists pass the real validator; bootstrap5, custom and legacy match `pg_design_frameworks()`.
- Size: 4,083 of 4,096 bytes after the fixes (two lines shortened to make room).

## What was seen and left?
- A content node of type `button` is shown as a `<pg-keep>` (not in the plain list of `pg_design_ai_island_kind()`), so its words cannot be changed by update or replace_text. Left: whether a button's words are the agent's is a behaviour of the built-in assistant too.
- The topic does not name `hash` (from `design_pages_get`) for `design_proposals_create`; a changed page is still refused or caught when a designer applies it.

Related: docs/memory/api/agent-guide-designer.md, docs/memory/workflow/bug-hunt.md
