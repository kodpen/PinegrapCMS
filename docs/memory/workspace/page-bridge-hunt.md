---
name: page-bridge-hunt
description: Bug hunt of a live page's data bridge, site end (page_bridge.php, 2026-12-19): what was fixed, what read clean, what was left
module: guarded_frame
---

## What was read?
- `includes/workspace/page_bridge.php` whole, with how values reach it: `ws_page_call` in `actions.php`, the bridge part of `assets/js/workspace_page_card.js`, `canvas_consents.php`, `canvas_tables.php`, the row writes of `wtable_rows.php` and `ws_wtable_for()` / `ws_wtable_access()`.

## What was fixed?
- Paging of `rows`: `limit` and `from` were cast to int straight from JSON. A float past the integer range wraps around, so `from: -1e19` read as a huge offset and gave an empty page, `limit: 1e19` gave one row and `limit: "all"` one row. Now `ws_page_bridge_bounded()`: a number or its digits, bounded before the cast (limit 1-500, from 0-5000, the most rows a table read gives), the fraction cut off; anything else the default (100, 0). Test `test_workspace_page_bridge_rows_args_bound_paging`.

## What read clean?
- The canvas is the card's message id, never the page's; a deleted message, a file that is no page, a guest and a channel the reader cannot read answer `not_found`.
- `rows`: a table not bound `not_bound`, not reached `forbidden`; rights are per table (no hidden columns or rows exist), so totals cover only rows the reader may read anyway. A binned table is not reached (`ws_wtable()` leaves the bin out); a binned row is in another table, so `change` finds no row.
- `add` / `change`: a read binding `forbidden`; the reader's own write right; consent per canvas, person and newest page version, "no" refuses every write, a newly bound write table asks again; the table's own checks refuse formula, lookup, rollup cells (`not_writable_yet`), unknown columns, wrong types, a row of another table, a stale revision (`changed_meanwhile` with the revision now); the row is written as the reader with `via_message_id`.
- `ws_page_bridge_is_id()`: `"1e3"`, `" 7"`, negative, float and array refused; `"07"` is 7.
- Every text is `lang()`; the card's two bridge strings are in `ws_page_bridge_js_strings()`.

## What was left open?
- A number typed with a Turkish comma (`"12,5"`) is refused `not_number` with a page write, as over the API: values go in the engine's form (`workflow-tables-query.md`); not changed.
- A cell refusal's `cells` gives codes (`not_number`), not words; a page shows its own text.
- Writes have no site-side rate of their own: the shell's 120 requests a minute bound a page; the reader calling `ws_page_call` directly acts with their own rights.
