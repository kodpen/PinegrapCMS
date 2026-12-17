---
name: workspace-today-tables
description: Today's "My tables" card (#15723): the Data tables a person opened last, kept per browser by the table's page, named by ws_home only when still reached, drawn as dashboard tiles
---

## What does the card show?
- "My tables" ("Tablolarım") on Today (`workspace.php?view=home`), after Latest decisions: the Data tables the person opened last, six at most, latest first, as `.pg-dash-tile` links (`homeTables()` in workspace.js): the `bi-table` sign and the name on one line, "N rows" under it. A tile opens `workspace_wtables.php?id=N`; the card head's link "Data" opens the Data list (`CFG.urls.wtables`).
- No card while nothing is kept or none of the kept tables is reached.

## Where is "opened last" kept?
- Per browser and person, never on the server: `localStorage` key `ws-wt-recent:<panel folder path>:<user id>`, a JSON list of table ids. The table's page notes its table first on every open (`remember()` in assets/js/pg_wtable_head.js, from the head options `table` and `me` that workspace_wtables.php adds), six kept. Another device or a private window shows no card.
- Why not the server: `ws_wtables` has no per-person "opened" column, and a column or table is a schema question; the designer's Pages window keeps its "Recently opened" the same way (`designer/designer-pages-window.md`).

## How does Today read it?
- `homeTablesKept()` reads the same key and sends the ids with the call: `api('ws_home', { tables: [...] })`; `ws_home($viewer, $request['tables'])`.
- `ws_home_table_ids()` keeps whole numbers above zero, each once, in order, six at most; `ws_home_tables()` names only the tables `ws_wtable_for($viewer, $id, 'view')` still gives (deleted, unshared, a left channel's table drop out); `ws_home_table_present()` sends id, name, row count only.

## Where are the tests?
- `tests/workspace_today_tables_test.php`: the ids, the tile's shape, the wiring of the call, the card, the key on both sides, the CSS section "My tables" of assets/css/ws_today.src.css.
