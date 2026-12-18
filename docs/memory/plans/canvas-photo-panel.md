---
name: canvas-photo-panel
description: Plan (owner 2026-12-18): the Artifact Canvas's Photo item on every canvas with a Photos mode of free photos and examples, Crop and Adjust on a picture layer; steps PP1-PP4
priority: 7
---

## What is it for?
- Owner (2026-12-18, agent channel message 3667, recorded in 3671; `workflow/decisions-made-product-254.md`): he had not known the canvas has free photos, and after picking one on a blank canvas "görsel düzenleme sol menüsü gelmiyor, hep görünür olsa ve içinde ücretsiz görsellerin olduğu bir bölüm olsa iyi olur ... birde varsayılan aramadan birkaç tane görünsün örnek".
- Today: Free photos (Openverse) is a row of Import's menu that opens a box (`ui/image-editor-openverse.md`). The rail's Photo item (`ui/image-editor-rail.md`) is drawn only for an opened photo, whose one picture its tools edit; a blank canvas lists Frame alone of that group, and a picture added to a canvas is a layer nothing crops or adjusts.

## Why priority 7?
- It and `canvas-modern-looks` are the owner's requests of one day and both work in the canvas's scripts, one step at a time. A six would wait behind that plan's twenty-one steps (`workflow/plan-priority.md`: at one priority the plan asked first).
- Architect (2026-12-18): 7, so its three steps go first; ML1 starts when PP3 has landed.

## What holds for every step?
- "What holds for every step?" of `plans/canvas-modern-looks.md`: own code, no schema, a field's absence is today's look, the same numbers on the stage and on a save, the server's own drawing leaves an unknown field to a browser, the step opens the canvas on a sandbox (a blank canvas, a photo, both themes, a phone's width).
- Screens and words: `plans/canvas-photo-panel-screens.md` (PP1), `plans/canvas-photo-panel-layer.md` (PP2, PP3, the assistants). Parts only from the panel's kit (`ui/image-editor-panel-parts.md`, `ui/image-editor-panel-use.md`).
- The Image item stays off the rail (owner 2026-11-04, `workflow/decisions-made-product-27.md`) and the Image panel stays what `ui/image-editor-image-panel.md` says. Redact and Select area stay an opened photo's.
- A way written here that the code refuses is asked of the architect, not replaced.

## Which steps are there? (claim as `[plan:canvas-photo-panel] PP1 — …`)
S under 400 product lines, M about 1,000.

- PP1 (M) `free` after #16383: a tool `photos` in `TOOLS`, first in `M.RAIL_GROUPS.photo` and in both rail profiles, so a canvas draws the Photo item where the photo rail does, with the modes Photos and Frame. Photos opens first on a canvas, Crop on a photo as now. Its panel is the Photos mode of the screens file.
  - Import's Free photos row opens that mode with the focus in its search field; the box goes. Tests: the profiles' items and modes, the examples' address, the kept answer. Its PR corrects `ui/image-editor-rail.md`, `ui/image-editor-openverse.md` and `ui/image-editor-import.md`.

- PP2 (M) after PP1: Crop on a canvas, for the one selected picture layer.

- PP3 (M) after PP2: Adjust on a canvas, for the one selected picture layer or filled frame.

- PP4 (S), by the architect, after PP3: close-out. The lasting rules to `ui/`; the PR body names `[NEW] Added a Photos panel with free photos, and crop and adjust for a picture on a canvas, to the Artifact Canvas`; ML7's duotone is told to join a layer's Adjust; this plan's files deleted.

Related: docs/memory/plans/canvas-photo-panel-screens.md, docs/memory/plans/canvas-photo-panel-layer.md, docs/memory/plans/canvas-modern-looks.md, docs/memory/ui/image-editor-rail.md, docs/memory/ui/image-editor-openverse.md
