---
name: decisions-made-workspace-48
description: Decisions made, workspace part 48 (2026-11-22 on): a plan to improve the Workspace's interface and its menu; the Tools as a dock that never folds; the rest of the two sheets accepted
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-47.md`.

## Is the Workspace's interface improved, its menu included? (owner, 2026-11-22, in the architect's window)
- Owner: "workspace arayüzde iyileştirme planlarmısın. menüsü dahil". He named no part and gave no picture.
- The architect looked at the screens on a sandbox with 13 channels in the two themes and at a phone's width, drew two sheets (`workspace/workspace-interface-drawing/`, the reference until the plan was built; removed once built, in git at `592ad1f18a`) and wrote a plan. The sheets were shown to him in the same window.

## What of his earlier decisions does the plan keep?
- The list's place (the main menu's Workspace panel only, no column or rail of the Workspace's own), its access rule and its links on other pages (2026-10-28, `decisions-made-workspace.md`).
- The list's order: search, Today, Channels, My discussions, Tools and More (2026-10-30 and 2026-11-03, `decisions-made-workspace-5.md`, `-6.md`); the bell as the one inbox.
- The channel screen as redrawn and its card look (`decisions-made-workspace-5.md`, `-13.md`); the message box's maximum width (`decisions-made-workspace-35.md`).

## How do the Tools stand in the list? (owner, 2026-11-22, in the architect's window)
- As a dock at the list's foot, cells four across, each tool's tile over its name. He marked that drawing green and the same tools folded to one row of icons red: "yeşil şeklinde iyi ama kırmızı alan gibi iyi değil. o alan ajanlarca yanlış anlaşılmasın".
- So the tools never fold and never stand as icons without their names; the folded row was taken out of the plan and the sheets. This replaces the tiles two across at the list's end (2026-10-30, `decisions-made-workspace-5.md`).

## What else changes of them? (owner, 2026-11-22, in the architect's window)
- Told that the rest waited for his word (the channels not joined, the pin, the panel's foot and everything the plan adds, listed to him): "gerisi uygun detaylı açıklandıysa ok". So the rest is accepted as the sheets and the plan describe it.
- More: from rows under the tiles to a card over the list.
- Channels not joined: from dimmed rows in the list to one row that opens them.
- A pinned channel's pin shows on pointing only; section names lose their capitals.
- The panel's foot stands at the window's bottom on every panel screen and is not printed on a channel.

## What is added? (the same word)
- "All" and "Unread" over the list, "Mark all as read", a muted channel's mark, a draft's mark, the count of tasks due today or before on My Tasks (he called such a count a new request on 2026-11-11), Alt and the arrows to move between channels.
- One bar for every Workspace screen with the filters behind one button, one drawing of an empty screen.
- A "New" line over a channel's first unread message.

## Where does it stand now?
- Built: the list's rows #11079 (`workspace/workspace-menu-rows.md`), the tools dock and the count on My Tasks #11101 (`workspace-menu-tools.md`), Unread, Mark all as read and the keys #11141 (`workspace-menu-unread.md`); the panel's foot #11075 (`ui/panel-shell-foot.md`); the screens' bar #11104, #11214, #11238 (`ui/workspace-screen-bar.md`); the "New" line #11269 (`workspace/workspace-channel-new-line.md`).
- Left out: a rail of the Workspace's own, direct messages, presence, a new look for messages, the channel header or the tabs, My Tasks grouped by day, the Flows screens and E-mails.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workflow/decisions-made-workspace-47.md, docs/memory/workflow/decisions-made-workspace-5.md, docs/memory/workflow/decisions-made-workspace-6.md, docs/memory/workspace/workspace-menu-list.md
