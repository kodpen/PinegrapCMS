---
name: form-new-fields-drawing
description: Drawing of the six new form fields in words, boards N1 to N6: star rating, scale, table question, ranking, picture choice and the "Other" option, with what each stores
---

## What is it?
- The drawing the owner chose (2026-12-04, agent channel message 355, `workflow/decisions-made-product-161.md`), line by line. Each board is one palette item of the Form group (the "Other" option is a switch) and one step.
- For every board: a label above, the field's own required mark and error line, keyboard use, a touch target of 44 px on a phone, and no script needed to answer and send.

## Board N1: "Star rating"
1. A row of five stars, 28 px, the chosen ones and those before them filled in the warning colour, the rest outlined.
2. Panel: "How many" (3 to 10, default 5) and "Shape" (Star, Heart, Number). Number draws numbered round buttons.
3. Stored: the number chosen. Arrow keys move, a second click on the chosen star clears a field that is not required.

## Board N2: "Scale"
1. Eleven equal buttons 0 to 10 in one row, the chosen one filled in the primary colour; under the row a muted text at each end.
2. Panel: "From" (0 or 1), "To" (5 to 10), "Left text", "Right text" (defaults "Not at all", "Extremely").
3. Under 480 px the buttons wrap into two rows; the end texts stay at the ends. Stored: the number.

## Board N3: "Table question"
1. A table: the first column the statements (rows), the head the answers (columns), one radio per cell. Starts with two rows and three columns.
2. Panel: "Rows" and "Columns", each a list edited as the Options panel edits options.
3. Under 576 px each row becomes a card: the statement, then its answers one under the other.
4. Stored: one answer per row; a required table asks every row.

## Board N4: "Ranking"
1. The options as a list of rows, each with a grip, its place number and its text; dragged by the grip, and moved by the "Move up" / "Move down" buttons at the right of the row.
2. Panel: the options (Options panel). The visitor sees them in the designed order.
3. Stored: the options in the visitor's order, first place first.

## Board N5: "Picture choice"
1. Tiles in a row, each a picture with its text under it; the chosen tile has a 2 px primary frame and a tick at its corner. Three tiles a row, two under 576 px.
2. Panel: "Choose" (One, Several) and the options, each with "Picture" (the media picker) beside its text.
3. Stored: the chosen option's text (texts for Several). The picture's alternative text is the option's text.

## Board N6: the "Other" option
1. Options panel of a radio group, check boxes and a picture choice: the switch "Add 'Other'". On: a last option "Other" is drawn, its text editable.
2. Choosing it opens a text box beside it ("Please tell us"); required while it is chosen. Hidden again when another answer is chosen.
3. Stored: the text typed, marked as the "Other" answer, so that a summary counts it under "Other".

Related: docs/memory/designer/custom-form-surveys.md, docs/memory/designer/designer-form-palette-and-fields.md, docs/memory/designer/custom-form-options-and-rules.md
