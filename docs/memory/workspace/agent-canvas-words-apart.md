---
name: agent-canvas-words-apart
description: An agent's SVG with layers "words" (canvas_split_words.php): the art stays one svg layer, its texts and site pictures at any depth become layers; where the art is cut, what stays and the reason words
---

## What does layers "words" do?
- `POST channels/{id}/canvases`, an edit's `add` and `svg`, and the assistants' `draw_canvas` take `layers: "words"`: the art is the one imported layer of `one`, without the words and pictures taken out of it. `split` puts a layer on every element and loses what groups, blends and filters do together; `one` leaves no word a person or a translation can reach.
- A text is taken at any depth. Its place is its groups' transforms, its look their attributes and the style rules of one class, one element or one id, as the browser ranks them; group opacities are multiplied. Then the text layer is the one of a split (`agent-canvas-split-parts.md`).
- A linear gradient over the whole text becomes the layer's `grad`, its line worked out again for the layer's box; a circle in the box's middle a radial one. A stroke becomes `outline` (half its width, in parts of the size).
- An `image` naming a file the agent may use becomes a picture layer at any depth.

## When is the art cut?
- Only before an element drawn after a taken text (or picture) that lies over it: the art so far, the covered texts, then the rest. What nothing covers lies above all. Two texts that overlap keep their order. At most 8 art layers.
- "Lies over" is measured with turned boxes, a stroke and a filter's reach included; an outline without a fill (rect, line, points) covers with its lines only.
- Every art layer is an imported layer of its own as large as the board, with the definitions it uses and ids of its own, so each is drawn alone and Break apart works on it.
- An element with a `mix-blend-mode` drawn after a cut would lose what it blends with: it becomes a layer of its own with the layer's `blend` (multiply, screen, overlay, soft-light). Before another mode nothing is cut.
- A group with an opacity, filter, mask, clip or blend is never cut: a text covered inside one stays.

## What stays in the drawing, and how is it told?
- The answer has `words`: `texts` (how many became layers), `texts_left` (`text`, `reason`) and `pictures_left` (`name`, `reason`). Without the word `words` the key is missing.
- Reasons of the look: `filter`, `mask`, `clip`, `blend` (on the text or a group of it), `path` (on a path), `slant` (skewed, stretched or mirrored), `font` (not offered), `part` (a part of the line has a look of its own), `line` (letters placed one by one), `fill` and `stroke` (a paint the layer cannot hold), `style` (a rule of several parts, or a look it lacks).
- Reasons of the place: `covered` (the art cannot be cut there), `reused` (drawn through a `use`, a pattern or a symbol), `file` (a picture's file the agent may not use: it is not drawn).

Related: docs/memory/workspace/agent-canvas-layers.md, docs/memory/workspace/agent-canvas-split-parts.md, docs/memory/ui/image-editor-fill.md
