---
name: no-side-stripe-places
description: Which panel and Workspace places took the looks without a coloured left bar: cards of a kind (SS2 #14761), chosen items (SS3 #14787) and states (SS4) with their classes and aria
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

- States (SS4): the "State badge" look; no state keeps an edge.
  - A task's priority in the Today card and the task lists (`homeDue()`, `taskRows()`): `.pg-pill` with `BOOT.priorities`' word, high `.pg-tone-amber`, urgent `.pg-tone-rose`; `.ws-priority` only places it.
  - Where no word fits, a board card in the people board's narrow column (urgent) and a calendar task chip in the team calendar and My calendar (high, urgent): `.pg-state-dot` before the title via `stateDot(tone, word)` (`workspace.js`, `featureHelpers().stateDot`), `role="img"`, the word as `aria-label`, `title` and in the chip's tooltip.
  - Unread mail row (`ws_mail_list_rows_html()`): `.pg-unread-dot` first in `.ws-mail-row-head`, the bold name and subject, the hidden "Unread"; `read()` in `workspace_mail.js` removes the dot.
  - A status update in the conversation (`workspace_status.js`, `card()`): a `.pg-status-line` under the text, the state's icon and word ("On track" teal, "At risk" amber, "Off track" rose); the message itself takes no class.
  - The open share link row `.ws-share-bar-open`: the warning alert's fill and the filled mark, no edge.
  - The guest page's task and approval `.pg-guest-task`: plain frame, the icon teal while open, gray and dimmed when done; the state's word is in the line under the title.

## What did SS3 leave as it was?
- The side menu's raised fill and the shared `.pg-gather` line: neither is a bar. SS6 takes the bars written in PHP screens.
- Left in `backend.src.css` after SS4: `.ws-side-subgroup`, `.ws-fwd`, `.ws-msg-quote:hover`, a keyframe (`0%, 35%`) and the list tables' shown row (owner's answer awaited).

Related: docs/memory/ui/no-side-stripe.md, docs/memory/workspace/workspace-cards-of-a-kind.md
