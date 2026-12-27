---
name: workspace-task-note-connection
description: A task note keeps the OAuth connection it was written through (ws_task_notes.via_client_id, 11.0.440), so that connection alone changes and deletes it over the API and MCP; older notes stay refused
---

## Whose is a task note a connection wrote?
- The person's, written through the connection: `sender_kind` user, `via_client_id` the oauth_clients id, as a message is (`workspace/agent-sessions.md`). That connection of that person changes and deletes it.
- Another connection of the person, the same application for somebody else, and the person's own words: 403, one refusal for all (`ws_api_task_note_own_words()`).
- A note from before the column holds 0 and the sign-in application as its writer: no connection changes it. One application serves every person and connection, so whose it was was never kept; nothing is filled in later.

## What else follows from the person being the writer?
- They change and delete it in the drawer. Its line says "via <application>" (`noteNode()` in workspace.js), as a message's does; the API gives `via`.
- Its words ask no assistant, as an application's; a tag wakes the registry's agents alone.
- It does not count as the person at work when a forgotten timer's end is suggested (`ws_task_time_last_seen()`).
- `workspace.task.note_added` carries the person as `author_id` and `app_id` 0.
- Before the upgrade has run, a note is written as the application, as before (`ws_task_note_via_ready()`).

Related: docs/memory/api/api-assistant-tool-routes.md, docs/memory/api/workspace-task-timer-notes-approvals-api.md
