---
name: workspace-guests-shared-hunt
description: Bug hunt of Workspace guests and shared channels (2026-12-17): a closed guest left in the call, emoji and Reply refused on decisions, the roster sent, a forwarded guest line; what read clean
---

## What was the area?
- A channel shared with guests and a guest's room: links and their end, the guest page's reads and writes, removing a guest, a guest's line to agents. The reply box (#15886) and the earlier hunt's finds (`workspace-guests-hunt.md`) were skipped.

## What did it fix?
- Stop sharing, ending a room, a new link or a timed link running out left the guest's place in the live call until it went unheard for 90 s: the guest's reads stop at a closed way in. `ws_calls_sweep()` now takes out guests with no open session (`ws_call_guest_barred()`, `ws_call_guests_barred_out()`), and `ws_guest_calls_left()` runs it at once where a way in is closed.
- The page offers an emoji and Reply on every line, the server took them only on a plain message: a decision, a note or a task card answered "That message could not be found." and an answer to a decision lost its box. `ws_guest_kinds_sql()`: Reply on message, decision, note; an emoji on a task card too. A task card offers no Reply.
- `ws_guest_state()` sent every member's name and picture of a shared channel on each read while the head draws four: now four.
- A forwarded copy of a guest's line was drawn with the team's renderer (tables, checklists): now `ws_guest_render()`, as the original.
- Tests: `tests/workspace_guest_shared_hunt_test.php`.

## What read clean?
- Token claim and refusal, session read again per request, csrf, one-time claim, cookie; file and live page reach (`?file=` and `?page=` are message ids checked against the room, floor and sender); quote, vote, tick, react reach; read-only refusals; call party checks.
- Guest links kept out of the File Manager, the classic short link screen, the External API's short links and the redirects.
- A guest's line wakes no agent (`ws_agent_after_send()`, `ws_message_by_guest()`); briefs and recaps name a guest as outside the team.

## What was left?
- A forwarded copy of a guest's line in the API (`ws_api_message_forward_item()`) carries no `outside` mark; `api_resources.php` was held by an open PR, so it became `bug` issue #15919.

Related: docs/memory/workspace/workspace-guests-hunt.md, docs/memory/workspace/calls-guest.md, docs/memory/workflow/bug-hunt.md
