---
name: agent-page-card
description: The card of an agent's live page (#8851): Open, Full screen, View source and versions, Download, "Edited by" and Undo; runs only when opened, stops when the channel is left
---

## What does the card show?
- A message whose file is a live page (`ws_page_card()`, `includes/workspace/page_card.php`) carries `file.page` {version, by, edited_by, can_undo, versions, frame, sandbox}; `workspace.js` `filePreview()` draws `PGWsPageCard.card()` (`assets/js/workspace_page_card.js`, in `workspace.min.js`) instead of the file line.
- The card: the page's name, "Live page by @handle. It is the agent's work, not the panel's." (the first version's agent), Open, Full screen, View source, Download (the file's own address with `download`; `get_file.php` serves HTML without script).
- A guest sees its own card (Open page, Full screen; no source, versions, Undo or Download), framed from `workspace_guest.php?page=<id>`: `guest-page-content.md`. The page's file is never a download for a guest.

## When does a page run?
- Only on Open: the frame (`PATH . SOFTWARE_DIRECTORY . '/live_page.php?message=<id>'`; until #8960 the folder was missing and a site framed its own 404 page, sandbox from `pg_guarded_frame_panel_sandbox('script')`, `allow-scripts` only) is made then. Close removes it; `app.open()` calls `PGWsPageCard.stopAll()`, so leaving the channel stops every page. A message drawn again while open (an edit, Undo) opens again with the newest version.
- The agent's line sits above the frame, outside it, in the card and in Full screen; nothing in the page can cover it.
- The panel posts the frame's size to the shell on load and resize; it takes a height only when `event.source` is a frame the card made, bounded in the card to 120-640 px and to 60% of the window's height (`cardHeight()`, #14264), so on a phone the whole frame fits in the conversation, the page's sticky bar stays on screen and the channel can be scrolled beside it.

## How does Full screen work?
- Since #14264 the box (line and frame) becomes a fixed layer over the window (`enterFull()`), with an Exit full screen button in the line; where the browser has full screen, `document.documentElement.requestFullscreen()` puts the document in it behind the layer. Leaving the browser's full screen (Escape, back gesture) closes the layer; Escape closes a layer alone.
- The layer is raised into the top layer as a manual popover: `.ws-app` is a fixed stacking context (z-index 1010) under the panel's top bar (1030), which covered a z-index layer on a phone.
- Why not `box.requestFullscreen()` as before: on a phone the box came out narrower than the screen, and an iPhone has no element full screen, so the button was hidden there. The frame is never moved in the document, so the page keeps its state.

## View source and versions?
- Panel action `ws_page_source` {message_id, version (0 newest)}: any reader of the channel; answers the version's HTML as the agent wrote it (without the site's libraries) and the versions (`ws_page_versions_read()`, created_at as Unix time). The drawer shows it as text with a version picker and Copy (without HTTPS through a field in the drawer, `copySource()`).

## How does Undo work?
- "Edited by @handle" shows while the newest version is an agent's (source `agent`) after the first (`ws_page_card_state()`, tested in `tests/workspace_agent_page_card_test.php`). Undo is offered to a member who may write in the channel (`$can_post`), unlike a canvas, whose Undo is its author's: a page's message is always an application's.
- Panel action `ws_page_undo` {message_id, version} (`ws_page_undo()`): 409 unless the newest is still that edit; the version before's bytes and document (maker, libraries) become a new version with source `restore` through `ws_page_write()`, so the edit stays among the versions (More › Versions in the message's menu, `canvas-versions-menu.md`). A message in an earlier version of the conversation is refused, as for `ws_canvas_undo`.
