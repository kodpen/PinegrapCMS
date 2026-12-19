---
name: bound-section-part-canvas
description: A system widget's part bound to a section the server fills, on the canvas: its hint is never typed into, an empty one takes no text, the Data widget's view part cannot be deleted (PR #16651)
---

## Can text be typed into a part the server fills?
- No. An empty part bound to a section (`_bindings.section`) takes no text: a double click selects it and the toast says "The site fills this part when the page is drawn — nothing is typed into it here." (`_sdSectionFilledPart()` in `setupInlineEditing()`).
- Still editable: a part with its own text (a bound button), a part whose children the page keeps (`_SD_SECTION_KEEPS_CHILDREN`, `_SD_BOOKING_KEEPS_CHILDREN`) and a step break (`form_step`, its text is the step's title).
- Before #16651 an empty bound part counted as "an element with no children yet", so a double click turned it into a text box: the hint ("Section: data_view") was selected, typing replaced it, and the words were saved as the part's text, printed on the site before the server's output.

## What keeps the hint out of a text edit?
- The hint, or the sample that replaces it, is marked `data-sd-section-hint`, `contenteditable="false"` and `user-select: none`; `_SD_INLINE_CHROME_SEL` lists it and `.sd-ghost` (the drawn Data view, ghost records), so an edit of a part with text never reads them back into its text.

## Can a bound part be deleted?
- Optional section parts (CAPTCHA, offers, sign-in buttons) are deleted as any element.
- Required ones are listed in `_SD_REQUIRED_SECTIONS` (now only `data_view`). `_isDeleteProtected()` refuses the part and any area holding it, as for a loop area: Delete, the toolbar's Delete (dimmed, titled), the menu and a move out of its widget. The toast: "The Data widget draws its chart or table in this part — it cannot be deleted." (`_sdDeleteRefusal()`). Copying it stays allowed.
- Why: deleted, the canvas showed the empty widget's "Drag and drop an element" box and no view, only Undo brought it back; the site puts the view after the layout (`data-view-widget.md`).

## What name does the Data view part show?
- "Data view (filled from the chosen Data table)", from `_sectionLabels` in the canvas draw: `_getSystemWidgetRegionType()` returns `form_list_view` for a Data widget, so `_sdSectionOptions()` is not reached.

## Where is it tested?
- `tests/designer_section_part_test.php` (both predicates under Node, the hooks).

Related: docs/memory/designer/data-view-widget.md, docs/memory/designer/product-name-sku-and-canvas-placeholders.md, docs/memory/designer/designer-canvas-overview.md
