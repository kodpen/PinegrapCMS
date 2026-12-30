---
name: decisions-made-product-482
description: Decisions made, product part 482 (2026-12-30, architect): a form field's translation switch is recorded in its row's column; the canvas only seeds a new row, and no save writes another page's design
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-481.md`.

## Where is a form field's translation switch recorded? (architect, 2026-12-30)
- Before: the canvas's control carried the switch (`props._cf.translate`); on a design save true or false won over the row's `form_fields.translate_values`, an absent value kept the row's (`pg_cf_translate_flag()`).
- How it came up: a record widget lists the fields it sends to the translation, and it can stand on another page than the form. A switch written from there to the column alone would be turned back by the form page's next save.
- Decided: for a field that has its row, the column is the record. The canvas's value only seeds a new row (a template, a copy, a new control).
- The list writes the column alone, carried by the design save; the server asks the form page's edit right again for each form; no save writes another page's design.
- The Form Field panel's switch goes the same road and travels only when it was touched in that session; the panel shows the row's value.
- Not built: writing the switch into the form page's design from another page.
- Read in code when decided, not run.

## What holds it?
- Tests, red first: the list's value survives the form page's next save; the panel's switch still writes; a template's new control keeps its seed; restoring an older version of the form's page does not change the switch; without the edit right on the form's page the switch is closed with its reason and the server refuses.
- Product, shipping and billing forms are never written; text box and text area only.

Related: docs/memory/designer/custom-form-translate-switch.md, docs/memory/workflow/decisions-made-product-480.md
