---
name: api-mcp-missing-permission
description: What a Claude (OAuth/MCP) connection may do per consent preset, why one can lack the tasks permission, and how a tool it lacks names the permission and where it is ticked
---

## Why did a connection list no task tool, though every preset ticks the Tasks?
- The site's one sign-in application (Application Access, kind `oauth`) is the ceiling: the consent screen offers only what that application holds, the person may hand over and the client asked for. Workspace and Tasks are two rows there.
- With Workspace ticked and Tasks not, all six presets then gave a connection with `workspace_tasks_changes_propose` and no other task tool, and the screen dropped the Tasks box in silence (tried on a sandbox, 2026-12-23).
- Now the screen says it under the presets: `pg_oauth_consent_base_missing()` (`includes/oauth/rules.php`) gives, for the Workspace and the Tasks, `site` (the sign-in application lacks it), `account` (the person has no right) or `asked` (the client asked for less). The other permissions the sign-in application lacks: `api-oauth-consent-not-held.md`.
- The New application card for sign-in opens with both rows ticked, from the presets' own list (`pg_oauth_consent_base_groups()`); before, it ticked nothing. An application made earlier is not changed.
- A connection never gains a permission by itself: after the administrator ticks it, the person connects again. Tried: an older connection's tool list was the same before and after.

## What does the screen say under a preset?
- One sentence: what is written at once and what arrives as a card (`pg_oauth_authorize_preset_sentence()`, `includes/oauth/authorize.php`). A new preset needs its own; `tests/oauth_consent_presets_test.php` fails otherwise.
- A card needs the read of its record (`ws_proposal_scopes()`), so the Workspace preset, which reads no record, proposes none for products or pages, and its sentence says so.
- While the Workspace or the Tasks cannot be given, the notice stands in the sentence's place, as the sentence would not be true. With the Workspace off neither is shown (`pg_oauth_consent_base_on()`): a smaller `workspace` group (flows, tables, mail) stays then, only `tasks` goes.

## How many tools did each preset get? (sandbox, every module on, 2026-12-23)
- Workspace 255, Design 286, Content 294, Store 341, Accounting 297, All 458; the writes are the same 148 in each. Without the Tasks 37 fewer each.
- The desktop application itself was not run: the sign-in was done over HTTP as a client does it.

## How does a tool the connection lacks answer?
- `includes/api/missing_permission.php`: `api_missing_map()` gives, for each route the caller lacks, the permission, its label as the consent screen writes it and one English sentence on where it is ticked (consent screen; Application Access first; or the account's rights).
- `tools_find` and `tools_describe` (compact list) answer `missing`: a row a permission with `where` and `tools`. `tools_find` names at most ten, only those matching at least as many words as the best tool held, and takes an area the caller holds no tool of.
- A call by name, or through `tools_read`/`tools_write`, is 403 `insufficient_scope` with that sentence. Before, `Unknown tool` or `not_found`; a name that is no tool still gets those.
- The guide closes a topic with "Not on this connection" (its tools, by permission) and the topic list with "Permissions this connection lacks".

## Where does a person find a proposed card?
- The propose routes answer `url` (`ws_api_proposal_url()`): the message in its channel or discussion, or the task's drawer.

## What is never named?
- A tool that does not exist or is an agent's own, one closed to a sign-in connection (`moves_money`, `makes_media`, `agents_only`), a permission nobody can give that caller (`api_missing_never()`), a module switched off, and anything a record holds.

Related: docs/memory/api/api-oauth-consent-presets.md, docs/memory/api/mcp-compact-list.md, docs/memory/api/agent-guide-tools-by-scope.md
