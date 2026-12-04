---
name: workspace-rounder-look-fills
description: Fills and the head's order of the Workspace's rounder look, read from the chosen canvases: surface, quiet fill, raised fill, accent tint; what the first build drew instead
---

## Why this file?
- The drawing in words (`workspace-rounder-look-drawing.md`, `-drawing-2.md`) gave corners, sizes and order and no fill, so RL2 and RL3 took gray fills.
- Owner (2026-12-05, a channel on a wide screen): "kanal başlık alanları iyice rezil olmuş gri tonlu seçici filan. bunlar senin çizimindekinden farklı. ayrıca düğme dizilimleride farklı. birde mesajlara arkaplan gelmiş o da olmamış". He likes the upright timeline (RL5).
- The canvases are what was chosen (`workflow/decisions-made-workspace-54.md`); this file names what they show. Every step of the plan reads it with its boards.

## Which four fills do the canvases use?
- Surface, dark `#14161c`: the page and the conversation's panel.
- Quiet fill, dark `#1b1d25`, one small step above the surface: the tabs track, an icon button at rest, a message bubble.
- Raised fill, dark `#23262f`: a pill button ("New task"), the "+N" of the faces, a chip; an icon button pressed or open.
- Accent tint, dark `#2b2740`, the Workspace's violet mixed into the surface: the chosen tab, the chosen row of the side list, the channel's tile in the head.
- Light theme: no canvas was drawn. The same four roles from the look's tokens, with the same small step between the surface and the quiet fill.
- Each is a token of the look, never a number in a rule.

## What does the head look like from 576 px?
- Head and tabs stand on the conversation's surface: no card, line or fill of their own.
- At the head's end, in this order: the faces with "+N", the pill "New task" with a plus, then the round icon buttons (search, channel info, the call buttons where they are drawn, the tour), "⋯" last.
- What stands in the head is unchanged (`workspace-channel-head.md`); only the order at its end is the drawing's.
- The tabs track has the quiet fill, the chosen tab the accent tint; a tab never has a gray thumb.

## What does a message look like?
- A bubble has the quiet fill: text with a faint shape under it, never a gray block. No band behind the message's row.

## What did the first build draw (development, 2026-12-05, 1440 px, dark)?
- `.ws-channel-card`: a card of its own, `rgb(12,13,15)` with a line, holding head and tabs.
- `.ws-tabs`: track `rgba(255,255,255,.067)`, chosen tab `rgb(38,41,48)`.
- Head icon buttons 28 px with no fill; order faces, search, info, "New task" (a lined pill with a check icon), tour, "⋯".
- `.ws-msg-bubble`: `--pg-bg-2`, far lighter than the page under it.
- The side list's chosen row: the gray raised thumb.
- Issue #13399 asks for the fix; its PR names the token taken for each role here and deletes this part.

Related: docs/memory/workspace/workspace-rounder-look-drawing.md, docs/memory/workspace/workspace-rounder-look-drawing-2.md, docs/memory/workspace/workspace-channel-head.md, docs/memory/workspace/workspace-rounder-messages.md, docs/memory/plans/workspace-rounder-look.md
