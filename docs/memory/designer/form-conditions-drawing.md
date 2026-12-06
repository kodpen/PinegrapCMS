---
name: form-conditions-drawing
description: Drawing of a designed form's wider conditions in words, boards C1 to C3: the condition rows of the Form Field panel, the rule on a field group and a step, the canvas switch "Try the form"
---

## What is it?
- The drawing the owner chose (2026-12-04, agent channel message 354, `workflow/decisions-made-product-161.md`), line by line. A step builds every line of its board; a part the look has is the look's.

## Board C1: the condition rows (Form Field panel, "Shown when" and "Required when")
1. Head "Show this field if" ("Require this field if" for the other rule). No condition: one pick list reading "— Always shown —" ("— Never required by a rule —").
2. A condition is one row of three parts: the other field (pick list of the form's other fields by label), the test (pick list), the answer.
3. Tests: "is", "is not", "is filled", "is greater than", "is less than". The last two are offered for a number, a rating, a scale and a date; "is filled" has no answer part.
4. Answer part for a field with options (list, radio group, check boxes, rating, scale): its options as a pick list that adds chips; a chip has "×". More than one chip means any of them.
5. Answer part for any other field: a text box (a number box for greater and less).
6. Under the rows the link "+ Add condition", up to three rows. From the second row on, one pick list before the rows reads "all of these" / "any of these".
7. A row is removed by its "×" at the right end. Removing the last row returns to line 1.
8. A rule whose other field is gone shows the row in the warning tint with "This field is no longer in the form."; the rule asks nothing until it is fixed.
9. A rule stored in the old shape opens as one row with "is" and its answers as chips.

## Board C2: a rule on a field group and on a step
1. A Field group and a Step show the same "Show this group if" / "Show this step if" rows in their panel. Neither has "Required when".
2. On the site the whole group, or the whole step, comes and goes; a hidden step is not counted in "Step 2 of 4" and Next passes over it.
3. A field inside a hidden group or step is treated as a hidden field: its value is dropped and its checks are skipped.

## Board C3: "Try the form" on the canvas
1. A switch "Try the form" in the selected Custom Form widget's bar on the canvas, off at every load.
2. Off: a field, group or step with a rule is drawn at 55 % opacity with its chip ("Shown when Delivery"); everything is selected and edited as today.
3. On: the form's controls take clicks and typing; the rules, the required marks and Back / Next act as on the site. A click on a control selects nothing.
4. On: the widget carries a green frame and the line "Trying the form. Nothing is sent."; Submit shows the same line and sends nothing.
5. Turning it off drops the values typed and shows every field again as in line 2. Nothing typed is ever saved into the design.
6. A phone: the switch stays in the bar with its label.

Related: docs/memory/designer/custom-form-surveys.md, docs/memory/designer/custom-form-shown-when.md, docs/memory/designer/custom-form-field-rules.md
