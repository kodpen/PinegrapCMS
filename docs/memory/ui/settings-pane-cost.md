---
name: settings-pane-cost
description: What a settings_pane.php request costs (PR #17298): the Maintenance scan Tools row after the pane on a stale status cache, api.php maintenance_tools_row, the figures left
module: maintenance_tools
---

## What made settings_pane.php slow?
- The Maintenance scan pane's Tools row read `get_system_status_checks()`, which rebuilds its ten-minute cache inside the request that finds it stale: file hashes, the write permission walk, the CA store probe, the GitHub tree every 12 h (`dashboard-v2-status-later.md`). Sandbox, caches cleared: 12.6 s (file integrity 7.1 s, write permissions 5.0 s, CA store 0.35 s).
- `?search=1` draws every pane with `pg_settings_fragment()`, so the search box's first use paid the same build.
- Reports: 51 of 172 hits slow on three sites before the fix.

## What does the pane do now?
- In the dialog (`$pg_settings_in_dialog`) `includes/settings/maintenance_scan.php` reads `pg_system_status_cache_read()` only. With a fresh cache the row is drawn as before (`pg_maintenance_tools_row_part()`).
- Without one the row body is `#pg_mscan_tools` with `data-pg-later aria-busy="true"` and "Loading…" (`pg_maintenance_tools_row_later_html()`), closed line "Loading…". `pgMaintenanceScanResume()` (from `pgInitInjected()`) posts `maintenance_tools_row` to `api.php`; the answer's `html` and `face` replace the body and the row's closed line, then `pg_push_refresh()` paints the notification line.
- A failed read: "The tools could not be loaded." and a quiet "Try again" (`data-pg-tools-again`).
- `pg_panel_maintenance_tools_row()` (`includes/panel/security.php`): Manager and above, token, a read; closes the session before the checks.
- The page path (`settings_maintenance_scan.php`) has no script and still reads the checks in its request.
- Sandbox: pane on a stale cache 12.6 s → 0.18 s; the row's own request 7.2 s with the session closed. Test: `test_maintenance_tools_row_after_the_pane_when_uncached`.

## What is left, with its figure?
- Sandbox, PHP 8.3 built-in server with OPcache, a fresh install: every pane 40-150 ms warm; `?search=1` 0.35-0.42 s (17 panes); the save path was not measured.
- Without OPcache (the built-in server's default, `opcache.enable_cli` off) compiling dominates: a pane 0.1-0.35 s, `?search=1` 1.0 s. Languages loads a part of the Workspace for its engines (`pg_tr_engines()`, `workspace/workspace-parts.md`); the Workspace's own panes load all of it. A host without OPcache gets a slow hit on each first search.
- The first open after an OPcache reset: general 1.4 s, languages 0.8 s (compile once).
- Assistants and agents on a site with agents and servers (182 → 75 queries): `settings-pane-later-parts.md`.
- Not done: caching the search index; it reads every pane for this reader's role and must follow a card's change.

Related: docs/memory/ui/settings-maintenance-tools.md, docs/memory/ui/dashboard-v2-status-later.md, docs/memory/ui/settings-modal-search.md
