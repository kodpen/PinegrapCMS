---
name: bound-section-part-canvas
description: A widget part the server fills, on the canvas: no text typed into it, the Data view part is not deleted alone, Delete on it asks to delete the widget (PR #16651, #17193)
---

## Can text be typed into a part the server fills?
- No. An empty part bound to a section (`_bindings.section`) takes no text: a double click selects it and the toast says "The site fills this part when the page is drawn — nothing is typed into it here." (`_sdSectionFilledPart()` in `setupInlineEditing()`).
- Still editable: a part with its own text (a bound button), a part whose children the page keeps (`_SD_SECTION_KEEPS_CHILDREN`, `_SD_BOOKING_KEEPS_CHILDREN`, a Data view part holding a chart: `data-view-chart-open.md`) and a step break (`form_step`, its text is the step's title).
- Before #16651 an empty bound part counted as "an element with no children yet", so a double click turned it into a text box and the words typed were saved and printed on the site before the server's output.

## What keeps the hint out of a text edit?
- The hint, or the sample that replaces it, is marked `data-sd-section-hint`, `contenteditable="false"` and `user-select: none`; `_SD_INLINE_CHROME_SEL` lists it and `.sd-ghost` (the drawn Data view, ghost records), so an edit of a part with text never reads them back into its text.

## Can a bound part be deleted?
- Optional section parts (CAPTCHA, offers, sign-in buttons) are deleted as any element.
- Required ones are listed in `_SD_REQUIRED_SECTIONS` (`data_view`, and `data_chart`, an opened chart's drawing). `_isDeleteProtected()` protects the part and any area holding it, as for a loop area. It can be copied; a move out of its widget stays refused with a toast (`_blockDeleteWithToast()` in `_sdPlacePart()`, the drag rules).
- Why: deleted, the canvas showed the empty widget's "Drag and drop an element" box and no view, only Undo brought it back; the site puts the view after the layout (`data-view-widget.md`).

## What does Delete on a protected part do?
- It asks (`_sdDeleteProtectedAsk()`, `pgConfirm`): "This part cannot be deleted on its own: the widget draws in it. Delete the whole widget "{name}" from this page?" with "Delete the widget" and Cancel. Confirmed, the widget's placement on the open page (`_sdPlacementOnPage()`) is deleted through `onDelete()`, as Delete on its outer, green box: one Undo brings it back, the widget stays in the System list.
- Reached from the key, the element toolbar's Delete (not dimmed where the question can be asked, titled "Delete the widget…"), the tree's and the canvas's menu, the command palette: all go through `onDelete()` or `_sdDeleteProtectedAsk()`.
- Not asked, the toast stays and says where the widget is deleted (`_sdWidgetDeleteCase()`, pure): several elements selected ("select only its outer, green box"); the widget placed inside a shared component, not on the page (deleting there changes every page showing it); the open page does not show the widget, its placement is locked, or the layout is opened on its own.
- Why: a person who wanted the widget gone clicked the part they saw and read the old refusal toast as "a Data widget can never be removed" (issue #17193). Owner (2026-12-20): Delete on such a part may ask whether the widget is to be removed.

## What name does the Data view part show?
- "Data view (filled from the chosen Data table)", from `_sectionLabels` in the canvas draw: `_getSystemWidgetRegionType()` returns `form_list_view` for a Data widget, so `_sdSectionOptions()` is not reached.

## Where are the widget's options while the part is selected?
- One click away, by the widget switch under the identity row ([[widget-switch-in-options]]).

## Where is it tested?
- `tests/designer_section_part_test.php` (both predicates under Node, the hooks); `tests/designer_delete_widget_ask_test.php` (`_sdWidgetDeleteCase()` under Node, the delete hooks).

Related: docs/memory/designer/data-view-widget.md, docs/memory/designer/product-name-sku-and-canvas-placeholders.md, docs/memory/designer/designer-canvas-overview.md
