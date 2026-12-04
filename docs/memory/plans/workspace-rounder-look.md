---
name: workspace-rounder-look
description: Plan (owner 2026-12-04): the Workspace's parts go rounder and phone-first: pill buttons and tabs, round icon buttons, the phone writing box, the upright timeline, the list screens; steps RL1-RL11
priority: 6
---

## What is asked?
- Owner (2026-12-04): "workspacede bileşenleri de modernleştirip mobil kalitesini artıralım daha az köşeli, oval tasarımları benimseyelim. Görseldeki gibi mobil sorunlu düğmelere yer vermeyelim." The decisions: `workflow/decisions-made-workspace-54.md`.
- He chose from three drawings in the agent channel: the channel conversation on a phone (canvas, message 274), on a wide screen (277), with the upright timeline (282).
- Owner (2026-12-04, messages 360 and 365, `workflow/decisions-made-workspace-56.md`): the Data screen, notes and tables join it; it is built now, before the launch.
- Only the look and the layout of rows change. No feature, no label, no schema, no API change; nothing a part does today is taken away.

## What are the measures?
- Buttons, the Segmented control, search fields and selects in a row: corner 999 px. Tabs: pills in one track, the chosen one a raised pill, no underline.
- Icon buttons: round, 30 px on a wide screen, 40 px on a phone; a pressed or open one takes the gray fill.
- Cards and columns: message bubble 16 px, chip 14 px, task card 16 px, board column 20 px, menu and popover 16 px, dialog 20 px, bottom sheet 26 px at its top.
- A phone row of controls never holds more than fits at 375 px: what is left goes to a "⋯" menu or a second line, never cut.
- The values become tokens of the look (`ui/`): a step never writes a corner as a number in a rule.

## Where is it drawn?
- The list screens, in words: `workspace/workspace-rounder-look-lists-drawing.md` (L1 to L4), for RL8 to RL10.
- The sheet `workspace/workspace-rounder-look-drawing/` is still to draw for RL1 to RL6: the three canvases as boards, dark and light, each with its numbered list of changes (`workflow/architect-draws-new-part.md`). The board parts stand in `workspace/workspace-board-depth-drawing.md`.
- No step is given out before its board stands.

## Which steps are there?
- RL1 (M) The tokens and the shared parts on the Design examples screen: pill button, Segmented control, tabs track, round icon button, search, select, menu, bottom sheet.

- RL2 (M) The channel's head and tabs, wide and phone: round buttons, the tabs track, five tabs whole at 375 px.

- RL3 (M) Messages: bubbles, reactions, the replies row, the day chip; the e-mail message as one card with two pill selects, "Open" and "Reply", "Forward" in its menu.

- RL4 (M) The phone's writing box: "+" for the tools, the pill field, the microphone or Send.

- RL5 (L) The conversation timeline upright at the conversation's right edge in place of the scrollbar, with its card.

- RL6 (M) The Board tab's toolbar, columns and cards.

- RL8 (M) The Data list: boards L1 and L2.

- RL9 (M) A Data table's head, grid frame, "#" column and totals lines: board L3.

- RL10 (M) My notes: board L4, with L1's bar.

- RL11 (M) The channel's Files tab and the remaining Workspace screens, once their boards stand.

- RL7 (S) Close-out, the last step: the measures into `ui/` and `workspace/`, this file deleted.

## Who builds it, in which order?
- This plan's holder, the architect, marks lines `free`. No line carries it yet: the sheet comes first.
- RL1 lands before any other step. RL2 to RL6 and RL8 to RL11 stand alone after it; RL4 and RL5 change `workspace/workspace-channel-composer.md` and `-timeline.md` when they land.
- RL4 waits for OT4 of plan `workspace-one-table`, which changes the writing box's menus; RL8 waits for the fix of #13222, RL10 for #13225.
- RL6 waits while a step of plan workspace-board-depth changes the same files.
- Each step opens its screen on a sandbox, wide and at 375 px, dark and light, and fills the PR's "Screen check".

## When is it built?
- Now, in the open version, before the launch (owner, 2026-12-04, agent channel message 365).
