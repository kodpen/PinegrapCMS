---
name: image-editor-svg-words
description: "Take the words out" in the Artifact Canvas: the texts of an imported SVG become text layers through the action svg_words, the art stays in one piece; Break apart by the same rule, what stays and why
module: image_editor, image_editor_words
---

## How does a person get the words out of an imported drawing?
- The panel of one unlocked imported SVG with texts says "13 texts in this drawing cannot be edited or translated."; "Take the words out" makes them text layers and keeps the art whole, "Break apart" makes a layer of every part, its texts text layers too. One undo step each. Before #18881 Break apart left texts as pictures of words.
- A notice counts them ("11 texts are layers now, 2 stayed in the drawing."); the closed fold "Texts left in the drawing" names each with its reason, after Break apart on the panel of the part that holds it. "Take the words out" is not offered again while only those are left.
- A text left by an older Break apart (an svg layer of kind `text`) has the row "Make it a text layer".

## Who decides which text can be a layer?
- The server alone: `pg_image_editor_action_svg_words()` cleans the markup as Import does and answers `ws_canvas_words_svg()`'s layers (`workspace/agent-canvas-words-apart.md`). No JavaScript twin of the rule: a new reason is written there, with its text `svgWord_<reason>` in `pg_image_editor_strings_svg()`; a test compares the two.
- The browser prepares one thing, as it alone knows where letters stand: `svgWordsMarkup()` writes a part of a line in another colour as a text with its own x, its gradient put in the drawing's space. A split that moves a letter by more than half a pixel is dropped and that text goes whole.

## Why does a word stand where it was drawn?
- Fonts are loaded first (five seconds at most): measured in a fallback font, every split and box is wrong.
- The server places a line by estimated letter widths and heights; `wordsFit()` gives the box the browser's own size and moves it so that its first line and aligned end stay, along the text's turn. Without it words stood about one pixel low.
- `wordsPlace()` maps the server's units to the layer's box, turn, mirror and opacity; a layer stretched unevenly, mirrored or blended keeps its texts, named as such.

## Where are the reasons kept?
- In the open editor's memory, by the drawing's markup, never in the document: after a reload the note and the button are there again and the button tells the reasons anew.

## What do the two test scenes give?
- `scene.svg`: 12 text layers of 13 texts (the title is two), "TR" and "EN" on the cube stay (slanted). `scene-plain.svg`: 14 of 14. Break apart gave no text layer in either before.
- Pixels more than 64 of 255 off the imported drawing, words taken out: 0.15 % and 0.18 %, all at letters' edges.
- `scene-plain.svg` against the browser's own drawing (`image-editor-svg-picture-frame.md`), Import and Break apart: 0.91 % before that change, 0.46 % after; an agent's split 3.85 % and 3.41 %.

Tests: `tests/image_editor_svg_words_test.php`.

Related: docs/memory/ui/image-editor-import.md, docs/memory/workspace/agent-canvas-words-apart.md, docs/memory/ui/image-editor-panel-parts.md
