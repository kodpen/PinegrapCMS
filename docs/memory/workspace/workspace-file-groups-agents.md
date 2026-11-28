---
name: workspace-file-groups-agents
description: Files sent together in the API, MCP, webhook and agents (FG4 #12316): file_group, group and follow, message.files, brief lines, the head held while files follow
module: ws_file_groups
---

## What does the API give of a group?
- The message object (`WorkspaceMessage`, REST and MCP) carries `file_group`: the group's first message, which carries its own id; null for a message alone. Each file is still its own message with one `file`.
- `workspace.message.created` carries `file_group` too, but as the message is written: the head reads 0 (it is marked when the second file arrives), a member reads its head's id.

## How does an API caller send a group?
- `POST /workspace/channels/{id}/files` takes `group` (the first file's message id) and `follow` (files of the send still to come, 0 to 100). A file the head refuses (another writer, over 10 files, 10 minutes gone, a recording) is posted alone, `file_group` null, and the next files name it.
- The panel's `ws_attach` and `ws_library_attach` take the same `follow`; `uploadFiles()` (`workspace.js`) counts the files left in the queue that are not too large.

## Why are the head's requests held, and how?
- So an agent asked in the words reads every file, not only the first. The first file of a send with `follow` > 0 sets `ws_ai_requests.held_until` to now + `WS_FILE_GROUP_HOLD_SECONDS` (120) on its open requests; each later file renews only a hold still running; the file with `follow` 0 releases it (`ws_edit_hold_release()`, no save).
- A push door is not knocked while the head is sent (`ws_file_group_sending()` checked in `ws_agent_knock()`); the release knocks it. A send that dies runs out by itself: `ws_edit_hold_expire()` releases it after two minutes.
- A send cut short on the screen (Cancel, the last file refused) calls `ws_file_group_done` with `group`, which releases the hold at once. Only the head's own writer releases it (`ws_file_group_sender_of()`).
- The eleventh file posted alone releases the full group and holds the new head.
- The line under the head reads "Files are still arriving, @agent is waiting" (paperclip) while held, for a message with a file, never edited, under 10 minutes old (`ws_file_group_waits()`); otherwise the edit box's line (`agent-edit-hold.md`).

## What does an agent read?
- A request's `message.files` (`GET /workspace/agent-requests`, Claude's requests): message_id, file_id, name, kind, api_url of every file of the head's group, else the message's own file (`ws_api_request_files()`).
- The text brief of an app agent (`ws_agent_brief()`), Claude and Pinegrap AI (`ws_ai_briefing()`) lists them after the request: "The request carries N files, sent together:", each with its message and `GET /workspace/messages/{id}/file` (`ws_file_group_brief_lines()`, pure).

## Where are the tests?
- `tests/ws_file_groups_api_test.php`: the follow plan, the file list and its lines, the held line, the routes and payloads wired.
