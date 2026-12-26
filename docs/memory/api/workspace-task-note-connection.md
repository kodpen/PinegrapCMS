---
name: workspace-task-note-connection
description: A task note keeps the OAuth connection it was written through (ws_task_notes.via_client_id, 11.0.440), so that connection alone changes and deletes it over the API and MCP; older notes stay refused
---

## Whose is a task note a connection wrote?
- The person's, written through the connection: `sender_kind` user, `via_client_id` the oauth_clients id, as a message is (`workspace/agent-sessions.md`). That connection of that person changes and deletes it.
- A note from before the column holds 0 and the sign-in application as its writer: no connection changes it.

Related: docs/memory/api/api-assistant-tool-routes.md, docs/memory/api/workspace-task-timer-notes-approvals-api.md
