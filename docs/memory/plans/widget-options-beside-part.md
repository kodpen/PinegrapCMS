---
name: widget-options-beside-part
description: Plan (owner 2026-12-20): Delete on a part its system widget cannot do without asks to delete the widget; the widget's options are reached from a selected part by a switch; steps WB1, WB2
---

## Why?
- Owner (2026-12-20): a person who wants a system widget gone selects what they see (the Data view, a loop area) and presses Delete; the toast only refuses. Delete there may ask whether the widget is to be removed.
- Owner (2026-12-20): while a part inside a system widget is selected, the widget's own options are to be at hand in the panel, never mixed with that part's settings.
- A click on the canvas lands on a part, never on the widget's outer box; only the comments widget and the custom form have a way from a part to the widget's settings today (`designer/comments-widget-panel.md`).

## WB1: Delete asks (issue #17193)
- As the issue says: Delete on a part `_isDeleteProtected()` refuses opens a confirm that offers to delete the widget's placement on the open page; where it cannot be asked, the toast stays and says where the widget is deleted.

## WB2: the widget switch in the Options panel
- Where: the Options panel, one row under the identity row and above the tabs Content, Style, Advanced, drawn whenever the selected element lies in a system widget's own layout (found by `_findParentInShared()`), for every widget kind.
- What: a two-button switch copied from the Design examples screen. Left: the part's name as the identity row gives it ("Data view", "Loop area", "Button"). Right: the widget's name with the System mark in the tree's green. The left one is pressed (`aria-pressed`).
- Right button: the panel shows the widget's options exactly as when its outer box is selected. The selection moves to the widget's placement (`_sdPlacementOnPage()`, on the page first, else the nested one), as `_sdOpenWidgetSection()` does: the widget's sections all read `selectedNode`, so no second subject is given to the panel. The part is remembered.
- While a part is remembered: the widget's panel carries the same row, the right button pressed, the left one naming the part; on the canvas the part keeps a dashed outline in the selection colour and its row in the tree a quiet mark. The left button selects the part again, on the tab and at the scroll it was left.
- Forgotten: another element is selected on the canvas, in the tree or by the keyboard; the part or the widget is deleted, also by Undo; another page is opened.
- Kept apart: no option of the widget is drawn among the part's sections and none of the part's among the widget's. The search and "Only what I changed" work on what the panel shows.
- A widget kind may name the section its side opens on (comments `sd-cmt-settings`, a custom form `sd-sw-cf-source`); the others open at the top.
- What it meets on the screen: the "Comment settings" button and the custom form's settings button on top of a part's panel give way to the row; the comments-off warning stays under it; the two element toolbar buttons call the same switch, so the part is remembered there too.
- Under 300 px (`designer/designer-options-narrow.md`): the buttons keep their icons and cut the names with an ellipsis, the full names as titles.
- The pure part (which widget a node belongs to, which placement, when the part is forgotten) is a module tested under Node; texts through `_sdT()`.
- Screen check: a Data widget, a list widget, a custom form and a comments thread, at a wide panel and under 300 px.

## Which steps are there?
- Done: WB1 #17225.
- WB2 (L) The widget switch in the Options panel, as written above; one worker, in `style_designer.src.js`.

## Close-out (with WB2)
- `designer/widget-switch-in-options.md` (new); `comments-widget-panel.md`, `custom-form-settings-shortcut.md`, `bound-section-part-canvas.md` and `designer-options-overview.md` corrected; this file is deleted.

Related: docs/memory/workflow/decisions-made-product-269.md, docs/memory/designer/bound-section-part-canvas.md, docs/memory/designer/designer-options-overview.md
