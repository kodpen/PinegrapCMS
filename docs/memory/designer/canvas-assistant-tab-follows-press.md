---
name: canvas-assistant-tab-follows-press
description: Artifact Canvas right panel: with the Assistant tab open, pressing a tool, Versions, Layers or Options brings the Layers tab back; choosing layers on the stage keeps the Assistant
module: image_editor
---

## What switches the right panel back from Assistant to Layers?
- A press that belongs to the Layers tab: another tool (the rail, a menu item, Import's Free photos), Versions in the top bar, Layers on the rail, or the selection bar's Options on a phone. The tab chosen is kept (`pgie.panelTab`), as a press of the tab does.
- Choosing or clearing layers on the stage, a redraw, an answer's steps and closing the sheet keep the Assistant: people pick layers to ask the assistant about them (scope Selection, `ui/image-editor-assistant.md`).
- Owner report (2026-12-19): with the Assistant open, pressing Versions or a tool left the talk in place and the person had to switch tabs by hand.

## How does it work?
- `assistFollow()` in `pg_image_editor_assistant.js` runs at every panel drawing where the tab holder stands. It keeps `{ tool, versionsOpen, layersOpen, sheetOpen }` from the last drawing in `assistSeenPanel`.
- `Editor.assistLeaves(before, after)` is the rule: the tool changed, or Versions, the layers list or the sheet turned open. Then `assistTab` becomes `layers` before the panel is drawn.
- One rule for every entry point: the presses that open a panel all change one of those four fields and redraw, so none of them needs its own hook.

## Where are the tests?
- `tests/assistant_canvas_test.php` `test_assistant_canvas_leaves_for_layers_tab`: the rule, layers chosen keeping the Assistant, Versions and a tool bringing Layers.
- Sandbox (2026-12-19), with `pg_assistant.min.js` added to the page by hand (no assistant is set up there): at 1440 px, Versions, Layers and the Text tool each switched the tab to Layers, and a click on the stage kept Assistant. At 390 px, the Text tool pressed with Assistant open showed Layers in the sheet.
