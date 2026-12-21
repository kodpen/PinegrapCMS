---
name: data-view-widget-canvas-rows
description: Designed Data rows on the canvas: the card holds the first row read for the person designing, hatched copies the next ones, samples by column type before the answer
module: widgets_data_view
---

## What does the canvas show for designed rows (show 'rows')?
- The card (the loop's row being designed) holds the first visible row read for the person designing; hatched copies of the card after it hold the next rows. Since DR4 (#17319); before, the card showed "‹Column›" placeholders and two empty copies.
- Copies: `_sdLoopCopyCount(_sdLoopAreaRowCards(node), cfg.limit)`, one line of the card's grid (three rows when cards stack), never more than the row limit, never more than were read (`_sdDataViewLoopRows()`).
- Before the answer, or with the table's columns not at hand: every row holds samples by column type (`_sdDataViewSampleRow()`: "Sample text", "1,250", "1,250.00", the date, "✓", a status its first choice).
- No visible row: the card keeps its samples and no copy follows. A heading token shows the column's name, the title the title read (else the one set, else the table's name).
- The loop band says "Data rows — 1 row shown (repeated for each row on the site)", with "· N real rows after the card" once rows are read; amber while a part reads a closed column (`data-view-widget-binding-list.md`).
- Under the layout, what the server drew besides the rows: "On the site: …", or the staff line of a table the person does not read or a closed table.

## How are the rows read?
- `_sdDataViewRowsFetch()` posts a probe layout (`_sdDataViewProbeTree(ids)`: one span per open column in a main loop, the title and "more rows" once) with the widget's settings to `designer/preview_widgets` with `canvas: true`. The site's renderer fills the tokens, so values are exactly as the site writes them (escaped once, number and date form by language); `_sdDataViewProbeRead()` reads them back.
- Cached per settings and open columns (`_sdDataViewRowCache`), asked again with the table list's 30 s rule and when the window gets the focus back (`_sdDataViewStale()`); the canvas redraws only when the answer changed. The canvas asks for the table list itself (`_sdDataViewTablesGet()`), the panel need not be open.
- Why not `designer/widget_ghosts`: it draws for a visitor who is not signed in, so a members or named table would show nothing; the canvas reads for the person designing (#16077). `data_view` is in JS `_SD_GHOST_TYPES` but not in the server's list in `pg_designer_widget_ghosts()`; `_sdAppendGhosts()` skips it.

## Where is it wired?
- `_sdListSampleRows()` gives a `data_view` main loop `_sdDataViewCopyRows()`; `_displayValueForBinding()` asks `_sdDataViewCardValue()` for a `__data_` token; `_sdAppendDataView()` calls `_sdDataViewRowsAppend()` for designed rows.

## Where is it tested?
- `tests/data_view_rows_test.php`: the sample shaping under Node, the probe drawn by `pg_data_view_widget_rows_view()` (one span per open column, escaped once, a closed column never back, a refused read draws no probe), the wiring.

Related: docs/memory/designer/data-view-widget-canvas.md, docs/memory/designer/designer-widget-ghosts-and-edit-chips.md, docs/memory/designer/canvas-loop-as-published.md
