---
name: bug-hunt-areas-api-alone
description: Bug hunt of the flow and incoming-mail routes in the external API with the Workspace off (2026-12-08): what was checked against the full declarations in api.php, no fault found, what was left and why
---

## What was hunted?
- The two modules `api_modules()` merges when the Workspace is off: `flows` (`includes/workspace/api_flows_alone.php`) and `mail` (`includes/workspace/api_mail_alone.php`), read against `includes/workspace/api.php`, `api_flows.php`, `api_mail.php` and `includes/api/modules.php`. Background: `workspace/automation-flows-api.md`, `workspace/mail-workspace-off.md`.
- Tests: `tests/automation_flows_api_test.php`, `tests/workspace_mail_gate_test.php`, `tests/webhook_event_scopes_test.php`; `php tools/check_api_schema.php`.

## What read clean?
- Routes: every route of `ws_api_routes()` was listed by id and path. The 31 flow routes (`/workspace/flow…`) and the 19 mail routes (`/workspace/mail…`) are all picked, rows unchanged, under `workspace:read`, `workspace:write` and `workspace:mail_send`. No other route's id or path is flow or mail; `workspace.tables.flow` (a table made into a flow) stays with the Workspace.
- No picked route is marked `'mcp' => 'agent'`, so an application agent's key opens nothing more on the MCP server with the Workspace off.
- Objects: every `Workspace…` name a picked route returns, or a picked object names in its fields (`WorkspaceFlowGraph`, `WorkspaceFlowRunStep`, `WorkspaceMail`, `WorkspaceMailFile`…), is merged.
- Events: the seven `workspace.flow.*` events and `workspace.mail.received`/`.closed`, each with its scope line; the event list names their module `workspace` (`api_webhook_event_modules()`).
- Permission rows: the flows row comes first in `api_modules()`, so with mail on too its `workspace` row ("Automation flows and e-mail") wins the merge and the mail module adds only `workspace_mail` (Send e-mail). The permission screen draws a module row's own label (`api_settings_group_text()` has no `workspace` entry). The ceilings are `ws_owner_scopes()` cut to the scopes the routes ask; `ws_rights()` and `ws_api_viewer()` never ask the switch.
- Loading `includes/workspace/api.php` with the Workspace off makes Workspace functions exist; every core reader that tests `function_exists('ws_…')` was read: quiet hours on GET /auth/me also asks `WORKSPACE_ENABLED` (`api_meta_quiet_hours()`), the agent card asks `ws_enabled()`, `mail_send` on /auth/me is mail's own; nothing else of the Workspace opens.

## What was fixed?
- Nothing: no fault a user meets was found in the two files.

## What was left, and why?
- A webhook subscription can still be narrowed to a channel group (`channel_group_id`) with the Workspace off, since `ws_webhook_group_refused()` is loaded with the flows. The flow and mail events carry channels, so the narrowing still means something; not a fault.
- Saved replies (`/workspace/saved-replies`) stay out of the mail module, as the panel keeps `ws_saved_replies` out of `ws_mail_actions_without_workspace()`: the API and the screen agree. Offering them with the Workspace off would be a product change for both, not a fault.
- Whether the flow and mail events are queued at all with the Workspace off is decided where they are written (`ws_event()`, `includes/workspace/watch.php`), outside this area.
