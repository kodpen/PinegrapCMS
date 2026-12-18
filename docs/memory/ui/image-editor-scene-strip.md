---
name: image-editor-scene-strip
description: The scene strip as a dock of every Artifact Canvas tool (CP1): its place by tool, the head and fold kept in the browser, the cards and their "…" menu, never on a picture
module: image_editor
---

## Where is the strip drawn?
- On a canvas in every tool, never on a picture (no `doc.artboard`). `M.sceneStripPlace(doc, tool, phone)`: 'stage' a dock at the stage's foot (`stageStripKey()` / `stageStripNode()`, which `renderMotion()` draws when the tool is not Animate); 'motion' a row of `Editor.motionDocks` under the Animate tool's play bar; 'sheet' first in the Animate sheet on a phone (cards only, no head). Null on a picture.
- The dock takes the stage's bottom as the play bar does (`stageInset`): a fitted canvas moves up, the selection bar stays above it.
- It is drawn again on a whole render (`sceneStamp`), a tool change or a fold, never on a drag's moves.
- Drawn again, the dock's strip and the Animate sheet's copy keep where they were scrolled (`sceneStripKeep()`), moved only as far as the open card needs to be seen (`M.sceneStripScroll()`); the card's "…" menu is placed after that. Before #13108 a redraw went back to the start: a picked card past the view was hidden and its menu opened at the window's edge.

## What does it show?
- Its head: "Scenes · {n}" ("1 scene" with one) and a fold button (chevron). A card a scene: thumbnail, number, the scene's own `name` (empty for most), a "…" button; the open one outlined; last "Add a scene", not drawn at `SCENE_MAX`.
- The Animate tool adds each scene's duration under its card and the transition button between two cards; the other tools draw neither.
- A card is at least 72 px wide, so a tall canvas's card still holds its number and "…".

## When is it folded?
- `M.sceneStripFolded(count, kept)`: the person's fold (true or false) wins; else one scene folds and two or more open it. A canvas opened as a presentation (`presentation: true`, `image-editor-new-presentation.md`) starts unfolded over the kept fold (`sceneFoldOpen`) until the person folds it there.
- The fold is kept in `localStorage` key `pgie-scene-strip-folded` ('1' folded, '0' open), for every canvas in that browser; without storage it lasts for the open editor.
- Folded, the head alone is one slim row with an "Add a scene" button.

## Where does a notice stand over it?
- The editor's notice (`showMessage()`) stands 16 px above the stage's dock (the strip or the animation bar, `stageBar`), not over it: at 1440 px it covered "1 sahne / Sahne ekle" (CD3 #16269). Measured when the notice shows.

## What does a card do?
- A press opens that scene; a mouse or pen drag reorders (`image-editor-scenes-play.md`); a finger scrolls the strip.
- "…" (`sceneMenu()`) opens the card's context menu, the same `M.menuList()` items as a right click: Duplicate, Move earlier, Move later, then Delete under a line. A closed scene opens first. Each is one undo step and calls what the scene panel calls (`addScene(true)`, `M.sceneDelete()`, `M.sceneMove()`).
- The scene panel and Delete or Backspace on the open scene stay the Animate tool's (`image-editor-scenes.md`).

## Where is it tested?
- `tests/image_editor_scenes_test.php`: the place by tool and phone, never on a picture; the fold by count and kept choice; the menu calling what the panel calls; the labels. `tests/image_editor_menu_test.php`: the scene menu's order.
- Opened on a sandbox at 1,440 and 390 px, light and dark, with 1, 2 and 12 scenes in Select, Text and Animate (the PR's Screen check).

Related: docs/memory/ui/image-editor-scenes.md, docs/memory/ui/image-editor-menu.md, docs/memory/ui/canvas-presentation-doors.md
