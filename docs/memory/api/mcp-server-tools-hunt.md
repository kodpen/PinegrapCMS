---
name: mcp-server-tools-hunt
description: Bug hunt of the MCP server's tools (includes/mcp/tools.php, 2026-12-15): tools_write's dry_run, destructiveHint on *_create ids; what read clean
---

## Which faults were fixed?
- tools_write's own `dry_run` cancelled a rehearsal: a client that filled the optional field with null or false, while the model put `dry_run: true` inside `arguments`, made the real write. Now a top-level null is no value, and a top-level false never replaces the arguments' own `dry_run`; a rehearsal or an unreadable value from either place wins (`pg_mcp_compact_target()`).
- `destructiveHint` was true on creations whose id's last part is `<thing>_create` (`forms.submission_create`, `calendars.event_create`, `calendars.location_create`, `product_groups.variant_sets_create`): only a last part of exactly `create` or `propose` counted. `pg_mcp_route_only_adds()` takes `create`/`propose` alone or after `_`; `recreate` stays destructive.

## What read clean?
- `pg_mcp_route_is_offered()`, `pg_mcp_routes_for()`, the money and media refusals, `pg_mcp_arguments()` (path, query, body, job), `pg_mcp_route_run()`, `pg_mcp_tool_answer()`.
- The compact list: `tools_find` ranking and words, `tools_describe`, the read/write/money refusals.
- `resources.php` (uri parse, templates, refusals), `prompts.php` (arguments, embeds), `protocol.php` request reading, lists and the run switch.

## Where is it tested?
- `tests/mcp_compact_test.php` (`test_mcp_compact_top_dry_run_never_cancels_a_rehearsal`), `tests/mcp_test.php` (`test_mcp_tool_from_route`).

Related: docs/memory/api/mcp-compact-list.md, docs/memory/api/api-mcp-server.md, docs/memory/api/mcp-dry-run-argument.md
