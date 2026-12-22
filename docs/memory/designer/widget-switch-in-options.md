---
name: widget-switch-in-options
description: The widget switch in the designer's Options panel: from a part inside a system widget to the widget's options and back, the remembered part, when it is forgotten
---

## What is it?
- One row under the identity row, above the tabs Content, Style, Advanced: a two-button segmented control (`.pg-seg`, `.sd-ws`). Left: the selected part, its icon and name as the identity row gives them. Right: its system widget, the `bi-cpu` mark and the name in the Overview's green (`--sd-success`). The side shown is pressed (`aria-pressed`).
- Drawn for every widget kind, whenever the selected element lies below the root of a system widget's own layout. Not drawn for the widget's own placement, an element of an ordinary shared component, several elements, an element inside a text's words, the content level's read-only panel, and where the open page does not show the widget (its layout opened on its own).
- Owner (2026-12-20): from a selected part the panel reaches the widget's options, and the two sets are never drawn mixed (`workflow/decisions-made-product-269.md`).

## What does each button do?
- Right: selects the widget's placement (the copy the part was picked in, [[widget-copies-on-canvas]]; else on the page first, else inside a component on the page), so the panel is the one of its outer box, on Content. No second subject is given to the panel: every section reads `selectedNode`.
- A kind may open on a section of its own (`SECTIONS` in the module): comments on `sd-cmt-settings`, a custom form on `sd-sw-cf-source`; the others open at the top. A new kind is one line there. The scroll is at once, never smooth: the lists a panel asks for draw it again at the scroll it has then, which left the first opening at the top (#17712).
- Left: selects the part again, on the tab and at the scroll it was left (`_sdWsStart`, read once by `renderProperties()`).
- The element toolbar's "Comment settings" and "Form settings" buttons call the same switch. The keyboard focus stays on the pressed button over the redraw.

## What is remembered, and until when?
- `_sdWs`: ids, not objects (`PGWidgetSwitch.keep()`), as Undo puts new objects in their place. Each reader asks `_sdWidgetSwitchPart()`, which drops the memory once it no longer counts (`holds()`); no selection path has to clear it (about a hundred places write `selectedNode`).
- Forgotten: another element or several selected, the part or the widget deleted, also by Undo, another page opened. A part gone while its widget is shown leaves the widget's panel without the row.
- Meanwhile the part has a dashed outline on the canvas (`.sd-ws-part`, set with the selection marks in `_sdPartSelMark()`) and its Overview row a dashed line (`li.sd-tree-ws`).

## What gave way to it?
- The "Comment settings" and "Form settings" buttons on top of a part's panel. Their warnings stay there: comments off (`_sdCommentsOffNote()`), a form that notifies nobody (`_cfSilentNote()`).

## Where is the code?
- Pure: `assets/js/pg_widget_switch.js` (`window.PGWidgetSwitch`: `widgetOf`, `placement`, `keep`, `holds`, `section`), in the designer's bundle before the core, since the panel draws at once and cannot wait for a part. `_sdPlacementOnPage()` asks its `placement()`.
- Core: the block "The widget switch" of `style_designer.src.js`. The editor's chrome is dark in both panel themes, so `.sd-ws` maps the control's `--pg-*` tokens to the `--sd-*` ones.
- Under 300 px both names are cut with an ellipsis; the icons stay and the titles hold the full names.

## Where is it tested?
- `tests/designer_widget_switch_test.php`.

Related: docs/memory/designer/widget-switch-hunt.md, docs/memory/designer/comments-widget-panel.md, docs/memory/designer/custom-form-settings-shortcut.md, docs/memory/designer/bound-section-part-canvas.md, docs/memory/designer/designer-options-section-cards.md
