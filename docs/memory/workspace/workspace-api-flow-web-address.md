---
name: workspace-api-flow-web-address
description: GF8 in the API: a flow's web start address read and renewed (GET/POST …/web-address), the person's own team devices session only, no MCP tools, starts_runs, 409 no_encryption_key (#14550)
---

## Which routes read and renew the address?
- `GET /workspace/flows/{id}/web-address` (`workspace.flows.web_address`, `workspace:read`) and `POST /workspace/flows/{id}/web-address/renew` (`workspace.flows.web_address_renew`, `workspace:write`, dry run). Handlers in includes/workspace/api_flows.php; object `WorkspaceFlowWebAddress` (flow_id, url null while none, starts_runs, known_before).
- They answer what Web address in the start box's settings shows and what "Make an address" / "Renew the address" does: `ws_flow_web_address()` and `ws_flow_web_renew()` (flow_web_start.php), the renewal inside `ws_api_as_owner()` for the Site Log name. The first renewal makes the address; the old one stops at once.
- `known_before`: an owner before could read this address, as the line under it says on the canvas (`ws_flow_web_known()`, `flow-web-address-after-takeover.md`).
- `starts_runs` is `ws_flow_web_starts_runs()` (pure): the flow is live and its live version's start box is `web`.

## Who may call them, and why no tool?
- Both call `ws_api_own_words_only()` first and carry `'mcp' => false`: the address carries the secret and starts runs in the owner's name, so no key and no OAuth connection reads it. Then `ws_api_flow_editable()` (access edit, else 403), as the panel's `ws_flow_for(..., 'edit')`.
- `ws_flow_web_renew_check()` (split out, called by `ws_flow_web_renew()` too) refuses a site with no encryption key: 409 `no_encryption_key`, met by a dry run too.

## Tests
- tests/workspace_api_flow_web_address_test.php; tests/automation_flows_api_test.php counts 38 flow routes (16 read, 22 write); the routes go with the flows module when the Workspace is off.
