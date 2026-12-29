---
name: workflow-tables-decimals-told
description: A figure typed into a Data table with more decimals than its Number or Money column keeps is saved rounded, and the person is told what was kept and where Decimals is raised (PR #23254)
---

## What happens to a figure with more decimals than its column keeps?
- It is saved rounded (`ws_wtable_cell_check()`; the API and flows rely on that), and the person reads "Rounded to 6.6 (Decimals: 1). To keep more, raise Decimals under Columns."
- The hint is left out when every rounded column is at its most decimals (Number 6, Money 3).
- `ws_wtable_screen_rounded_text()` words it from the typed text: money is already in minor units when the store sees it, so the loss is only known there.

## Where is it said?
- A cell of the grid: a note under the cell, without the column's name (`row_cell` answers `message` and `rounded`); the live region reads it out.
- The row drawer, a new row and a kept one: a warning toast, each figure led by its column. Not a notice: the head of a table's page swallows a save's notice and shows only "Saved" (`ws_wtable_screen_head_toasts()`).
- `/create row`: a second toast (`rounded` in the answer of `ws_command_row()`).
- An import: the report counts the rounded figures by column ("Weight (3), Price (1)"), only of rows it wrote (`ws_wtable_import_rounded()`).

## When is nothing said?
- When nothing is lost: `6,50` at one decimal. `ws_wtable_screen_figure_rounds()` lets the last digits of a float pass (1.15 × 100 = 114.99999999999999).
- When the cell is refused: the refusal is told instead.

## Which places do not say it?
- The API, forms and flows: their answers have no field for notes, they give the row as stored. The assistant's proposal card already shows the kept figure.

## Which symptom did this fix?
- A Number column keeps no decimals unless told: 6,5 typed in a cell was saved as 7 and the screen said only "Saved".
