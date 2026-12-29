---
name: form-kinds-steps-hunt
description: Bug hunt of the Star rating, Scale, Table question and Ranking form fields and the rules on field groups and steps (2026-12-12): what was fixed, what read clean, what was left
module: custom_form_kind
---

## What did the hunt look at?
- The Star rating, Scale question, Table question and Ranking fields and the "Show this step if" rule, built in the designer (palette, tree, Form Field panel), filled on the site at 1,440 and 390 px and read in Submitted Forms, Edit Submitted Form, the export and the Summary tab, light and dark.
- How to build one on a sandbox: `add_system_style.php` makes a design; "Özel Form" from the Sistem tab, then the Form palette items put in with Enter on the focused item (it goes into the selected box); Ctrl+S saves. A rule on a step can be written into the widget's `shared_components.tree_json` and saved again from the designer.

## What was fixed?
- A refused table question row showed its error inside the last answer's cell: the radio left the row's line and the columns shifted. `pg_form_mark_invalid_controls()` and the check script's `place()` put it last in the row's statement `th` now.
- The browser's required message named the whole table ("Our service is required."), the server the row: the script's `label()` reads "Table · Row" from the legend and the `th`'s own text.
- A refused ranking (one option twice) put its error inside the last row's flex line, squeezing the option's text; it goes right after the `ol` now, on the server and in the browser.
- Edit Submitted Form showed a ranking's answer in a two-line box: `pg_cf_ranking_control()` stores `rows` = the number of options (2 to 20); a form takes it at its next design save.

## What read clean?
- Site: stars, scale and table by keyboard (arrows, focus ring), the rating's click-to-clear, the scale's two rows of six at 390 px, the table's cards at 390 px, the ranking's buttons and focus after a move; a failed send keeps every kind's answer.
- Stored answers, the CSV export (a ranking's lines in one quoted cell), the Summary tab's averages, rows and ranking places checked against three sends.
- A rule on step 2: "Step 1 of 1" while it is hidden, Next and "Step 2 of 2" once it holds; the fields under it saved with `shown_with`. A hidden step holding Submit leaves no Submit, as the designer's amber warning says.

## What was left?
- Options and How many rows were opened, not driven through every change. Columns and "Try the form" were run by `december-studio-walks-left-untried-hunt.md`.

Related: docs/memory/designer/form-survey-fields-hunt.md, docs/memory/designer/custom-form-surveys.md, docs/memory/designer/custom-form-table.md, docs/memory/designer/custom-form-ranking.md
