---
name: data-view-chart-open-hunt
description: The bug hunt over the Data widget's chart as design elements (2026-12-22): no fault to fix, what read clean on the site and in the editor, what was left
module: data_view, widgets_data_view, widgets_lists_data
---

## What did the hunt fix?
- Nothing: no fault an owner or a visitor meets was found in the opened chart (`data-view-chart-open.md`).

## What read clean on the site?
- An opened chart beside the same chart left closed: axis words, label order, series names and colours alike, for bar, stacked bar, line, area and donut; one series, five series with a very long name, own colours, no title, huge and negative values, money, date labels.
- Sum, Count and Average, a sort, a row limit, a filter, a filter no row meets, the JSON output beside the chart.
- The layout of an opened chart left behind while "Show as" is Table, Designed rows or Only JSON: nothing of the chart prints.
- 1,440 px light, 390 px light and dark, print (light and dark): nothing overflows, the legend's marks have the drawing's colours.
- A closed table and a members table print nothing to a visitor, not even with parts moved out of the "Data view" part; staff get the staff line.
- The widget twice on a page (the drawings' title ids differ), inside a shared component, its parts in a row of columns, in a flex figure, the drawing with a padding and a border.

## What read clean in the editor?
- "Convert to design elements", undo and redo; "Show as" to the other kinds and back; the heading moved below the legend, then published: the page shows that order.
- The heading, the empty words and the legend's list deleted and undone; the legend added back from Add ("Series of the chart"), with its rows on the canvas at once.
- Duplicate and paste never make a second drawing in a widget; the whole widget copied and pasted draws in full.
- "Save to my library" and adding it back makes a widget of its own with the same table, columns and parts.

## What was left?
- A column named like a token (`^^name^^`) reads empty in the legend, the closed chart prints it. Every widget list does so (`pg_sw_lists_expand()` sweeps the filled row), so it is not the chart's own; no real name was seen to meet it.
- On a translated page the closed chart's "No rows to show." comes from the language pack; the opened chart's is the element's own text and waits for its translation, as every text a widget starts with. The title and the series names are untranslated in both.
- Not looked at: the canvas in dark mode and at 390 px, a designed e-mail.

Related: docs/memory/designer/data-view-chart-open.md, docs/memory/designer/data-view-widget-hunt.md, docs/memory/designer/data-view-rows-hunt.md
