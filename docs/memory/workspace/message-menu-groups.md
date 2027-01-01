---
name: message-menu-groups
description: A message's menu in groups: the first list, "Make of it ›" and "More ›" as submenus beside the row on a pointer, in the list's place on touch, by keys; groupMessageMenu() and an item's group and rank
---

## How is a message's menu put together?
- `messageActions()` in `assets/js/workspace.js` stays one flat list (the hover bar reads its `tool` numbers from it); `messageMenu()` passes it through `groupMessageMenu()` for a right click, a long press, the menu key and the bar's More. A direct message's `directActions()` goes the same way.
- An item's `group` says where it goes: none is the first list, `make` is "Make of it ›", `more` is "More ›", `own` comes last after a divider (Edit, Delete). `rank` orders a list; the flat list's dividers are dropped. Entries made elsewhere (share links) get theirs with `inGroup()`.
- First list: the emoji row; Reply (10), the discussion (20), a note card's Open and Edit (30, 31), Copy the text (40), Copy the link (50); then the two submenus; then the writer's Edit and Delete. At most twelve rows.
- Make of it: a checklist item's task, Make a task of it, the list's task, Save to my notes, Mark as a decision, Mark as a channel note, Add to my calendar.
- More: Mark as unread, Pin to the top, Translate, Ask for read receipts, Who has seen it, Choose messages, Forward as e-mail, Copy as reference, View the picture / Open the file, Edit in Artifact Canvas, Versions (a canvas with earlier ones, `canvas-versions-menu.md`), Edit the text, the share links, Select text (touch), Remove preview.
- A submenu left with one entry shows that entry in its place (a direct message's Mark as unread); one with none is left out.

## How does a submenu open?
- `ctxMenu()` draws an item with `sub` as a row with `aria-haspopup="menu"`, `aria-expanded` and a chevron.
- Pointer: a pointer resting on the row (120 ms) or a click opens it beside the menu (`.ws-ctx-sub`, the global `ctxSub`), placed by `subMenuPlace()`: at the right, at the left when the window has no room, over the menu's right part when neither side has; resting on another row closes it after 250 ms.
- Touch (`touchScreen()`, a coarse pointer): it takes the list's place under a first row "‹ Back" (`menu.wsBack()`).
- Keys: Right or Enter on the row opens it with its first entry focused; Left or Escape goes back one list; Escape in the first list closes the menu; Tab closes all. Up and Down move in the list that holds the focus.
- `closeCtx()` closes the submenu with its menu and gives focus back as before; a click in the submenu is not outside.

## What did it fix, and what checks it?
- Before, the menu was one list of up to twenty-odd rows, taller than a phone's window. Owner (2026-12-16, `workflow/decisions-made-workspace-73.md`); built by #15945 (`channel-comforts.md`).
- `tests/workspace_context_menu_test.php`: the groups and their order, a lone entry folded, the submenu's place (run in Node where it is installed), the pointer, touch and key pins.
- A talk with an assistant keeps its own short menu (`assistant-talk-line-bar.md`): Reply, Copy, Edit need no groups.
