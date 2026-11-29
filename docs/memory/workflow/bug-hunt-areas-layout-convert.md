---
name: bug-hunt-areas-layout-convert
description: The bug hunt in the layout converters (2026-11-29, #12482): a switch losing the rest of a layout, echo statements dropped, a one-option check box drawn inside its old label; what was read clean
module: layout_convert
---

## Which area was it?
- `layout-convert` of `bug-hunt-areas-12.md`: `includes/fn/layout_convert.php`, the custom form converter (`pg_layout_form_convert()`, [[layout-form-converter]]) and the page type converter (`pg_layout_convert()`, [[layout-type-converter]]).

## What was fixed?
- A `switch` in a layout: in the custom form converter every `case …:` / `default:` part, and in both converters a part such as `break; default:`, was read as a block that is never closed, so all markup after the switch was dropped (the form's fields came back as "missing" rows in default markup). `_pg_lc_opens_block()` now decides for both: a label opens no block, the part opening the switch does.
- `<?php echo $x; ?>` (or `print`) was unknown code: the custom form lost its labels and button words, and a page type layout written that way always kept pieces dropped. `_pg_lc_echo_statement()` reads one echo or print statement as the printing tag; two statements in one part stay code.
- A check box or radio field with one option, drawn as the generator draws it (`div.checkbox > label > input` + words) or as Bootstrap 5 does (`div.form-check` with a label for the box): the fieldset replaced only the box, so it sat inside the old label, the option's words showed twice and the line before did not become the legend. A lone box's range now takes the wrappers holding only it and its own label.

## What was read and found clean?
- The CAPTCHA block and its wrappers, the office-use-only and SMS guards, the generated part's walk, the missing rows' insert point, ids and labels following them, `_cf` per control.
- The page type converter's frames (flag, capture, section, token, list, source), its else chain, the cut of a second form, the loop merge and the dropped rows' report lines.

## What is left?
- Boxes of one choice field with another field's control between them: the range from the first box to the last replaces that control too. Not met in any starter or generated layout.
- `h($field['N']['label'])` is not known (only the bare value is): it drops as code, the row's label kept in `_cf.label`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-12.md
