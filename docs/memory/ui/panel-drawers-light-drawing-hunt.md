---
name: panel-drawers-light-drawing-hunt
description: Bug hunt of the panel's drawers and of the light drawing for a computer that draws in software (2026-12-28): what was looked at, what was fixed, what was left
---

## What was looked at?
- Every drawer the panel draws (Store, ERP, Settings, Workspace, File Manager, Connections, Application Access, the dashboard's cards): its foot at 390 px, on a low window and at 200 % zoom, Esc and the click beside it, the focus, a refusal's place.
- The light drawing (`panel-light-draw.md`) and the page that stands still under a window (`panel-covered-page-still.md`).

## What was fixed?
- A refused add or save of the queue, desk, programme, reviewer, shift and delivery problem drawers said its reason only on the page behind (`drawer-refusal-shown-inside.md`); so did a provider's drawer on Connections.
- Add programme and Add reviewer lost what was typed when they were refused.
- The application programme's drawers on a phone were 30 % of the screen high, with a strip of 74 px for the fields (`panel-drawer-store-drawers.md`).
- A phone's keyboard covered the foot of every drawer outside the Workspace: `pg_ui.js` tells the page of the keyboard now (`workspace/workspace-phone-keyboard.md`).
- A press beside a queue or note drawer its script empties on opening dropped what was typed without a question (`form-keeper.md`).
- Add order's account drawer could draw a late answer for the customer before.

## What read clean?
- 27 screens at 390 px, 1280x600, 200 % and turned: no foot out of reach, one backdrop, the page keeps its place.
- Esc closes a question over a drawer first, and the focus goes back into the drawer; on closing, to the button that opened it (17 screens).
- The light drawing on 15 screens, light and dark: no see-through surface left, nothing lost.

## What was left?
- Site Settings' own drawers, and the ERP lists' drawers, which a sandbox without the ERP does not draw (read in code only).

Related: docs/memory/ui/panel-drawer-default.md, docs/memory/ui/panel-light-draw.md, docs/memory/ui/panel-covered-page-still.md
