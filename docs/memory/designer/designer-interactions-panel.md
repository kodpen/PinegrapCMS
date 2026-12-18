---
name: designer-interactions-panel
description: Interactions section of the properties panel and on the canvas: nodes, rows, _sdFxSet(), undo, canvas binding, Play button, code view back to props._fx.
---

## Where is the section, and on which nodes?
- The Interactions section of the properties panel (`propsInteractions()`, after Search and SERP), only on nodes `_sdFxTakes()` accepts: semantic and grid nodes, components but the language switcher (I4, #1998), and the content types whose markup carries the node's attributes (designer-node-attributes.md).
- Rows follow the effect and the trigger (distance only for slides, stagger for load/view, Every time for view, Top offset for sticky, Speed for parallax, Start scale / Start opacity / Start offset for Zoom / Fade / Rise on scroll, Duration and Delay for Count up, offered on text nodes only: designer-interactions-count.md). `_sdFxSet()` writes one field and normalizes, so switching the effect keeps the timing and drops what no longer applies, the start too (each effect's is its own unit).
- Switching the effect drops the distance too, unless both are slides: Blur in reads it as px of blur, Rotate in as degrees (#12025).
- None deletes `_fx`.
- A scroll-linked effect gets a note on how it follows the scroll, and Zoom on scroll starting above 100 % one to set Overflow to Hidden on the element around it (else the page scrolls sideways). It has no trigger, so no Play button.

## How are undo and redraws handled?
- A choice is one undo step and redraws the panel; a typed number is one undo step per focus (`_sdUndoBeforeFirstInput()`) and redraws the panel on leaving it, showing the clamped value.

## How does the canvas show it?
- `_sdApplyNodeAttrs()` writes the `_sdFxAttrs()` attributes on the canvas element (a panel copy of the names gives way). `_sdFxCanvas()`, after `_sdScrollers()` in every render, loads `_sdFxScriptUrls()` into the frame once, in order (`#pg-fx-js`, `pgFxEditing = true`) and calls `pgFxBind(canvasDoc)` after later renders.
- With `pgFxEditing` only the first bind plays entrances; a node drawn again by a later render shows in place (`pg-fx-armed`, no start state), so an edit does not replay the page. `bind()` forgets records of nodes no longer in the document. A paused canvas answers reduced motion (`_sdMotionShimFn()`), so nothing moves; the Animations button resets the frame and the entrances play once.
- "Play on the canvas" (rows with a trigger, and Count up) calls `_sdFxReplay(node)` → `pgFx.replay(el)`: the transitions are set `important`, so they beat `body.sd-motion-paused`; afterwards the node's own transition comes back. Sticky gets `position: sticky` from the script where no head style gave it.
- Checked in Chromium on a static page (I3): load and view entrances, hover, replay under the paused rule. The designer itself was not run.

## What does the code view do with the attributes?
- The code view hands `data-pg-fx*` edits back to `_fx` (`_sdCodeSetFxAttr()`, beside `_sdCodeSetTitleAttr()`); a `data-pg-fx-*` typed on a node with no interaction stays in `_attrs`.
- The editor's HTML (code view, Preview, revision compare) writes a content node's interaction even when it is the node's only attribute: `addGlobalAttrs()` counts `_sdFxAttrs()` among the attributes that make it write. Before #9018 a heading or picture with nothing but an effect lost it, so the Preview did not play it; the page was right.
- Tests: `test_designer_fx_panel` in `tests/designer_fx_test.php`, `test_designer_code_view_interaction` in `tests/designer_code_view_attrs_test.php`.

Related: docs/memory/designer/designer-interactions.md
