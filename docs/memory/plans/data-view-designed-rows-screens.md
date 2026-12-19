---
name: data-view-designed-rows-screens
description: Plan data-view-designed-rows in words: Show as, the JSON switch and note, Design the rows, the table starter, the column binding list, the canvas band, sample rows, empty state
---

## How is "Show as" put together? (DR3)
- The panel's button group with a hidden select, as now: "As a chart", "As designed rows". "As a ready table" is a third segment only while a finished table is stored.
- On a ready table, under the group (`sd-row-stack`): a muted line "This table is drawn as it is. Design its rows to change their look." and a small outline secondary button "Design the rows".

## How is the JSON output put together? (DR2)
- "Show as" gains the segment "JSON only" after the others. Chosen, the chart and table rows hide; "Columns" (every open column ticked), "Rows", "Filter" and "Title" stay.
- Any other choice: a switch row "Also add as visible JSON" (the panel's form-switch, after "Title"); on, a muted line under it with `bi-exclamation-triangle`: "Anyone who can open the page can read these rows in its source."
- "JSON only" carries the same note under the group.
- Canvas: in place of the view an inert `sd-ghost` box, dashed border, `bi-braces` and "Added to the page as JSON — 12 rows, 4 columns" (the counts from the canvas answer, else none), the "On the site: …" line under it. With the switch on, the same words as a small chip under the view.

## What does the designed table starter hold? (DR3)
- `div.table-responsive > table.table.table-sm.align-middle`; `caption` bound to `__data_title`.
- `thead > tr > th[scope=col]` per column bound to `__data_head_<id>`; `tbody` holds the main loop, `tr > td` per column bound to `__data_col_<id>`, a number column `text-end`.
- After the table `p.small.text-body-secondary` "No rows to show." with `show_if no_data_rows`; `p.small` "%d more rows" bound to `__data_more_rows` with `show_if` not empty.
- No table chosen: three columns "Name", "Amount", "Date" with their samples, replaced by the chosen table's first open columns (twelve at most) when one is chosen in a row the person has not changed.

## How is the column binding list put together? (DR4)
- In "Data Settings", under "Show as": the label "Columns", then one line per open column: its name, a type badge (`badge text-bg-light`: Text, Number, Money, Date, Tick, Status), a check icon "Bound" when a part in the row reads it, and an icon button "Add to the row" (`bi-plus-lg`, its title the words) that appends a `td` (a table row) or a `p` (any other row) bound to it.
- Then "Sort by" (a list of the open columns, first "As the table stands") and "Direction" (two segments, "A to Z" / "Z to A"), then "Rows", "Filter", "Title" as now.
- Bind Data inside the loop: optgroup "Columns of the Data table" first; outside it "Column headings" and "This view" (title, more rows).

## What does the canvas show? (DR5)
- The loop band: "Data rows — 1 row shown (repeated for each row on the site)", the table band variant inside `tbody`.
- The card holds the first visible row; hatched copies after it hold the next ones, up to the row limit and one grid line (`designer/canvas-loop-as-published.md`).
- Samples before the answer or with no table: text "Sample text", number "1,250", money "1,250.00", date as the language prints today, a tick "✓", a status its first choice.
- A table with no visible row: the card's sample values with the empty-state line shown; refused or closed: the staff line in place of the widget, as now. The "On the site: …" line stays under the widget.
- The amber band (DR4): "A part reads a column closed to the site".

Related: docs/memory/plans/data-view-designed-rows-steps.md, docs/memory/designer/data-view-widget-panel.md
