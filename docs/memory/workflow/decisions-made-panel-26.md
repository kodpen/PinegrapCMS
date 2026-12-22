---
name: decisions-made-panel-26
description: Decisions list, panel part 26 (2026-12-21): the panel stays fluent on a device that draws without a graphics card; a stutter is a fault with a figure
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-panel-25.md`.

## Must the panel be fluent on a device without a graphics card? (owner, 2026-12-21, to the architect)
- Before: blur was taken off a drawer's and the Settings window's backdrop on his reports of lag (parts 24 and 25), each time as a suspect, never measured.
- Owner, with the dashboard open and the Settings window over it: "bekleme gitti ama kasma gerçek", a delay of 300 to 500 ms on every scroll inside the window. Then: "pinegrap arayüzünde kasmaları minimize etmeliyiz yeri gelecek ekran kartı bile olmayan cihazdan girecekler."
- So: a panel or Workspace screen stays fluent in a browser that draws with the processor alone. A stutter there is a fault, not a taste, and is given as frames a second.

## What is the architect's, not his? (architect's settlement, 2026-12-21, the owner's to change)
- Measured in his browser that day (`ui/panel-frame-cost.md`): it had no graphics acceleration; the dashboard's Glass card style and the System Status dial's endless twinkle redrew 36 blurred cards every frame, 12 frames a second even untouched; without the blur 38. The backdrop of parts 24 and 25 was not the cause.
- A page covered by the Settings window, a drawer or a dialog stands still: its endless animations pause and its blur is not drawn.
- A browser that draws in software gets the light drawing by itself: no `backdrop-filter`, no blurred layer, on every screen. Card styles keep their colours and edges; Glass shows its tint without the blur. No new setting; Lights off stays the person's own switch.
- A new blur or endless animation in the panel's styles comes with its light twin, held by a test.

## Is it built?
- Yes (2026-12-22): `ui/panel-covered-page-still.md`, `ui/panel-light-draw.md`, `ui/panel-light-draw-census.md`.

Related: docs/memory/workflow/decisions-made-panel-25.md, docs/memory/ui/panel-frame-cost.md, docs/memory/ui/panel-drawer-backdrop.md, docs/memory/ui/dashboard-v2-looks.md
