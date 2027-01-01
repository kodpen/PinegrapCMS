---
name: connection-makes-live-page
description: An application connected by sign-in (OAuth, MCP) makes and edits live pages in the person's name: who may, which pages, how versions and cards name the application
---

## May an application connected by sign-in make a live page?
- Yes, with `workspace:write`, in a channel or discussion the person may write in, under the canvases' rules (`connection-draws-canvas.md`; owner, `workflow/decisions-made-workspace-96.md`; #24301). Before: 403, and the tools were not in its list.
- Architect (2027-01-01): no consent box of its own. A page is untrusted whoever writes it and runs in the guarded frame only when a person opens it (`platform/guarded-frame.md`).
- The three page writes lost `'agents_only'`: `workspace.channels.pages.create`, `workspace.messages.page.edit`, `workspace.canvases.page.put`. The three routes of an assistant's job keep it.
- The limits are the agents': 500 KB, the library list, 20 versions, 409 on an old version (`workspace/agent-page.md`).

## Which pages does it change?
- Only one the person posted, through any connection: `ws_api_canvas_changer($viewer, $channel, $message, true)`. Another person's or an agent's is 403 and says to post the changed copy with `parent_id`. A connection whose application is an agent of the channel goes on as the agent.

## How is the application's name kept on a version?
- In the version document's `by`, for a page and a canvas alike (architect, 2027-01-01): `{"id":0,"kind":"person","handle":"","client":<oauth_clients id>,"name":"<its name then>"}`, `ws_version_client_by()` (`includes/workspace/version_client.php`, loaded by who meets such a version). No column.
- Shown: the application's present name while it is connected to the site, the written one once it was deleted (`ws_version_client_name()`).
- No agent and no right comes from it: `ws_page_version_by()` and `ws_canvas_by_handle()` still give agents alone. The name is the application's own words, so it is cut to 100 characters without control characters and read as JSON, never by a pattern.
- A canvas version kept before this has no `client`: it shows the person alone, its mark "Edited by a connected application".
- Undo and "Put back this version" of a page carry the maker on (`ws_page_version_maker()`).

## What do the cards show?
- The page's card, its frame, Full screen and the joined card: "Live page made with <application>. It is the application's work, not the panel's." (`page.app`); after an edit "Edited through <application>" with Undo (`page.edited_app`, `canvas_edit.app`).
- Versions and View source: "<person> · <application>". The API's versions carry `app` beside `agent`.
- A guest sees the page's name and "Live page. Only the team can open it.": a person's page never runs for a guest (`workspace/guest-page-content.md`).
- The inbox line of an agent's edit looks past the person's own connection for the agent's handle (`ws_canvas_inbox_describe()`).

Tests: `tests/workspace_connection_canvas_test.php`, `tests/mcp_compact_test.php`, `tests/workspace_guest_cleared_room_test.php`.
