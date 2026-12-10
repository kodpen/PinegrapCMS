---
name: no-side-stripe-places
description: Which panel and Workspace places took the looks without a coloured left bar: cards of a kind (SS2 #14761) and chosen items (SS3 #14787) with their classes and aria
---

## Which places took the looks?
- The Workspace's cards of a kind (SS2 #14761): `workspace/workspace-cards-of-a-kind.md`.
- Chosen items (SS3 #14787): the class sits in the markup beside the item's state class, and the item rule keeps no fill or edge of its own.
  - Notes list's open note `.ws-nb-item.is-chosen`: `.pg-chosen`, `aria-current="true"` (`workspace/workspace-notes-list-layout.md`).
  - The `/` command's argument popup, the row Tab writes (`.ws-picker-next`): `.pg-chosen`, `aria-selected` (an option); once picked with the arrows the row's `.active` look of the `#` frame wins (`workspace/workspace-command-picker.md`).
  - The Calendar's chosen person `.ws-person-row.active` and the chat frame's open row (`.pg-chat-frame-row.active`, `chat_backend.src.js`): `.pg-chosen-fill`, `aria-current`.
  - The section rail's link under the reading line `.pg-settings-link.is-active` (`backend.src.js`, `activate()`): `.pg-chosen-fill` and `aria-current="true"`, the icon in the accent.
  - The Workspace side menu's open entry (`.ws-menu-side .ws-channel-link.active`) keeps its raised fill, no edge; its channels and talks now carry `aria-current="page"` too.
  - The bell's older runs (`#notifications .pg-bell-run .pg-gather-line`, `ui/notifications-one-inbox.md`): no start line, the 59 px indent alone. The shared `.pg-gather` keeps its 2 px line in the border colour (not a bar).

## What did SS3 leave as it was?
- The side menu's raised fill and the shared `.pg-gather` line: neither is a bar. SS4 takes the states, SS6 the bars written in PHP screens.
- Left in `backend.src.css` outside SS4's list: `.ws-side-subgroup`, `.ws-fwd`, `.ws-msg-quote:hover`, a keyframe (`0%, 35%`) and the list tables' shown row (owner's answer awaited).

Related: docs/memory/ui/no-side-stripe.md, docs/memory/workspace/workspace-cards-of-a-kind.md
