---
name: connection-draws-canvas
description: An application connected by sign-in (OAuth, MCP) draws and edits canvases and asks polls in the person's name: who may, what it is refused, which tools its list leaves out
---

## May an application connected by sign-in draw a canvas?
- Yes, with `workspace:write`, in a channel or discussion the person may write in (owner 2027-01-01, `workflow/decisions-made-workspace-96.md`; #24227). The message is the person's with `via_client_id`, so their rate limit, joining and read mark apply (`workspace/agent-sessions.md`).
- `ws_api_canvas_maker($channel)` (`api_canvas.php`): an agent of the channel, else the person of the connection. A connection whose application is an agent there goes on as the agent, for canvases and polls (`ws_api_channel_writer()`, `api_caller.php`).
- Before: 403 whatever was ticked, as only an agent drew.

## Which canvases does it change?
- Only one the person posted, from the panel or through any connection (`ws_api_canvas_changer()` asks `ws_file_can_replace()`, the panel's rule of "Put the edited picture in its place"). Another person's or an agent's is 403 and says to post the changed copy as a new canvas with `parent_id`. An agent still edits any canvas of its channel.
- A table bound asks only for the right to write in the channel, as on the canvas card. A version put back goes by the panel's rule, the connection being its person (`workspace/canvas-restore-rule.md`).
- A save into Files is a card at every tier (`ws_channel_agent_tier_of()` gives a connection tier 1).

## How are its versions kept and shown?
- Source `agent` (the picture may wait for a browser), the document's `by` has the kind `person` and the application's number and name: the API and the card's Versions name both, `agent` null (`connection-makes-live-page.md`).
- Under the picture: "Edited through <application>" with Undo (`canvas_edit.app`, `handle` is ''). Undo needs the version before drawn, as for an agent: of several edits in a row before anybody opened the channel, on a server that draws nothing, the last cannot be undone.

## Which tools does its list leave out?
- Routes marked `'agents_only' => true`: the three routes of an assistant's job that need its token. Offered to a connection only when its application is an active agent (`pg_mcp_caller_agents_open()`); a call by name is 403 `agents_only`. The guide and the missing-permission answers leave them out too.
- Without `workspace:write` no canvas write is listed; a call says which permission and where it is ticked.

## Whose is its poll?
- The person's message with the client beside the name, still an agent question (`workspace/poll-agent-question.md`). The same client changes, takes back and asks it again for the same person (`ws_api_poll_asked_by()`); a poll asked before, in the sign-in application's name, likewise only for its own person (the state before was read in the code, not tried).

## What else showed the sign-in application's name?
- A table's card, by `tables.create` and `tables.card` (`workspace/channel-table-card.md`), named nobody but the person; it now carries the client.
- Approval requests, task cards and a template's texts stay the application's message (an approval is then never answered through a connection), but keep `via_client_id` and are shown under the client's name (`ws_message_client_sender()`), as proposals were.
- Left, each needs a column: a reaction, a checklist tick, a task's "created by", a mark as note or decision, a memory record's writer.

Tests: `tests/workspace_connection_canvas_test.php`, `tests/mcp_compact_test.php`.
