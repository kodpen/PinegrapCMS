---
name: api-mcp-no-tool-routes
description: Which API routes carry 'mcp' => false and are no MCP tools: the polled sync, file downloads, own-words routes, Claude's queues, the person's decisions on a card, and why
---

## Which routes carry `'mcp' => false`, and why?
- `GET /workspace/sync` that an app polls, file downloads (a tool result cannot carry the bytes), and own-words routes an OAuth client could never call (`workspace/workspace-api-callers.md`). A note's "posters may edit" switch (`workspace.notes.channel_edit`) is one (`workspace-api-channel-note-card-lines.md`).
- Four Workspace reads weighed for agents (2026-12-10) and kept off (#14926); `tests/workspace_api_poll_get_test.php` holds them:
- `workspace.highlights.mine`: For me highlights are seen by nobody else; an own-words route, team devices session only. `workspace.tables.home`: moving a table changes who reaches it, the person's own as sharing is.
- `workspace.tables.deleted`: the bin is read only to restore, and restore and delete are no tools; nobody reaches a binned table. `workspace.channels.export`: a file the reader saves, up to 5,000 messages, each call an audit line; the messages are the `workspace.channels.messages` tool.
- Posting a file into a channel is a tool, for a small file only: `workspace-mcp-small-file.md`.
- Claude's queues: every route whose handler calls `ws_api_claude_guard()` (`workspace.claude.requests.list`/`claim`/`answer`/`fail`, `workspace.claude.change_types`, `workspace.claude.record`) or `translate_api_claude_guard()` (the five `translations.jobs.*`). They answer only the key of Claude's application, never an OAuth connection, and the routine calls them over REST, so as tools they would refuse every client.
- That rule is keyed on the guard, not on `ws_claude_api_routes()`: `workspace.channels.context` has none and stays a tool (`test_ws_api_claude_only_routes_are_no_tools`). One is a tool for that key alone: the questions route, below.
- `POST /batch`: several reads in one request; an MCP client calls each tool itself (`api-batch-reads.md`).
- A Data table's site access save (`workspace.tables.site_access_set`): opening a table to the site is the person's own, as sharing is (`workspace/data-site-access-api.md`).
- Prototype share links (`design.prototype_links.*`): no AI app mints a public link to unpublished pages (`designer/designer-prototype-share-links.md`).
- The person's decisions on a card: `workspace.approvals.decide`, `workspace.changes.apply`, `workspace.changes.dismiss` (owner decision 2026-10-24: made on the card).
- The person's actions on a flow and an assistant's job: `workspace.flow_runs.now` (Run now), `workspace.assist_jobs.stop`, `.answer`, `.undo`, `workspace.changes.undo`; team devices session only, as publishing a flow (`workspace/workspace-api-flow-templates-person-actions.md`).
- A flow's web start address read and renewed (`workspace.flows.web_address`, `.web_address_renew`): it starts runs in the owner's name (`workspace/workspace-api-flow-web-address.md`).
- The person's own e-mail signature set (`workspace.mail_signature.set`), as the away text: it stands under their later mails (`workspace/mail-api-later-blocks-signature.md`). REST: a device session or an OAuth connection (a key: 403); an application's proposal only the team devices session (`ws_api_proposal_decision_gate()`, `workspace/workspace-api-callers.md`).

## Which routes are tools for one caller only?
- An application agent's own routes carry `'mcp' => 'agent'`: tools only for an active app agent's own key, never for an OAuth connection or a device session (`mcp-agent-own-tools.md`). The agent's feedback read stays `'mcp' => false`.
- `workspace.claude.requests.questions` carries `'mcp' => 'claude'`: a tool only for the key of the application chosen for Claude (`workspace/claude-job-questions.md`).

Related: `api-mcp-server.md`, `workspace-mcp-small-file.md`, `workspace/workspace-api-callers.md`.
