---
name: workspace-board-import-fields
description: A Trello import keeps custom fields: how a board's custom fields become the new channel's task fields and their values the tasks' values, what is cut or left out and how the preview says it
---

## What becomes of a Trello board's custom fields?
- They are the new channel's task fields, in the board's order, and their values the tasks' values (#19683). Before, the preview said "Custom fields are left out".
- Checkbox, date, number and text keep their type; a list is a status with its choices, a choice's colour the nearest label tone (`ws_board_import_trello_tone()`), none for Trello's "none".
- `display.cardFront` sets "On the card"; a file that does not say it leaves the switch on, as for any new field.
- Reader: `ws_board_import_trello_fields()` (pure, `board_import_trello.php`), on `customFields` and each card's `customFieldItems`. Each field passes `ws_task_field_rules()` and each value `ws_wtable_cell_check()`, as on the screen. Fixture: `tests/fixtures/trello/fields.json`.

## How are names settled?
- A second field of one name (case not counted) becomes "Budget (2)": a card may hold both values, so they are never folded as labels are. A field without a name takes its type's name.
- Choices: two of one exact name are one choice; one without a name is "—"; one cut at 60 characters into another's name gets "(2)".

## How is each value read?
- Number: text with a point, exponents too. The field keeps 6 decimals, the most there are, since Trello sets none. More places or over 15 digits are rounded and said; 10^15 and more is left out and said.
- Date: Trello writes UTC; kept on the site's clock. The field keeps the time when any card's value is not at midnight there.
- Text: over 10,000 characters it is cut and ends with "…". `<@user:12>` is untagged.
- Checkbox: the text "true" ticks; "false" is no value.
- An archived card's values are read as any card's and come with it.

## What is left out, and how is it said?
- Warnings of the preview, each with its count: `fields_over` (past 50 fields), `fields_unusable` (unknown type, a list without choices), `field_choices_over` (past 50 choices), `field_values_left` (its field or choice is not in the file or was left out, a value its type does not take), `field_values_cut` (rounded or cut).
- Past a limit, fields and choices that a card uses come before those none does; order stays the board's.
- `counts.fields` is the pill "n fields" in "Check" and the last part of `summary`; the API and `board_file` carry it too.

## How are they written?
- `ws_board_import_fields_make()` calls `ws_task_field_write()` a field, in the first request. The importer owns the channel made a moment before, so whoever may import may make fields; no other right is asked.
- `ws_board_import_task_values()` checks a card's values one by one against the channel's fields as they are then, so a refused value, or a field deleted meanwhile, costs no other. `ws_task_fields_write()` writes them, under the import's hush.
- A refused field stops nothing: like a refused label it is counted in the channel's summary line ("Custom fields that could not be made", "Custom field values left out").
- Queries: the fields are read once a request; a card with values costs three (the write, the task and its people read back).

Related: docs/memory/workspace/workspace-board-import-trello.md, docs/memory/workspace/workspace-board-import-write.md, docs/memory/workspace/workspace-task-fields.md
