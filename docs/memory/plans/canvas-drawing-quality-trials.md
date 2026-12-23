---
name: canvas-drawing-quality-trials
description: What the Artifact Canvas made of one scene on 2026-12-23: an SVG in one layer, split, words added after, own layers only, a 3D render; the words' way into another language, with the figures
---

## What was tried, and where?
- A blank install of development at `6a4bcd6a4`, drawn by its own editor in Chromium; the server's painter with Imagick, `rsvg-convert` standing in for ImageMagick's librsvg reader. No running site was touched.
- The scene: `canvas-drawing-quality/scene.svg`, 1200 x 675, 15 KB, as a model writes one: groups, a class rule, blurs, clay-like light, 13 texts (nine in turned groups, a title in two colours, two on slanted faces).
- "Off" is the share of pixels that differ by more than 8 of 255 from the browser's own drawing of the file.

## How near does each route come?
- One layer: 0.08 % off. No word is a text layer.
- `layers: "split"`: 7.8 % off, shadows end in straight edges, arms and brows are cut; no word is a text layer. The stage shows it whole. The editor's Import, Break apart and Save give the same cut picture.
- The same split with every layer painted as a picture of the whole board (a patch in the test page only): 0.25 % off, 47 layers in 0.3 s. So CQ1 is worth its step.
- Words written at the top level without a class: 11 of 14 become text layers, but the split is still cut.
- Works today, by hand: the art as one layer, then `add` for the words alone with `layers: "split"`, then the art that lies over them. Art whole, 11 of 14 words. CQ3 makes this one call.
- `scene-plain.svg`, the same scene by the recipe without a filter: that way the art is 0.12 % off and 14 of 14 words are text layers. The server's painter draws it (art 0.32 % off) and its English picture too, in 0.4 s each; a drawing with a filter it leaves to a browser.
- The canvas's own layers alone, as an agent may add them (text, rectangle, ellipse, line, icon): a tidy flat card. No arms, no volume, no light from a side, no glow. Refused: a layer's blur, a see-through stop, a centre off the middle, an inner shade. Weight 800 became 700 and looks sent with `add` were dropped, both without a word.
- A 3D render (WebGL) opened from Files as a JPEG, nine words laid on it, saved over: it stays a JPEG, 50 KB to 68 KB.

## Do the words reach a page in another language?
- Yes, for a canvas or a photo saved into Files by a person: its words entered the translation store, and once each had an English text an open panel page drew the English picture in 10 to 14 s; the page under `/en/` then showed it, in a record's rich text too.
- The waiting row of a picture in a record came only with the first visit of the English page (CQ7).
- A canvas an agent saves into Files: no version, no words, in every format (CQ4).
- An imported SVG in one layer has no words; one broken apart has them as SVG text, which the store does not read (CQ5).
- An SVG with pictures inside it: refused over the API; in the editor "Saved", with no version and no words (CQ2, CQ6).

## What else was measured?
- Letter spacing: the "a" of "Tarih" at 32.0 px in place of 26.5 (CQ10). A word in an svg layer: painted in a font of the computer (CQ11).
- A thick-stroked box with round corners, 24 wide, taken apart: the outer half of its line is gone. A circle over the edge of an imported SVG: cut in the saved picture, whole on the stage (CQ1).
- The saved canvas is a PNG of 624 KB; asked for by a browser that takes WebP it is sent as 39 KB.

## How is it run again?
- On a sandbox (`tools/setup_sandbox.sh`): make the document with `ws_canvas_from_svg()`, draw it with `PgImageEditor.parts.M.canvasOpenDoc()`, `layersReady()` and `drawArtboard()` as `workspace_canvas_picture.js` does, and compare with a screenshot of the SVG at scale 1.

Related: docs/memory/plans/canvas-drawing-quality.md, docs/memory/plans/canvas-drawing-quality-recipe.md
