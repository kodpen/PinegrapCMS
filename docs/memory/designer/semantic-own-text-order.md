---
name: semantic-own-text-order
description: A semantic element's own text goes before its children in the page, canvas and generateHTML(); a link or button with its label last after them (_sdOwnTextFirst(); #16814)
---

## Where is a semantic element's own text written when it has children too?
- Before the children: a `p` with text "tail" and spans "A", "B" is `<p>tail` then the spans, "tail A B" to the visitor. Inside an inline element (`em`, `strong`, a text link) on one line: `<em>Sale\n    <strong>now</strong></em>`, joined with no line break where `_pg_inline_joins()` / `_sdInlineJoins()` say so ("Sale " + "now").
- Exception: a link or button whose `textPosition` is not `start` writes its label after the children (`$label_last` in `_render_tree_node()`, `_sdOwnTextFirst()` in the editor).

## Why this order?
- It is what the page writer (`_render_tree_node()` in `includes/fn/designer.php`) wrote and live sites served. Before PR #16856 the canvas drew the text after the children ("A Btail") and `_sdEmitNode()` wrote it last ("A B tail"); following the page writer changed only the canvas and the code view, never a saved page (#16814).

## How does the canvas draw it?
- `_sdCanvasOwnText()` draws the text before the children (a link's or button's label stays its virtual text, before or after by `textPosition`).
- `_sdCanvasNodeGaps(node)` gives the spaces with the own text: a `_sdGap` after it where the page writes a line break (always in a block element, inside an inline element unless joined), and one before a label written last (entry `children.length`). `buildNodeEl()` and the one-node redraw's `_sdCanvasGapSync()` both use it; the sync also sets the space before that label.
- The canvas now draws the space between an icon or span and a link's label, as the page shows it.

## Does the inline editor still edit only the own text?
- Yes: `_sdInlineOwnRun()` selects the first run (the own text), the gaps are skipped and `_sdInlineEditValue()` leaves them out (`canvas-gaps-inline-edit.md`).

## Where is it tested?
- `tests/designer_semantic_own_text_order_test.php` pins the page writer's bytes (block `p`, inline `em`, link label last/first, button) and checks `_sdEmitNode()` and `_sdCanvasNodeGaps()` in Node. `tests/designer_canvas_inline_gaps_test.php` draws an em with own text and a link label on a fake DOM through a redraw.

Related: docs/memory/designer/canvas-inline-spaces.md, docs/memory/designer/canvas-gaps-redraw.md, docs/memory/designer/canvas-gaps-inline-edit.md, docs/memory/designer/node-text-and-whitespace.md
