---
name: mcp-prompts-hunt
description: Bug hunt of the MCP server's resources and prompts (#17711, 2026-12-22): six faults in what the prompts and descriptions tell the model, what read clean, what was left
---

## What was fixed?
- `blog_post` said "send it as a draft" and nothing for a form with no draft: `publishes` is null on every option unless the field is the collection's status and the record page filters on it, so the record could be on the site at once. It now asks the person before the real send.
- `channel_summary` and `weekly_report` did not speak of `left_out`: a connection without `tasks:read` gets empty task lists, and the model reported no open tasks. Both name it (`pg_mcp_prompt_left_out_text()`), as do the my-day and channel context descriptions.
- `weekly_report` asked for "Done this week" while my-day and the channel context hold open tasks only. It names `workspace_tasks_list` (status done, `updated_since`, then `completed_at`); without that tool the section is left out and the model says so. It also names my-day's `questions`.
- On `mcp_compact.php` the prompts named tools that address does not list. `pg_mcp_prompt_result()` takes `$compact` and adds `pg_mcp_prompt_compact_text()` before the rules, which stay last.
- `canvas_chart` never named the create route's `chart` argument, so a chart was drawn by hand as SVG. Order now: a ready layout, `chart`, then SVG.
- The descriptions of the channel customer (cart quotes) and the record refs (channels, notes, rows, `tasks:read`) named less than the routes answer.

## What must a new prompt or resource keep to?
- A prompt's text function returns its own words only: `pg_mcp_prompt_result()` adds the compact line and the rules.
- A section a prompt asks for needs a source it names, and a tool is named only when the caller holds it (`pg_mcp_prompt_offers()`).
- A section added to a route's answer goes into its resource's description too.

## What read clean?
- The uri match, normalising and building; the variable patterns against the guide's ids and `ws_record_type_keys()`; the route lookup by scope and by tool name.
- The refusals and cache hints in both generations; the embed (2xx only, a broken byte kept); the argument checks; the texts of `design_change` against its routes' parameters.

## What was left?
- The guide's `forms` topic (`agent_guide_forms.php`, step 6) has the same missing word on a form without a draft: issue #17722.

## Where is it tested?
- `tests/mcp_resources_test.php`, `tests/mcp_blog_post_test.php`, `tests/workspace_canvas_guide_test.php`.

Related: docs/memory/api/mcp-resources-prompts.md, docs/memory/api/mcp-form-guidance.md, docs/memory/api/mcp-compact-list.md
