---
name: widget-part-styling-hunt
description: Selecting and styling a part inside a system widget in the designer (#22480): which elements take no style, parent lookups for a part, what was fixed and what read clean
module: designer
---

## Which elements take no style, and what does the panel show?
- `_sdNoOwnBox(node)`: a loop area, a recipient loop area, a content Breadcrumb and Applied Offers. The site prints no element of its own for them, so a class or style reached nothing while the canvas showed it.
- `_sdNoOwnBoxNote()` stands in the place of the style rows (Options, Attributes, Styles, a multiple selection), the canvas draws no such look and there are no spacing handles. Style goes on the elements inside, or on what "Convert to design elements" makes.
- Not a carousel (its own settings), Messages or Variant Attribute: those two carry class and style to the page.

## How is a part's parent found?
- `findParent(node, tree)` reads the page's tree alone and gives null for a part of a widget or a shared component: the control then does nothing, silently. Use `_sdAnyParent(node)` or `_sdParentNode(node)`; a node by id beside another is `_sdNodeBeside(node, id)`.
- After a change outside the usual controls call `_sdOwnerDirty(node)`, or the widget is not saved.

## What was fixed in #22480?
- A click on a label's words pressed "Duplicate"; in a widget it chose the widget (designer-canvas-controls.md).
- A click on the picture or name in a dropdown's button chose nothing (designer-canvas-links.md).
- The Messages and Variant Attribute elements' style did not reach the page (messages-node-settings.md, variant-attribute-element-on-page.md).
- Shift+Click inside a widget took the two ends and left out what lies between.
- In a widget's table "Merge" stayed off, "Split" and "Responsive" changed nothing and a new column came last; a new tab missed its pane, a new slide its indicator.

## What read clean?
- Copy, paste, undo and redo of a card's part; two placements of one widget; a style and a merged cell saved, opened again and taken away again; the parts' class and style on the page against the canvas (product, cart, wishlist, sign-in).
- "Move into a class" lists the page's own elements only, so it makes no class inside a widget, where a custom style is off.

Tests: `tests/designer_widget_part_styling_hunt_test.php`.

Related: docs/memory/designer/widget-switch-in-options.md, docs/memory/designer/bound-section-part-canvas.md
