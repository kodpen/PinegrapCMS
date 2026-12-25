---
name: canvas-drawing-quality
description: Plan (owner 2026-12-23): drawings of a Claude artifact's quality on the Artifact Canvas, their words text layers a translation reaches; whole saves, words apart, a drawing recipe; steps CQ1-CQ15
priority: 10
---

## What is asked?
- Owner (2026-12-23): a site's drawings, or at least the words in them, should come from the Artifact Canvas, so that a page in another language shows them translated. Asked with it: whether the canvas draws at the level of a Claude artifact, and what it lacks for that, as a plan.
- Owner (2026-12-23, agent channel message 6015): urgent, for that day's beta: priority 10.
- Tried that day with one scene (`canvas-drawing-quality-trials.md`): an SVG kept as one layer is drawn as the browser draws it, so the drawing engine is not the gap. By the recipe (`-recipe.md`) all its words are text layers and its English picture comes by itself.
- The gaps around it: a drawing taken apart is saved cut; words inside the art are no text layers, so nothing translates them; an agent's save into Files drops the layers; the drawing guide has no word on illustrations; the canvas's own shapes have no soft edge and no inner light.

## What holds for every step?
- Read `ui/image-editor-overview.md`, `ui/image-editor-modern-looks.md`, `workspace/agent-canvas-overview.md` and `core/picture-text-overview.md` first.
- No schema change, no library; the SVG sanitizer's list is not widened; the document's limits stay (1 MB, no inline pixels).
- A save keeps what the stage shows, drawn by the editor or by the server. What the server cannot draw whole waits for a browser, as today.
- Nothing is lost in silence: a word, a picture or a look that cannot be a layer is named, to an agent in the answer, to a person on the panel.
- Words become the text layers there are today: no second store, no second way to draw a language's picture.
- A step that changes what is drawn measures `canvas-drawing-quality/scene.svg` (as a model writes one) and `scene-plain.svg` (by the recipe, no filter) before and after; its PR gives both figures.

## Which steps are there? (claim as `[plan:canvas-drawing-quality] CQ1 — …`)

- CQ1 (M) `free` A saved picture is whole: an svg layer is painted with its shadows, strokes and line ends, in the editor and on the server.
- CQ2 (S) `free` A save that cannot keep its layers says so, with the reason.
- CQ3 (M) `free` Words apart for agents: `layers: "words"` keeps the art in one piece and makes its texts text layers.
- CQ4 (S) `free` A canvas an agent saves into Files keeps its layers and words.
- CQ5 (M) `free` after CQ1 and CQ3: "Take the words out" in the editor, and Break apart by the same rule.
- CQ6 (M) `free` after CQ5: the pictures inside an imported SVG become picture layers.
- CQ7 (S) `free` A saved record's pictures wait for their translation as a saved page's do.
- CQ8 (M) `free` after CQ3 and CQ4: a picture with words straight into Files, over the API and MCP.
- CQ9 (M) `free` after CQ3: the drawing guide's Illustration part; `add` takes the looks.
- CQ10 (S) `free` Text: kerning kept with letter spacing; weights 500 and 800.
- CQ11 (S) `free` after CQ1: words left in a drawing are painted in the site's font.
- CQ12 (M) `free` Gradients: a see-through stop, the centre of a radial one.
- CQ13 (M) `free` after CQ12: Soft edge and Inner light on the canvas's own layers.
- CQ14 (S) `free` The server draws words by itself: it has the file of their font and keeps their aligned side.
- CQ14b (S) `free` after CQ10 and CQ14: the server keeps a font's pair kerning.
- CQ15 (S) after all, by the architect: both scenes drawn again by every route, the topic files corrected, this plan's files deleted.

What each changes: `canvas-drawing-quality-steps.md` (CQ1-CQ4), `-steps-2.md` (CQ5-CQ8), `-steps-3.md` (CQ9-CQ11), `-steps-4.md` (CQ12-CQ14b, left out, open).

Related: docs/memory/plans/canvas-drawing-quality-trials.md, docs/memory/plans/canvas-drawing-quality-recipe.md, docs/memory/ui/image-editor-import.md, docs/memory/workspace/agent-canvas-split-parts.md
