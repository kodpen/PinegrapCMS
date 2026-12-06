---
name: workspace-rounder-look-drawing
description: Drawing in words of the Workspace's rounder look, part 1: board R0 the shared parts and their measures, R1 the channel conversation on a phone (head, tabs, messages, the e-mail card, the writing box)
---

## What is it?
- The drawings the owner chose (2026-12-04: canvas in agent channel message 274 for the phone, poll answer in message 278 for the writing box; `workflow/decisions-made-workspace-54.md`), line by line. Built by RL1 to RL4 (`workspace-rounder-overview.md`). The wide screen and the timeline: `workspace-rounder-look-drawing-2.md`.
- Only corners, sizes and the order of controls in a row change. Every label, action and right stays.
- No fill or colour is taken from the canvases: theirs are not the look's. The channel screen (head, tabs, messages with no bubble, the rail): `workspace-channel-drawing.md`.

## Board R0: the shared parts (step RL1)
1. A button, a search field and a select standing in a row: corner 999 px. A button's height and text size stay the look's.
2. The Segmented control: one track with corner 999 px; the chosen segment is a raised pill inside it.
3. Tabs: the same track, no underline; the chosen tab a raised pill; a tab's count is a small round badge after its word.
4. An icon button: a circle, 30 px from 576 px and 40 px under it; pressed or open it takes the gray fill; it carries its name as `title` and `aria-label`.
5. Corners: message bubble 16 px, chip 14 px, card 16 px, task card 16 px, board column 20 px, menu and popover 16 px, dialog 20 px, a bottom sheet 26 px at its top only.
6. Each value is a token of the look, shown on the Design examples screen with every part above in light and dark; no rule writes a corner as a number.
7. A row of controls under 576 px holds only what fits at 375 px; the rest goes to a "⋯" menu or a second line. Nothing is cut, nothing scrolls sideways.

## Board R1: the channel conversation under 576 px
Head and tabs (step RL2):
1. The head is one line: the channel's tile, its name, under the name one muted line ("12 members · 3 online"); at the end the head's actions as round icon buttons, at most two and "⋯".
2. Under it the tabs track of R0 across the width: "Messages", "Board", "Decisions", "Files" with its count, "Summary". The five words stand whole at 375 px; the track never scrolls.

Messages (step RL3):
3. The day's name ("Today") is a small pill chip in the middle of the column.
4. A message: the round avatar, the name and the time on one line, the text under them; no bubble since #13399 (`workspace-rounder-messages.md`).
5. Reactions are pill chips under the bubble, each its sign and count.
6. The replies row is one pill: the repliers' small avatars, "3 replies", then muted "· last 00:52".
7. An e-mail message is one card with 16 px corners: after the time the chip "E-mail"; a warning chip ("Sender not verified") when it applies; the subject in bold; the sender's address muted; two lines of the text.
8. Under the text two pill selects on one line, the state ("Open") and the assignee ("Nobody"); under them two pill buttons of equal width, "Open" and "Reply". "Forward" and every other action stand in the card's "⋯" menu. Five controls never share one line.
9. The jump to the newest message is a round button, 40 px, at the column's lower right above the writing box, with the unread count as its badge.

The writing box (step RL4):
10. One row: a round "+" (40 px), the pill field with its hint ("Write to #General"), then the microphone, or the round filled Send once there is text.
11. "+" opens a bottom sheet with the tools as worded lines: file, mention, channel, emoji, Insert, canvas, format.
12. The row rides on the keyboard, as today. From 576 px the box keeps the field on top and the tools row under it, its tools as round icon buttons of 30 px.

Related: docs/memory/workspace/workspace-rounder-overview.md, docs/memory/workspace/workspace-rounder-look-drawing-2.md, docs/memory/workspace/workspace-channel-composer.md
