---
name: data-view-designed-rows-json
description: Plan data-view-designed-rows, step DR2: the Data widget's rows as JSON on the page (JSON only, or beside a view), its shape, escaping and the Site access rules it keeps
---

## What is it for?
- Owner (2026-12-19, agent channel message 3998): an output type "JSON only" and, for the other types, a switch "Also add as visible JSON" with a short risk note.
- Tools read the rows directly instead of parsing a table. "JSON only" prints nothing else; "Also add as visible JSON" adds it beside any view.

## What does the page hold?
- `script[type=application/json].pg-data-view-json` with a placement id: `{"title","columns":[{"id","name","type"}],"rows":[{"<id>":value}],"more"}`; numbers as numbers, dates ISO 8601. `json_encode()` with the `JSON_HEX_*` flags, so no cell closes the script.

## Which rules hold?
- The same rows as the view (`pg_data_view_rows()`): closed columns left out, a refused reader gets nothing, the staff line only beside it, row limit, filter, cache rule.
- Settings: `show: 'json'`, or `json: 1` beside a chart, ready table or designed rows; checked by `pg_data_view_check()` (a new code).
- Why a risk note: a JSON beside the view shows nothing more than the view, but in a form any script or scraper reads at once.

Related: docs/memory/plans/data-view-designed-rows.md, docs/memory/plans/data-view-designed-rows-screens.md, docs/memory/workspace/data-view.md
