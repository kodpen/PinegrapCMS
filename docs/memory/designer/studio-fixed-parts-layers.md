---
name: studio-fixed-parts-layers
description: What stands over what in the Page Design Studio and its Preview window: the fixed bars, buttons and sheets, what gives way on a phone width, menus in a low window, how it was looked at
module: designer
---

## What is the order in the Preview window?
- From the top: the "Preview as" bar with its menus, sheet and "Check all cases" (`#pg-pva`), the foot bar of "Edit content here" (`#pg-re-foot`), its side panel (`#pg-re-side`), its marks and menus (`#pg-re-layer`). All start at 2147483640, over the page's own parts. "Hotspots" (`#pg-pv-hotspots`): `preview-as-bar.md`.

## Where does a field's sheet stand on a phone width?
- Up to 560 px the calendar, the picture menu and the text bar are sheets that end where the foot bar starts (`bottom: var(--pg-re-h)`): that bar is always there under 900 px, a layer above them. "Hotspots" is away while one is open (`pg-re-popped` on `html`).
- Symptom before (#21661): from the 7th on the calendar's days lay under the foot bar and could not be pressed.
- The rule names `#pg-re-layer .pg-re-pop`: the side panel's formatted text field has a text bar of the same class, which must stay in its row.
- The "Fields" sheet is never higher than the room between the two bars; its first rows lay under the "Preview as" bar.
- "Hotspots" takes no `right`: with its `left` a button is stretched (1176 px wide at 1440 px before #21661).

## What does a menu do in a low window?
- The page tab's menu, the View menu and Find & Replace scroll when the window is lower than they are (a phone on its side, 844 × 390). A new fixed menu of the Studio needs the same: `max-height` and `overflow-y: auto`.
- The frame itself is at least 500 px high and the page scrolls to it, so a docked drawer's foot is reached by scrolling.

## Is there room to leave for a phone's bottom bar?
- No: neither the Studio nor the Preview's document asks for `viewport-fit=cover`, so the browser keeps the page off that area and `env(safe-area-inset-bottom)` is 0.

## How is it looked at?
- Open each bar button, rail and strip at 390, 768 and 1440 px and ask `elementFromPoint()` at the centre of every control of what opened; a control under another layer, or outside the window with nothing to scroll, is a fault. The page lock of an ended run must be cleared first.

Related: docs/memory/designer/record-edit-in-place-preview.md, docs/memory/designer/designer-frame-stacking-and-tabs.md, docs/memory/designer/designer-narrow-screen-bars.md
